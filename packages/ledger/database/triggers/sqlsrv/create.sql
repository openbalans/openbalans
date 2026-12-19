-- SQL Server runs a trigger once per statement, after the change, with all rows in inserted and deleted.
-- THROW undoes the statement and the whole transaction around it. Ids are identity columns, which cannot be updated.
-- The hints make the reads lock and see current rows, also in SNAPSHOT and READ UNCOMMITTED transactions.
-- The status is compared as binary: the collation of the column ignores case and trailing spaces.

create trigger administrations_guard on administrations after update, delete as
begin
    set nocount on;

    if exists (
        select 1 from deleted d left join inserted i on i.id = d.id
        where (i.id is null or cast(i.base_currency as varbinary(6)) <> cast(d.base_currency as varbinary(6)))
            and (
                exists (select 1 from periods p with (readcommittedlock, forceseek) where p.administration_id = d.id)
                or exists (select 1 from journal_entries e with (readcommittedlock, forceseek) where e.administration_id = d.id)
            )
    )
        throw 50000, 'DATA-1: an administration with periods or entries keeps its base currency and cannot be deleted', 1;
end;
-- next
create trigger periods_guard on periods after insert, update, delete as
begin
    set nocount on;

    if exists (select 1 from inserted i join deleted d on d.id = i.id where i.closed_at <> d.closed_at)
        throw 50000, 'LED-8: a closed period keeps its closing moment until it is reopened', 1;

    -- Only closed or reopened, or nothing at all.
    if not exists (
            select id, administration_id, fiscal_year_id, number, starts_on, ends_on from inserted
            except select id, administration_id, fiscal_year_id, number, starts_on, ends_on from deleted
        )
        and not exists (select id from deleted except select id from inserted)
        return;

    if exists (
        select 1 from deleted d left join inserted i on i.id = d.id
        where (i.id is null or i.administration_id <> d.administration_id or i.fiscal_year_id <> d.fiscal_year_id or i.number <> d.number
                or i.starts_on <> d.starts_on or i.ends_on <> d.ends_on)
            and (d.closed_at is not null or exists (select 1 from journal_entries e with (readcommittedlock, forceseek) where e.period_id = d.id))
    )
        throw 50000, 'LED-8: a closed period, or one with entries, keeps its dates, number, fiscal year and administration and cannot be deleted', 1;

    if exists (select 1 from inserted where starts_on > ends_on)
        throw 50000, 'LED-8: a period does not end before it starts', 1;

    -- Locking the administrations makes a second new period wait, so that it sees this one.
    declare @administrations int;
    select @administrations = count(*) from administrations with (updlock, holdlock, forceseek)
    where id in (select administration_id from inserted);

    if exists (
        select 1 from inserted i join periods p with (readcommittedlock, forceseek)
            on p.administration_id = i.administration_id and p.starts_on <= i.ends_on and p.ends_on >= i.starts_on and p.id <> i.id
    )
        throw 50000, 'LED-8: periods of an administration cannot overlap', 1;
end;
-- next
create trigger journal_entries_insert on journal_entries after insert as
begin
    set nocount on;

    if exists (
        select 1 from inserted
        where cast(status as varbinary(20)) <> cast(N'draft' as varbinary(20)) or finalized_at is not null
    )
        throw 50000, 'LED-2: a new entry starts as a draft', 1;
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
            or (status = 'final' and finalized_at is null)
            or (status = 'draft' and finalized_at is not null)
    )
        throw 50000, 'LED-2: the status is draft, or final with a date', 1;

    if not exists (select 1 from inserted where status = 'final')
        return;

    -- The lock keeps the period open until this transaction ends, and lets others finalize in it too.
    declare @closed int, @outside int;
    select
        @closed = sum(case when p.closed_at is null then 0 else 1 end),
        @outside = sum(case when i.entry_date between p.starts_on and p.ends_on then 0 else 1 end)
    from inserted i join periods p with (holdlock, forceseek) on p.id = i.period_id
    where i.status = 'final';

    if @closed > 0
        throw 50000, 'LED-8: the period is closed', 1;

    if @outside > 0
        throw 50000, 'LED-8: the entry date is outside the period', 1;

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
end;
-- next
create trigger journal_lines_guard on journal_lines after insert, update, delete as
begin
    set nocount on;

    -- Locking the entries makes finalizing wait for these lines, and these lines wait for finalizing.
    -- The sum reads, and so locks, every entry; EXISTS would stop at the first.
    declare @final int, @missing int;
    select
        @final = sum(case when e.status = 'final' then 1 else 0 end),
        @missing = sum(case when e.id is null then 1 else 0 end)
    from (select journal_entry_id from inserted union select journal_entry_id from deleted) l
    left join journal_entries e with (updlock, holdlock, forceseek) on e.id = l.journal_entry_id;

    if @missing > 0
        throw 50000, 'DATA-1: the entry of this line is missing', 1;

    if @final > 0
        throw 50000, 'LED-2: lines of a final entry never change and cannot be added or deleted', 1;

    if exists (select 1 from inserted where currency collate Latin1_General_BIN2 not like '[A-Z][A-Z][A-Z]')
        throw 50000, 'LED-3: a currency is three capitals', 1;

    if exists (select 1 from inserted where amount = 0 and base_amount = 0)
        throw 50000, 'LED-1: one of the amounts of a line is not zero', 1;

    if exists (select 1 from inserted where sign(amount) = -sign(base_amount) and amount <> 0)
        throw 50000, 'LED-1: both amounts of a line are debit, or both are credit', 1;
end;
