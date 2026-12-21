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

    if exists (select 1 from inserted where currency_exponent not between 0 and 4 or (currency = 'EUR' and currency_exponent <> 2))
        throw 50000, 'LED-3: a currency has 0 to 4 decimals, and the euro has 2', 1;

    if exists (select 1 from inserted where line_no < 1)
        throw 50000, 'LED-2: lines are numbered from 1', 1;

    if exists (select 1 from inserted where amount = 0 and base_amount = 0)
        throw 50000, 'LED-1: one of the amounts of a line is not zero', 1;

    if exists (select 1 from inserted where sign(amount) = -sign(base_amount) and amount <> 0)
        throw 50000, 'LED-1: both amounts of a line are debit, or both are credit', 1;

    if exists (
        select 1 from inserted
        where cast(line_kind as varbinary(60)) not in (cast(N'ordinary' as varbinary(60)), cast(N'exchange_difference' as varbinary(60)), cast(N'revaluation' as varbinary(60)))
            or (line_kind = 'ordinary' and amount = 0) or (line_kind <> 'ordinary' and amount <> 0)
    )
        throw 50000, 'LED-1: only an exchange difference or revaluation has no amount, and it never has one', 1;

    if exists (select 1 from inserted where currency = 'EUR' and amount <> base_amount)
        throw 50000, 'LED-3: both amounts of a line in euro are the same', 1;

    if exists (
        select 1 from inserted
        where (currency = 'EUR' and (rate is not null or rate_basis is not null or rate_date is not null or rate_source is not null))
            or (currency <> 'EUR' and (rate is null or rate_basis is null or rate_date is null or rate_source is null)
                and (amount <> 0 or rate is not null or rate_basis is not null or rate_date is not null or rate_source is not null))
    )
        throw 50000, 'LED-4: an amount in another currency has a rate with its basis, date and source, and euro has none', 1;

    if exists (
        select 1 from inserted
        where rate <= 0 or rate_source = ''
            or cast(rate_basis as varbinary(40)) not in (cast(N'foreign_per_base' as varbinary(40)), cast(N'base_per_foreign' as varbinary(40)))
    )
        throw 50000, 'LED-4: a rate is above zero, with a known basis, a date and a source', 1;
end;
