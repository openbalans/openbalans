-- REPLACE deletes the old row without firing a delete trigger, so every insert trigger looks for the row it would replace.
-- SQLite does not enforce column types, so whole amounts and plain dates are checked here too. The '+0 days' rejects 30 February.
-- Text functions stop at a zero byte, so the length of a currency is counted in bytes.

create trigger administrations_insert before insert on administrations
begin
    select raise(abort, 'DATA-1: an administration with periods or entries keeps its base currency')
    where exists (select 1 from administrations where id = new.id and base_currency is not new.base_currency)
        and (exists (select 1 from periods where administration_id = new.id) or exists (select 1 from journal_entries where administration_id = new.id));
end;
-- next
create trigger administrations_update before update on administrations
begin
    select raise(abort, 'DATA-1: the id of an administration never changes')
    where new.id is not old.id;

    select raise(abort, 'DATA-1: an administration with periods or entries keeps its base currency')
    where new.base_currency is not old.base_currency
        and (exists (select 1 from periods where administration_id = old.id) or exists (select 1 from journal_entries where administration_id = old.id));
end;
-- next
create trigger administrations_delete before delete on administrations
when exists (select 1 from periods where administration_id = old.id) or exists (select 1 from journal_entries where administration_id = old.id)
begin
    select raise(abort, 'DATA-1: an administration with periods or entries cannot be deleted');
end;
-- next
create trigger periods_insert before insert on periods
begin
    select raise(abort, 'LED-8: a closed period, or one with entries, cannot be replaced')
    where exists (select 1 from journal_entries where period_id = new.id)
        or exists (select 1 from periods where id = new.id and closed_at is not null);

    select raise(abort, 'LED-8: period dates are written as YYYY-MM-DD, and the end is not before the start')
    where new.starts_on is not date(new.starts_on, '+0 days') or new.ends_on is not date(new.ends_on, '+0 days')
        or new.starts_on > new.ends_on;

    select raise(abort, 'LED-8: the closing moment is written as YYYY-MM-DD HH:MM:SS')
    where new.closed_at is not datetime(new.closed_at, '+0 days');

    select raise(abort, 'DATA-1: the administration does not exist')
    where not exists (select 1 from administrations where id = new.administration_id);

    select raise(abort, 'LED-8: periods of an administration cannot overlap')
    where exists (
        select 1 from periods
        where administration_id = new.administration_id and starts_on <= new.ends_on and ends_on >= new.starts_on and id is not new.id
    );
end;
-- next
create trigger periods_update before update on periods
begin
    select raise(abort, 'LED-8: the id of a period never changes')
    where new.id is not old.id;

    select raise(abort, 'LED-8: a closed period keeps its closing moment until it is reopened')
    where new.closed_at <> old.closed_at;

    select raise(abort, 'LED-8: a closed period, or one with entries, keeps its dates, number, fiscal year and administration')
    where (new.administration_id is not old.administration_id or new.fiscal_year_id is not old.fiscal_year_id or new.number is not old.number
            or new.starts_on is not old.starts_on or new.ends_on is not old.ends_on)
        and (old.closed_at is not null or exists (select 1 from journal_entries where period_id = old.id));

    select raise(abort, 'LED-8: period dates are written as YYYY-MM-DD, and the end is not before the start')
    where new.starts_on is not date(new.starts_on, '+0 days') or new.ends_on is not date(new.ends_on, '+0 days')
        or new.starts_on > new.ends_on;

    select raise(abort, 'LED-8: the closing moment is written as YYYY-MM-DD HH:MM:SS')
    where new.closed_at is not datetime(new.closed_at, '+0 days');

    select raise(abort, 'DATA-1: the administration does not exist')
    where not exists (select 1 from administrations where id = new.administration_id);

    select raise(abort, 'LED-8: periods of an administration cannot overlap')
    where exists (
        select 1 from periods
        where administration_id = new.administration_id and starts_on <= new.ends_on and ends_on >= new.starts_on and id is not old.id
    );
end;
-- next
create trigger periods_delete before delete on periods
when old.closed_at is not null or exists (select 1 from journal_entries where period_id = old.id)
begin
    select raise(abort, 'LED-8: a closed period, or one with entries, cannot be deleted');
end;
-- next
create trigger journal_entries_insert before insert on journal_entries
begin
    select raise(abort, 'LED-2: a final entry cannot be replaced')
    where exists (select 1 from journal_entries where id = new.id and status = 'final');

    select raise(abort, 'LED-2: a new entry starts as a draft')
    where new.status is not 'draft' or new.finalized_at is not null;

    select raise(abort, 'LED-8: the entry date is written as YYYY-MM-DD')
    where new.entry_date is not date(new.entry_date, '+0 days');
end;
-- next
create trigger journal_entries_update before update on journal_entries
begin
    select raise(abort, 'LED-2: a final entry never changes')
    where old.status = 'final';

    select raise(abort, 'LED-2: the id of an entry never changes')
    where new.id is not old.id;

    select raise(abort, 'DATA-1: an entry stays in its administration')
    where new.administration_id is not old.administration_id;

    select raise(abort, 'LED-2: the status is draft, or final with a date')
    where new.status not in ('draft', 'final') or (new.status = 'final') <> (new.finalized_at is not null)
        or new.finalized_at is not datetime(new.finalized_at, '+0 days');

    select raise(abort, 'LED-8: the entry date is written as YYYY-MM-DD')
    where new.entry_date is not date(new.entry_date, '+0 days');
end;
-- next
create trigger journal_entries_finalize before update on journal_entries
when new.status = 'final' and old.status <> 'final'
begin
    select raise(abort, 'DATA-1: the period belongs to another administration')
    where not exists (select 1 from periods where id = new.period_id and administration_id = new.administration_id);

    select raise(abort, 'LED-8: the period is closed')
    where exists (select 1 from periods where id = new.period_id and closed_at is not null);

    select raise(abort, 'LED-8: the entry date is outside the period')
    where not exists (select 1 from periods where id = new.period_id and new.entry_date between starts_on and ends_on);

    select raise(abort, 'DATA-1: a line belongs to another administration')
    where exists (select 1 from journal_lines where journal_entry_id = new.id and administration_id <> new.administration_id);

    select raise(abort, 'LED-1: a final entry has at least two lines')
    where (select count(*) from journal_lines where journal_entry_id = new.id) < 2;

    select raise(abort, 'LED-1: debit and credit differ in at least one currency')
    where exists (
        select 1 from journal_lines where journal_entry_id = new.id
        group by currency having sum(amount) <> 0 or sum(base_amount) <> 0
    );
end;
-- next
create trigger journal_entries_delete before delete on journal_entries
when old.status = 'final'
begin
    select raise(abort, 'LED-2: a final entry cannot be deleted');
end;
-- next
create trigger journal_lines_insert before insert on journal_lines
begin
    select raise(abort, 'LED-2: a line of a final entry cannot be replaced')
    where exists (
        select 1 from journal_lines l join journal_entries e on e.id = l.journal_entry_id
        where l.id = new.id and e.status = 'final'
    );

    select raise(abort, 'LED-2: a final entry takes no new lines')
    where exists (select 1 from journal_entries where id = new.journal_entry_id and status = 'final');

    select raise(abort, 'DATA-1: the entry belongs to another administration')
    where not exists (select 1 from journal_entries where id = new.journal_entry_id and administration_id = new.administration_id);

    select raise(abort, 'LED-3: an amount is a whole number of minor units')
    where typeof(new.amount) <> 'integer' or typeof(new.base_amount) <> 'integer';

    select raise(abort, 'LED-3: a currency is three capitals')
    where typeof(new.currency) <> 'text' or new.currency not glob '[A-Z][A-Z][A-Z]'
        or length(cast(new.currency as blob)) <> 3;

    select raise(abort, 'LED-1: one of the amounts of a line is not zero')
    where new.amount = 0 and new.base_amount = 0;

    select raise(abort, 'LED-1: both amounts of a line are debit, or both are credit')
    where (new.amount > 0 and new.base_amount < 0) or (new.amount < 0 and new.base_amount > 0);
end;
-- next
create trigger journal_lines_update before update on journal_lines
begin
    select raise(abort, 'DATA-1: the entry of this line is missing')
    where not exists (select 1 from journal_entries where id = old.journal_entry_id);

    select raise(abort, 'LED-2: lines of a final entry never change')
    where exists (select 1 from journal_entries where id in (old.journal_entry_id, new.journal_entry_id) and status = 'final');

    select raise(abort, 'LED-2: the id of a line never changes')
    where new.id is not old.id;

    select raise(abort, 'DATA-1: the entry belongs to another administration')
    where not exists (select 1 from journal_entries where id = new.journal_entry_id and administration_id = new.administration_id);

    select raise(abort, 'LED-3: an amount is a whole number of minor units')
    where typeof(new.amount) <> 'integer' or typeof(new.base_amount) <> 'integer';

    select raise(abort, 'LED-3: a currency is three capitals')
    where typeof(new.currency) <> 'text' or new.currency not glob '[A-Z][A-Z][A-Z]'
        or length(cast(new.currency as blob)) <> 3;

    select raise(abort, 'LED-1: one of the amounts of a line is not zero')
    where new.amount = 0 and new.base_amount = 0;

    select raise(abort, 'LED-1: both amounts of a line are debit, or both are credit')
    where (new.amount > 0 and new.base_amount < 0) or (new.amount < 0 and new.base_amount > 0);
end;
-- next
create trigger journal_lines_delete before delete on journal_lines
begin
    select raise(abort, 'DATA-1: the entry of this line is missing')
    where not exists (select 1 from journal_entries where id = old.journal_entry_id);

    select raise(abort, 'LED-2: lines of a final entry cannot be deleted')
    where exists (select 1 from journal_entries where id = old.journal_entry_id and status = 'final');
end;
