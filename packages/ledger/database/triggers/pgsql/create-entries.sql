create or replace function public.ledger_guard_entry() returns trigger language plpgsql
set search_path = pg_catalog, pg_temp as $$
begin
    if tg_op <> 'DELETE' and not (isfinite(new.entry_date) and isfinite(coalesce(new.document_date, new.entry_date))) then
        raise exception 'LED-8: the dates of an entry exist';
    end if;

    if tg_op <> 'DELETE' and new.kind <> 'ordinary' then
        raise exception 'LED-2: the kind of an entry is ordinary';
    end if;

    if tg_op = 'INSERT' then
        if new.status <> 'draft' or num_nonnulls(new.number, new.approved_by, new.posted_at) <> 0 then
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

    if new.status not in ('draft', 'final') or num_nonnulls(new.number, new.approved_by, new.posted_at) <> (case new.status when 'final' then 3 else 0 end)
        or not isfinite(new.posted_at) or new.approved_by = '' or new.number < 1 then
        raise exception 'LED-2: the status is draft, or final with a number, a moment and who approved it';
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

    -- The share locks here keep the books as they are until this transaction ends, and let others finalize too.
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

    select blocked_at is null into is_open from public.journals
    where id = entry.journal_id and administration_id = entry.administration_id for share;

    if is_open is not true then
        raise exception 'LED-2: the journal is blocked';
    end if;

    if entry.number > 1 and not exists (
        select 1 from public.journal_entries
        where journal_id = entry.journal_id and fiscal_year_id = entry.fiscal_year_id and number = entry.number - 1 and status = 'final'
    ) then
        raise exception 'LED-7: the numbers of a journal and fiscal year have no gap';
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

    perform public.ledger_check_accounts(entry);
end;
$$;
-- next
create or replace function public.ledger_check_accounts(entry public.journal_entries) returns void language plpgsql
set search_path = pg_catalog, pg_temp as $$
begin
    perform 1 from public.accounts where id in (select account_id from public.journal_lines where journal_entry_id = entry.id)
    order by id for share;
    perform 1 from public.account_rgs_mappings where account_id in (select account_id from public.journal_lines where journal_entry_id = entry.id)
    order by id for share;

    if exists (
        select 1 from public.journal_lines l join public.accounts a on a.id = l.account_id
        where l.journal_entry_id = entry.id and (a.blocked_at is not null
            or not exists (select 1 from public.account_rgs_mappings m where m.account_id = a.id and m.rgs_code <> ''))
    ) then
        raise exception 'LED-2: an account is blocked or has no RGS code';
    end if;

    if (
        select coalesce(sum(l.base_amount), 0) from public.journal_lines l join public.accounts a on a.id = l.account_id
        where l.journal_entry_id = entry.id and a.code = '1190'
    ) <> 0 then
        raise exception 'LED-1: account 1190, for exchanging currencies, does not end at zero';
    end if;

    if exists (
        select 1 from public.journal_lines l join public.journals j on j.offset_account_id = l.account_id
        where l.journal_entry_id = entry.id and j.fixed_currency <> l.currency
            and (j.blocked_at is null or exists (select 1 from public.journal_entries e where e.journal_id = j.id))
    ) then
        raise exception 'LED-3: a line on a bank or cash account is in the currency of its journal';
    end if;
end;
$$;
-- next
create trigger journal_entries_guard before insert or update or delete on public.journal_entries
for each row execute function public.ledger_guard_entry();
-- next
create trigger journal_entries_truncate before truncate on public.journal_entries execute function public.ledger_refuse_truncate();
