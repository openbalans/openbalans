-- What a final entry refers to stays what it was. A change waits for the lock of an entry that becomes final, and then sees it.

create trigger accounts_guard on accounts after update as
begin
    set nocount on;

    if exists (
        select 1 from inserted i join deleted d on d.id = i.id
        where (cast(i.uuid as varbinary(80)) <> cast(d.uuid as varbinary(80)) or cast(i.code as varbinary(80)) <> cast(d.code as varbinary(80)) or cast(i.type as varbinary(80)) <> cast(d.type as varbinary(80)))
            and exists (
                select 1 from journal_lines l with (readcommittedlock, forceseek) join journal_entries e with (readcommittedlock, forceseek) on e.id = l.journal_entry_id
                where l.account_id = d.id and e.status = 'final'
            )
    )
        throw 50000, 'LED-2: an account with final entries keeps its code, type and uuid', 1;
end;
-- next
create trigger account_rgs_mappings_guard on account_rgs_mappings after update, delete as
begin
    set nocount on;

    if exists (
        select 1 from deleted d left join inserted i on i.id = d.id
        where (i.id is null or i.account_id <> d.account_id or cast(i.rgs_version as varbinary(20)) <> cast(d.rgs_version as varbinary(20)) or i.rgs_code = '')
            and exists (
                select 1 from journal_lines l with (readcommittedlock, forceseek) join journal_entries e with (readcommittedlock, forceseek) on e.id = l.journal_entry_id
                where l.account_id = d.account_id and e.status = 'final'
            )
    )
        throw 50000, 'LED-2: an account with final entries keeps an RGS code, which can only be replaced', 1;
end;
-- next
create trigger journals_guard on journals after update as
begin
    set nocount on;

    if exists (
        select 1 from inserted i join deleted d on d.id = i.id
        where (cast(i.uuid as varbinary(80)) <> cast(d.uuid as varbinary(80)) or cast(i.code as varbinary(80)) <> cast(d.code as varbinary(80)) or cast(i.type as varbinary(80)) <> cast(d.type as varbinary(80))
                or isnull(i.offset_account_id, 0) <> isnull(d.offset_account_id, 0)
                or cast(isnull(i.fixed_currency, '') as varbinary(6)) <> cast(isnull(d.fixed_currency, '') as varbinary(6)))
            and exists (select 1 from journal_entries e with (readcommittedlock, forceseek) where e.journal_id = d.id and e.status = 'final')
    )
        throw 50000, 'LED-2: a journal with final entries keeps its code, type, uuid, account and currency', 1;
end;
-- next
create trigger fiscal_years_guard on fiscal_years after update as
begin
    set nocount on;

    if exists (
        select 1 from inserted i join deleted d on d.id = i.id
        where (cast(i.uuid as varbinary(80)) <> cast(d.uuid as varbinary(80)) or cast(i.number_prefix as varbinary(80)) <> cast(d.number_prefix as varbinary(80)) or i.starts_on <> d.starts_on or i.ends_on <> d.ends_on)
            and exists (
                select 1 from periods p with (readcommittedlock, forceseek) join journal_entries e with (readcommittedlock, forceseek) on e.period_id = p.id
                where p.fiscal_year_id = d.id
            )
    )
        throw 50000, 'LED-2: a fiscal year with entries keeps its dates, number prefix and uuid', 1;
end;
