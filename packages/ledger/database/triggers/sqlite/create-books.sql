-- What a final entry refers to stays what it was. REPLACE keeps the id, or a foreign key refuses it.

create trigger accounts_insert before insert on accounts
begin
    select raise(abort, 'LED-2: an account with final entries keeps its code, type and uuid')
    where exists (select 1 from accounts where id = new.id and (uuid is not new.uuid or code is not new.code or type is not new.type))
        and exists (
        select 1 from journal_lines l join journal_entries e on e.id = l.journal_entry_id where l.account_id = new.id and e.status = 'final'
    );
end;
-- next
create trigger accounts_update before update on accounts
when new.uuid is not old.uuid or new.code is not old.code or new.type is not old.type
begin
    select raise(abort, 'LED-2: an account with final entries keeps its code, type and uuid')
    where exists (
        select 1 from journal_lines l join journal_entries e on e.id = l.journal_entry_id where l.account_id = old.id and e.status = 'final'
    );
end;
-- next
create trigger account_rgs_mappings_insert before insert on account_rgs_mappings
begin
    select raise(abort, 'LED-2: an account with final entries keeps an RGS code, which can only be replaced')
    where exists (
        select 1 from account_rgs_mappings m
            join journal_lines l on l.account_id = m.account_id join journal_entries e on e.id = l.journal_entry_id
        where e.status = 'final' and (m.id = new.id or (m.account_id = new.account_id and m.rgs_version = new.rgs_version))
            and (m.account_id is not new.account_id or m.rgs_version is not new.rgs_version or new.rgs_code is '')
    );
end;
-- next
create trigger account_rgs_mappings_update before update on account_rgs_mappings
when new.account_id is not old.account_id or new.rgs_version is not old.rgs_version or new.rgs_code is ''
begin
    select raise(abort, 'LED-2: an account with final entries keeps an RGS code, which can only be replaced')
    where exists (
        select 1 from journal_lines l join journal_entries e on e.id = l.journal_entry_id where l.account_id = old.account_id and e.status = 'final'
    );
end;
-- next
create trigger account_rgs_mappings_delete before delete on account_rgs_mappings
begin
    select raise(abort, 'LED-2: an account with final entries keeps an RGS code, which can only be replaced')
    where exists (
        select 1 from journal_lines l join journal_entries e on e.id = l.journal_entry_id where l.account_id = old.account_id and e.status = 'final'
    );
end;
-- next
create trigger journals_insert before insert on journals
begin
    select raise(abort, 'LED-2: a journal with final entries keeps its code, type, uuid, account and currency')
    where exists (
        select 1 from journals where id = new.id and (uuid is not new.uuid or code is not new.code or type is not new.type
            or offset_account_id is not new.offset_account_id or fixed_currency is not new.fixed_currency)
    ) and exists (select 1 from journal_entries where journal_id = new.id and status = 'final');
end;
-- next
create trigger journals_update before update on journals
when new.uuid is not old.uuid or new.code is not old.code or new.type is not old.type
    or new.offset_account_id is not old.offset_account_id or new.fixed_currency is not old.fixed_currency
begin
    select raise(abort, 'LED-2: a journal with final entries keeps its code, type, uuid, account and currency')
    where exists (select 1 from journal_entries where journal_id = old.id and status = 'final');
end;
-- next
create trigger fiscal_years_insert before insert on fiscal_years
begin
    select raise(abort, 'LED-2: a fiscal year with entries keeps its dates, number prefix and uuid')
    where exists (
        select 1 from fiscal_years where id = new.id
            and (uuid is not new.uuid or starts_on is not new.starts_on or ends_on is not new.ends_on or number_prefix is not new.number_prefix)
    ) and exists (select 1 from journal_entries e join periods p on p.id = e.period_id where p.fiscal_year_id = new.id);
end;
-- next
create trigger fiscal_years_update before update on fiscal_years
when new.uuid is not old.uuid or new.starts_on is not old.starts_on or new.ends_on is not old.ends_on or new.number_prefix is not old.number_prefix
begin
    select raise(abort, 'LED-2: a fiscal year with entries keeps its dates, number prefix and uuid')
    where exists (select 1 from journal_entries e join periods p on p.id = e.period_id where p.fiscal_year_id = old.id);
end;
