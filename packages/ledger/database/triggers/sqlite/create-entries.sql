create trigger journal_entries_insert before insert on journal_entries
begin
    select raise(abort, 'LED-2: a final entry cannot be replaced')
    where exists (
        select 1 from journal_entries
        where status = 'final' and (id = new.id or uuid = new.uuid or reverses_entry_id = new.reverses_entry_id
            or (administration_id = new.administration_id and source_type = new.source_type and source_id = new.source_id
                and source_version = new.source_version and source_part = new.source_part))
    );

    select raise(abort, 'LED-2: a new entry starts as a draft')
    where new.status is not 'draft' or new.number is not null or new.approved_by is not null or new.posted_at is not null;

    select raise(abort, 'LED-8: the dates of an entry are written as YYYY-MM-DD')
    where new.entry_date is not date(new.entry_date, '+0 days') or new.document_date is not date(new.document_date, '+0 days');

    select raise(abort, 'LED-2: the kind of an entry is ordinary')
    where new.kind is not 'ordinary';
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

    select raise(abort, 'LED-2: the status is draft, or final with a number, a moment and who approved it')
    where new.status not in ('draft', 'final') or (new.status = 'final') <> (new.posted_at is not null)
        or (new.status = 'final') <> (new.number is not null) or (new.status = 'final') <> (new.approved_by is not null)
        or new.posted_at is not datetime(new.posted_at, '+0 days') or new.approved_by = '' or new.number < 1
        or typeof(new.number) not in ('integer', 'null');

    select raise(abort, 'LED-8: the dates of an entry are written as YYYY-MM-DD')
    where new.entry_date is not date(new.entry_date, '+0 days') or new.document_date is not date(new.document_date, '+0 days');

    select raise(abort, 'LED-2: the kind of an entry is ordinary')
    where new.kind is not 'ordinary';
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

    select raise(abort, 'LED-2: the journal is blocked')
    where not exists (select 1 from journals where id = new.journal_id and blocked_at is null);

    select raise(abort, 'LED-7: the numbers of a journal and fiscal year have no gap')
    where new.number > 1 and not exists (
        select 1 from journal_entries
        where journal_id = new.journal_id and fiscal_year_id = new.fiscal_year_id and number = new.number - 1 and status = 'final'
    );

    select raise(abort, 'DATA-1: a line belongs to another administration')
    where exists (select 1 from journal_lines where journal_entry_id = new.id and administration_id <> new.administration_id);

    select raise(abort, 'LED-1: a final entry has at least two lines')
    where (select count(*) from journal_lines where journal_entry_id = new.id) < 2;

    select raise(abort, 'LED-1: debit and credit differ in at least one currency')
    where exists (
        -- In two halves, because SQLite stops when a sum of whole numbers no longer fits.
        select 1 from journal_lines where journal_entry_id = new.id
        group by currency
        having sum(amount & 4294967295) % 4294967296 <> 0 or sum(amount >> 32) + sum(amount & 4294967295) / 4294967296 <> 0
            or sum(base_amount & 4294967295) % 4294967296 <> 0 or sum(base_amount >> 32) + sum(base_amount & 4294967295) / 4294967296 <> 0
    );

    select raise(abort, 'LED-2: an account is blocked or has no RGS code')
    where exists (
        select 1 from journal_lines l join accounts a on a.id = l.account_id
        where l.journal_entry_id = new.id and (a.blocked_at is not null
            or not exists (select 1 from account_rgs_mappings m where m.account_id = a.id and m.rgs_code <> ''))
    );

    select raise(abort, 'LED-1: account 1190, for exchanging currencies, does not end at zero')
    where exists (
        select 1 from journal_lines l join accounts a on a.id = l.account_id
        where l.journal_entry_id = new.id and a.code = '1190'
        group by a.id
        having sum(base_amount & 4294967295) % 4294967296 <> 0 or sum(base_amount >> 32) + sum(base_amount & 4294967295) / 4294967296 <> 0
    );

    select raise(abort, 'LED-3: a line on a bank or cash account is in the currency of its journal')
    where exists (
        select 1 from journal_lines l join journals j on j.offset_account_id = l.account_id
        where l.journal_entry_id = new.id and j.fixed_currency <> l.currency
            and (j.blocked_at is null or exists (select 1 from journal_entries e where e.journal_id = j.id))
    );
end;
-- next
create trigger journal_entries_delete before delete on journal_entries
when old.status = 'final'
begin
    select raise(abort, 'LED-2: a final entry cannot be deleted');
end;
