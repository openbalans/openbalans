-- What a final entry refers to stays what it was. A change waits for the share lock of an entry that becomes final, and then sees it.

create or replace function public.ledger_guard_account() returns trigger language plpgsql
set search_path = pg_catalog, pg_temp as $$
begin
    if (new.uuid, new.code, new.type) is not distinct from (old.uuid, old.code, old.type) then
        return new;
    end if;

    perform public.ledger_refuse_used_account(old.id, 'keeps its code, type and uuid');

    return new;
end;
$$;
-- next
create or replace function public.ledger_guard_mapping() returns trigger language plpgsql
set search_path = pg_catalog, pg_temp as $$
begin
    if tg_op = 'UPDATE' then
        if (new.account_id, new.rgs_version) is not distinct from (old.account_id, old.rgs_version) and new.rgs_code <> '' then
            return new;
        end if;
    end if;

    perform 1 from public.accounts where id = old.account_id for no key update;
    perform public.ledger_refuse_used_account(old.account_id, 'keeps an RGS code, which can only be replaced');

    if tg_op = 'DELETE' then
        return old;
    end if;

    return new;
end;
$$;
-- next
create or replace function public.ledger_refuse_used_account(account bigint, rule text) returns void language plpgsql
set search_path = pg_catalog, pg_temp as $$
begin
    if current_setting('transaction_isolation') not in ('read committed', 'read uncommitted') then
        raise exception 'LED-2: change an account in a READ COMMITTED transaction';
    end if;

    if exists (
        select 1 from public.journal_lines l join public.journal_entries e on e.id = l.journal_entry_id
        where l.account_id = account and e.status = 'final'
    ) then
        raise exception 'LED-2: an account with final entries %', rule;
    end if;
end;
$$;
-- next
create or replace function public.ledger_guard_journal() returns trigger language plpgsql
set search_path = pg_catalog, pg_temp as $$
begin
    if (new.uuid, new.code, new.type, new.offset_account_id, new.fixed_currency)
        is not distinct from (old.uuid, old.code, old.type, old.offset_account_id, old.fixed_currency) then
        return new;
    end if;

    if current_setting('transaction_isolation') not in ('read committed', 'read uncommitted') then
        raise exception 'LED-2: change a journal in a READ COMMITTED transaction';
    end if;

    if exists (select 1 from public.journal_entries where journal_id = old.id and status = 'final') then
        raise exception 'LED-2: a journal with final entries keeps its code, type, uuid, account and currency';
    end if;

    return new;
end;
$$;
-- next
create or replace function public.ledger_guard_fiscal_year() returns trigger language plpgsql
set search_path = pg_catalog, pg_temp as $$
begin
    if (new.uuid, new.starts_on, new.ends_on, new.number_prefix) is not distinct from (old.uuid, old.starts_on, old.ends_on, old.number_prefix) then
        return new;
    end if;

    if current_setting('transaction_isolation') not in ('read committed', 'read uncommitted') then
        raise exception 'LED-2: change a fiscal year in a READ COMMITTED transaction';
    end if;

    if exists (
        select 1 from public.journal_entries e join public.periods p on p.id = e.period_id where p.fiscal_year_id = old.id
    ) then
        raise exception 'LED-2: a fiscal year with entries keeps its dates, number prefix and uuid';
    end if;

    return new;
end;
$$;
-- next
create trigger accounts_guard before update on public.accounts
for each row execute function public.ledger_guard_account();
-- next
create trigger account_rgs_mappings_guard before update or delete on public.account_rgs_mappings
for each row execute function public.ledger_guard_mapping();
-- next
create trigger journals_guard before update on public.journals
for each row execute function public.ledger_guard_journal();
-- next
create trigger fiscal_years_guard before update on public.fiscal_years
for each row execute function public.ledger_guard_fiscal_year();
-- next
create trigger account_rgs_mappings_truncate before truncate on public.account_rgs_mappings execute function public.ledger_refuse_truncate();
