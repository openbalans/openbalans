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
