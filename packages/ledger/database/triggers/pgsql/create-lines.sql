create or replace function public.ledger_guard_line() returns trigger language plpgsql
set search_path = pg_catalog, pg_temp as $$
declare
    entry_status text;
    rate_parts integer;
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

    if new.line_no < 1 then
        raise exception 'LED-2: lines are numbered from 1';
    end if;

    if new.currency !~ '^[A-Z]{3}$' then
        raise exception 'LED-3: a currency is three capitals';
    end if;

    if new.currency_exponent not between 0 and 4 or (new.currency = 'EUR' and new.currency_exponent <> 2) then
        raise exception 'LED-3: a currency has 0 to 4 decimals, and the euro has 2';
    end if;

    if new.amount = 0 and new.base_amount = 0 then
        raise exception 'LED-1: one of the amounts of a line is not zero';
    end if;

    if sign(new.amount) = -sign(new.base_amount) then
        raise exception 'LED-1: both amounts of a line are debit, or both are credit';
    end if;

    if new.line_kind not in ('ordinary', 'exchange_difference', 'revaluation') or (new.line_kind = 'ordinary') <> (new.amount <> 0) then
        raise exception 'LED-1: only an exchange difference or revaluation has no amount, and it never has one';
    end if;

    if new.currency = 'EUR' and new.amount <> new.base_amount then
        raise exception 'LED-3: both amounts of a line in euro are the same';
    end if;

    rate_parts := num_nonnulls(new.rate, new.rate_basis, new.rate_date, new.rate_source);

    if (new.currency = 'EUR' and rate_parts <> 0) or (new.currency <> 'EUR' and rate_parts <> 4 and (rate_parts <> 0 or new.amount <> 0)) then
        raise exception 'LED-4: an amount in another currency has a rate with its basis, date and source, and euro has none';
    end if;

    if rate_parts = 4 and (new.rate <= 0 or new.rate = 'NaN' or new.rate_basis not in ('foreign_per_base', 'base_per_foreign')
        or not isfinite(new.rate_date) or new.rate_source = '') then
        raise exception 'LED-4: a rate is above zero, with a known basis, a date and a source';
    end if;

    return new;
end;
$$;
-- next
create trigger journal_lines_guard before insert or update or delete on public.journal_lines
for each row execute function public.ledger_guard_line();
-- next
create trigger journal_lines_truncate before truncate on public.journal_lines execute function public.ledger_refuse_truncate();
