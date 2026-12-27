-- Every function has its own search path and names the schema of our own tables. Otherwise a temporary table, or an operator
-- that someone adds to public, could stand in for the real one.
-- Reads of other tables happen after a lock and see everything committed until then, but only in READ COMMITTED.
-- In stricter levels they would use an older snapshot, so checks that depend on them refuse to run there.

create or replace function public.ledger_guard_administration() returns trigger language plpgsql
set search_path = pg_catalog, pg_temp as $$
declare
    -- Row-level security shows only the administration in this setting (ADR-0020), so the check sets the one it guards.
    -- A refusal undoes the change with the statement; otherwise the end of this function puts the setting back.
    setting text := coalesce(current_setting('openbalans.administration', true), '');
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

    perform set_config('openbalans.administration', old.id::text, true);

    if exists (select 1 from public.periods where administration_id = old.id)
        or exists (select 1 from public.journal_entries where administration_id = old.id) then
        raise exception 'DATA-1: an administration with periods or entries keeps its base currency and cannot be deleted';
    end if;

    perform set_config('openbalans.administration', setting, true);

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
create trigger periods_truncate before truncate on public.periods execute function public.ledger_refuse_truncate();
