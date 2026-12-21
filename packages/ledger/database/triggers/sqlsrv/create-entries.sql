create trigger journal_entries_insert on journal_entries after insert as
begin
    set nocount on;

    if exists (
        select 1 from inserted
        where cast(status as varbinary(20)) <> cast(N'draft' as varbinary(20)) 
            or number is not null or approved_by is not null or posted_at is not null
    )
        throw 50000, 'LED-2: a new entry starts as a draft', 1;

    if exists (select 1 from inserted where cast(kind as varbinary(40)) <> cast(N'ordinary' as varbinary(40)))
        throw 50000, 'LED-2: the kind of an entry is ordinary', 1;
end;
-- next
create trigger journal_entries_guard on journal_entries after update, delete as
begin
    set nocount on;

    if exists (select 1 from deleted where status = 'final')
        throw 50000, 'LED-2: a final entry never changes and cannot be deleted', 1;

    if exists (select 1 from inserted i join deleted d on d.id = i.id where i.administration_id <> d.administration_id)
        throw 50000, 'DATA-1: an entry stays in its administration', 1;

    if exists (
        select 1 from inserted
        where cast(status as varbinary(20)) not in (cast(N'draft' as varbinary(20)), cast(N'final' as varbinary(20)))
            or (status = 'final' and (number is null or number < 1 or approved_by is null or approved_by = '' or posted_at is null))
            or (status = 'draft' and (number is not null or approved_by is not null or posted_at is not null))
    )
        throw 50000, 'LED-2: the status is draft, or final with a number, a moment and who approved it', 1;

    if exists (select 1 from inserted where cast(kind as varbinary(40)) <> cast(N'ordinary' as varbinary(40)))
        throw 50000, 'LED-2: the kind of an entry is ordinary', 1;

    if not exists (select 1 from inserted where status = 'final')
        return;

    -- The locks here keep the books as they are until this transaction ends, and let others finalize too.
    -- The sums read, and so lock, every row; EXISTS would stop at the first.
    declare @closed int, @outside int, @blocked int;
    select
        @blocked = sum(case when j.blocked_at is null then 0 else 1 end),
        @closed = sum(case when p.closed_at is null then 0 else 1 end),
        @outside = sum(case when i.entry_date between p.starts_on and p.ends_on then 0 else 1 end)
    from inserted i join periods p with (holdlock, forceseek) on p.id = i.period_id
        join journals j with (holdlock, forceseek) on j.id = i.journal_id
    where i.status = 'final';

    if @closed > 0
        throw 50000, 'LED-8: the period is closed', 1;

    if @outside > 0
        throw 50000, 'LED-8: the entry date is outside the period', 1;

    if @blocked > 0
        throw 50000, 'LED-2: the journal is blocked', 1;

    if exists (
        select 1 from inserted i where i.status = 'final' and i.number > 1 and not exists (
            select 1 from journal_entries e with (readcommittedlock, forceseek)
            where e.journal_id = i.journal_id and e.fiscal_year_id = i.fiscal_year_id and e.number = i.number - 1 and e.status = 'final'
        )
    )
        throw 50000, 'LED-7: the numbers of a journal and fiscal year have no gap', 1;

    if exists (
        select 1 from inserted i
        where i.status = 'final'
            and (select count(*) from journal_lines l with (readcommittedlock, forceseek) where l.journal_entry_id = i.id) < 2
    )
        throw 50000, 'LED-1: a final entry has at least two lines', 1;

    if exists (
        select 1 from inserted i join journal_lines l with (readcommittedlock, forceseek) on l.journal_entry_id = i.id
        where i.status = 'final'
        group by i.id, l.currency
        having sum(cast(l.amount as decimal(38, 0))) <> 0 or sum(cast(l.base_amount as decimal(38, 0))) <> 0
    )
        throw 50000, 'LED-1: debit and credit differ in at least one currency', 1;

    select @blocked = sum(case when a.blocked_at is null and m.codes > 0 then 0 else 1 end)
    from inserted i join journal_lines l with (readcommittedlock, forceseek) on l.journal_entry_id = i.id
        join accounts a with (holdlock, forceseek) on a.id = l.account_id
        cross apply (select count(*) as codes from account_rgs_mappings with (holdlock, forceseek) where account_id = a.id and rgs_code <> '') m
    where i.status = 'final';

    if @blocked > 0
        throw 50000, 'LED-2: an account is blocked or has no RGS code', 1;

    if exists (
        select 1 from inserted i join journal_lines l with (readcommittedlock, forceseek) on l.journal_entry_id = i.id
            join accounts a with (readcommittedlock, forceseek) on a.id = l.account_id
        where i.status = 'final' and a.code = '1190'
        group by i.id having sum(cast(l.base_amount as decimal(38, 0))) <> 0
    )
        throw 50000, 'LED-1: account 1190, for exchanging currencies, does not end at zero', 1;

    if exists (
        select 1 from inserted i join journal_lines l with (readcommittedlock, forceseek) on l.journal_entry_id = i.id
            join journals j with (readcommittedlock, forceseek) on j.offset_account_id = l.account_id
        where i.status = 'final' and j.fixed_currency <> l.currency
            and (j.blocked_at is null or exists (select 1 from journal_entries e with (readcommittedlock, forceseek) where e.journal_id = j.id))
    )
        throw 50000, 'LED-3: a line on a bank or cash account is in the currency of its journal', 1;
end;
