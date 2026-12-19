-- Every function has its own search path and names the schema of our own tables. Otherwise a temporary table, or an operator
-- that someone adds to public, could stand in for the real one.
-- Reads of other tables happen after a lock and see everything committed until then, but only in READ COMMITTED.
-- In stricter levels they would use an older snapshot, so checks that depend on them refuse to run there.

create or replace function public.ledger_guard_administration() returns trigger language plpgsql
set search_path = pg_catalog, pg_temp as $$
begin
    if tg_op = 'UPDATE' then
        if new.id <> old.id then
            raise exception 'DATA-1: the id of an administration never changes';
        end if;

        if new.base_currency is not distinct from old.base_currency then
            return new;
        end if;
    end if;

    if current_setting('transaction_isolation') not in ('read committed', 'read uncommitted') then
        raise exception 'DATA-1: delete an administration or change its base currency in a READ COMMITTED transaction';
    end if;

    if exists (select 1 from public.periods where administration_id = old.id)
        or exists (select 1 from public.journal_entries where administration_id = old.id) then
        raise exception 'DATA-1: an administration with periods or entries keeps its base currency and cannot be deleted';
    end if;

    if tg_op = 'DELETE' then
        return old;
    end if;

    return new;
end;
$$;
-- next
create or replace function public.ledger_guard_period() returns trigger language plpgsql
set search_path = pg_catalog, pg_temp as $$
begin
    if tg_op <> 'DELETE' and not (isfinite(new.starts_on) and isfinite(new.ends_on) and isfinite(coalesce(new.closed_at, 'epoch'))) then
        raise exception 'LED-8: the dates of a period exist';
    end if;

    if tg_op = 'UPDATE' then
        if new.id <> old.id then
            raise exception 'LED-8: the id of a period never changes';
        end if;

        if new.closed_at <> old.closed_at then
            raise exception 'LED-8: a closed period keeps its closing moment until it is reopened';
        end if;

        if (new.administration_id, new.fiscal_year_id, new.number, new.starts_on, new.ends_on)
            is not distinct from (old.administration_id, old.fiscal_year_id, old.number, old.starts_on, old.ends_on) then
            return new;
        end if;
    end if;

    if current_setting('transaction_isolation') not in ('read committed', 'read uncommitted') then
        raise exception 'LED-8: add, change or delete a period in a READ COMMITTED transaction';
    end if;

    if tg_op <> 'INSERT' then
        if old.closed_at is not null or exists (select 1 from public.journal_entries where period_id = old.id) then
            raise exception 'LED-8: a closed period, or one with entries, keeps its dates, number, fiscal year and administration and cannot be deleted';
        end if;

        if tg_op = 'DELETE' then
            return old;
        end if;
    end if;

    if new.starts_on > new.ends_on then
        raise exception 'LED-8: a period does not end before it starts';
    end if;

    -- Locking the administration makes a second new period wait, so that it sees this one.
    perform 1 from public.administrations where id = new.administration_id for no key update;

    if not found then
        raise exception 'DATA-1: the administration does not exist';
    end if;

    if exists (
        select 1 from public.periods
        where administration_id = new.administration_id and starts_on <= new.ends_on and ends_on >= new.starts_on and id <> new.id
    ) then
        raise exception 'LED-8: periods of an administration cannot overlap';
    end if;

    return new;
end;
$$;
-- next
create or replace function public.ledger_guard_entry() returns trigger language plpgsql
set search_path = pg_catalog, pg_temp as $$
begin
    if tg_op <> 'DELETE' and not isfinite(new.entry_date) then
        raise exception 'LED-8: the date of an entry exists';
    end if;

    if tg_op = 'INSERT' then
        if new.status <> 'draft' or new.finalized_at is not null then
            raise exception 'LED-2: a new entry starts as a draft';
        end if;

        return new;
    end if;

    if old.status = 'final' then
        raise exception 'LED-2: a final entry never changes and cannot be deleted';
    end if;

    if tg_op = 'DELETE' then
        return old;
    end if;

    if new.id <> old.id then
        raise exception 'LED-2: the id of an entry never changes';
    end if;

    if new.administration_id <> old.administration_id then
        raise exception 'DATA-1: an entry stays in its administration';
    end if;

    if new.status not in ('draft', 'final') or (new.status = 'final') <> (new.finalized_at is not null)
        or not isfinite(new.finalized_at) then
        raise exception 'LED-2: the status is draft, or final with a date';
    end if;

    if new.status = 'final' then
        perform public.ledger_check_final(new);
    end if;

    return new;
end;
$$;
-- next
create or replace function public.ledger_check_final(entry public.journal_entries) returns void language plpgsql
set search_path = pg_catalog, pg_temp as $$
declare
    is_open boolean;
    is_inside boolean;
begin
    if current_setting('transaction_isolation') not in ('read committed', 'read uncommitted') then
        raise exception 'LED-1: finalize an entry in a READ COMMITTED transaction';
    end if;

    -- The share lock keeps the period open until this transaction ends, and lets others finalize in it too.
    select closed_at is null, entry.entry_date between starts_on and ends_on into is_open, is_inside
    from public.periods where id = entry.period_id and administration_id = entry.administration_id for share;

    if not found then
        raise exception 'DATA-1: the period belongs to another administration';
    end if;

    if not is_open then
        raise exception 'LED-8: the period is closed';
    end if;

    if not is_inside then
        raise exception 'LED-8: the entry date is outside the period';
    end if;

    if (select count(*) from public.journal_lines where journal_entry_id = entry.id) < 2 then
        raise exception 'LED-1: a final entry has at least two lines';
    end if;

    if exists (
        select 1 from public.journal_lines where journal_entry_id = entry.id
        group by currency having sum(amount) <> 0 or sum(base_amount) <> 0
    ) then
        raise exception 'LED-1: debit and credit differ in at least one currency';
    end if;
end;
$$;
-- next
create or replace function public.ledger_guard_line() returns trigger language plpgsql
set search_path = pg_catalog, pg_temp as $$
declare
    entry_status text;
begin
    -- Locking the entry makes finalizing wait for this line, and this line wait for finalizing.
    if tg_op <> 'INSERT' then
        select status into entry_status from public.journal_entries where id = old.journal_entry_id for no key update;

        if not found then
            raise exception 'DATA-1: the entry of this line is missing';
        end if;

        if entry_status = 'final' then
            raise exception 'LED-2: lines of a final entry never change and cannot be deleted';
        end if;

        if tg_op = 'DELETE' then
            return old;
        end if;

        if new.id <> old.id then
            raise exception 'LED-2: the id of a line never changes';
        end if;
    end if;

    select status into entry_status from public.journal_entries
    where id = new.journal_entry_id and administration_id = new.administration_id for no key update;

    if not found then
        raise exception 'DATA-1: the entry belongs to another administration';
    end if;

    if entry_status = 'final' then
        raise exception 'LED-2: a final entry takes no new lines';
    end if;

    if new.currency !~ '^[A-Z]{3}$' then
        raise exception 'LED-3: a currency is three capitals';
    end if;

    if new.amount = 0 and new.base_amount = 0 then
        raise exception 'LED-1: one of the amounts of a line is not zero';
    end if;

    if sign(new.amount) = -sign(new.base_amount) then
        raise exception 'LED-1: both amounts of a line are debit, or both are credit';
    end if;

    return new;
end;
$$;
-- next
create or replace function public.ledger_refuse_truncate() returns trigger language plpgsql
set search_path = pg_catalog, pg_temp as $$
begin
    raise exception 'LED-2: % cannot be truncated', tg_table_name;
end;
$$;
-- next
create trigger administrations_guard before update or delete on public.administrations
for each row execute function public.ledger_guard_administration();
-- next
create trigger periods_guard before insert or update or delete on public.periods
for each row execute function public.ledger_guard_period();
-- next
create trigger journal_entries_guard before insert or update or delete on public.journal_entries
for each row execute function public.ledger_guard_entry();
-- next
create trigger journal_lines_guard before insert or update or delete on public.journal_lines
for each row execute function public.ledger_guard_line();
-- next
create trigger periods_truncate before truncate on public.periods execute function public.ledger_refuse_truncate();
-- next
create trigger journal_entries_truncate before truncate on public.journal_entries execute function public.ledger_refuse_truncate();
-- next
create trigger journal_lines_truncate before truncate on public.journal_lines execute function public.ledger_refuse_truncate();
