create trigger journal_lines_insert before insert on journal_lines
begin
    select raise(abort, 'LED-2: a line of a final entry cannot be replaced')
    where exists (
        select 1 from journal_lines l join journal_entries e on e.id = l.journal_entry_id
        where e.status = 'final' and (l.id = new.id or (l.journal_entry_id = new.journal_entry_id and l.line_no = new.line_no))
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

    select raise(abort, 'LED-3: a currency has 0 to 4 decimals, and the euro has 2')
    where typeof(new.currency_exponent) <> 'integer' or new.currency_exponent not between 0 and 4
        or (new.currency = 'EUR' and new.currency_exponent <> 2);

    select raise(abort, 'LED-2: lines are numbered from 1')
    where typeof(new.line_no) <> 'integer' or new.line_no < 1;

    select raise(abort, 'LED-1: one of the amounts of a line is not zero')
    where new.amount = 0 and new.base_amount = 0;

    select raise(abort, 'LED-1: both amounts of a line are debit, or both are credit')
    where (new.amount > 0 and new.base_amount < 0) or (new.amount < 0 and new.base_amount > 0);

    select raise(abort, 'LED-1: only an exchange difference or revaluation has no amount, and it never has one')
    where new.line_kind is null or new.line_kind not in ('ordinary', 'exchange_difference', 'revaluation')
        or (new.line_kind = 'ordinary') <> (new.amount <> 0);

    select raise(abort, 'LED-3: both amounts of a line in euro are the same')
    where new.currency = 'EUR' and new.amount <> new.base_amount;

    select raise(abort, 'LED-4: an amount in another currency has a rate with its basis, date and source, and euro has none')
    where (new.rate is not null) + (new.rate_basis is not null) + (new.rate_date is not null) + (new.rate_source is not null)
        not in (case when new.currency = 'EUR' then 0 else 4 end, case when new.currency <> 'EUR' and new.amount <> 0 then 4 else 0 end);

    select raise(abort, 'LED-4: a rate is above zero, with a known basis, a date and a source')
    where new.rate_basis not in ('foreign_per_base', 'base_per_foreign') or new.rate_source = '' or new.rate not glob '*[1-9]*'
        or new.rate_date is not date(new.rate_date, '+0 days');

    select raise(abort, 'LED-4: a rate is text with at most 12 digits before and after the point')
    where new.rate is not null and (typeof(new.rate) <> 'text' or length(cast(new.rate as blob)) <> length(new.rate)
        or new.rate glob '*[^0-9.]*' or new.rate glob '*.*.*' or new.rate glob '.*' or new.rate glob '*.'
        or length(new.rate) - instr(new.rate || '.', '.') > 12 or instr(new.rate || '.', '.') > 13);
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

    select raise(abort, 'LED-3: a currency has 0 to 4 decimals, and the euro has 2')
    where typeof(new.currency_exponent) <> 'integer' or new.currency_exponent not between 0 and 4
        or (new.currency = 'EUR' and new.currency_exponent <> 2);

    select raise(abort, 'LED-2: lines are numbered from 1')
    where typeof(new.line_no) <> 'integer' or new.line_no < 1;

    select raise(abort, 'LED-1: one of the amounts of a line is not zero')
    where new.amount = 0 and new.base_amount = 0;

    select raise(abort, 'LED-1: both amounts of a line are debit, or both are credit')
    where (new.amount > 0 and new.base_amount < 0) or (new.amount < 0 and new.base_amount > 0);

    select raise(abort, 'LED-1: only an exchange difference or revaluation has no amount, and it never has one')
    where new.line_kind is null or new.line_kind not in ('ordinary', 'exchange_difference', 'revaluation')
        or (new.line_kind = 'ordinary') <> (new.amount <> 0);

    select raise(abort, 'LED-3: both amounts of a line in euro are the same')
    where new.currency = 'EUR' and new.amount <> new.base_amount;

    select raise(abort, 'LED-4: an amount in another currency has a rate with its basis, date and source, and euro has none')
    where (new.rate is not null) + (new.rate_basis is not null) + (new.rate_date is not null) + (new.rate_source is not null)
        not in (case when new.currency = 'EUR' then 0 else 4 end, case when new.currency <> 'EUR' and new.amount <> 0 then 4 else 0 end);

    select raise(abort, 'LED-4: a rate is above zero, with a known basis, a date and a source')
    where new.rate_basis not in ('foreign_per_base', 'base_per_foreign') or new.rate_source = '' or new.rate not glob '*[1-9]*'
        or new.rate_date is not date(new.rate_date, '+0 days');

    select raise(abort, 'LED-4: a rate is text with at most 12 digits before and after the point')
    where new.rate is not null and (typeof(new.rate) <> 'text' or length(cast(new.rate as blob)) <> length(new.rate)
        or new.rate glob '*[^0-9.]*' or new.rate glob '*.*.*' or new.rate glob '.*' or new.rate glob '*.'
        or length(new.rate) - instr(new.rate || '.', '.') > 12 or instr(new.rate || '.', '.') > 13);
end;
-- next
create trigger journal_lines_delete before delete on journal_lines
begin
    select raise(abort, 'DATA-1: the entry of this line is missing')
    where not exists (select 1 from journal_entries where id = old.journal_entry_id);

    select raise(abort, 'LED-2: lines of a final entry cannot be deleted')
    where exists (select 1 from journal_entries where id = old.journal_entry_id and status = 'final');
end;
