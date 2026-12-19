-- Also used for MariaDB.
-- Reads of other tables lock, because a plain read in REPEATABLE READ may be out of date. A share lock, because MySQL refuses
-- FOR UPDATE in a trigger when the statement itself also reads that table, as INSERT ... SELECT may do.
-- With IGNORE or outside strict mode, MySQL replaces NULL after the trigger and an invalid date, by 0000-00-00, before it.
-- So every check also has to refuse NULL, and dates before the year 1000, the first that MySQL supports.
-- Outside strict mode 2026-02-30 and 2026-02-00 are stored too. Adding zero days to them gives NULL or another date.
-- The status is compared as binary: the collation of the column ignores case and trailing spaces.

create trigger administrations_update before update on administrations for each row
begin
    if not (new.id <=> old.id) then
        signal sqlstate '45000' set message_text = 'DATA-1: the id of an administration never changes';
    end if;

    if not (cast(new.base_currency as binary) <=> cast(old.base_currency as binary)) and (
        exists (select 1 from periods where administration_id = old.id lock in share mode)
        or exists (select 1 from journal_entries where administration_id = old.id lock in share mode)
    ) then
        signal sqlstate '45000' set message_text = 'DATA-1: an administration with periods or entries keeps its base currency';
    end if;
end;
-- next
create trigger administrations_delete before delete on administrations for each row
begin
    if exists (select 1 from periods where administration_id = old.id lock in share mode)
        or exists (select 1 from journal_entries where administration_id = old.id lock in share mode) then
        signal sqlstate '45000' set message_text = 'DATA-1: an administration with periods or entries cannot be deleted';
    end if;
end;
-- next
create trigger periods_insert before insert on periods for each row
begin
    declare administration bigint unsigned;

    if new.administration_id is null or new.fiscal_year_id is null or new.number is null or new.starts_on is null or new.ends_on is null
        or new.starts_on < '1000-01-01' or new.starts_on > new.ends_on
        or not (new.starts_on <=> new.starts_on + interval 0 day and new.ends_on <=> new.ends_on + interval 0 day) then
        signal sqlstate '45000' set message_text = 'LED-8: a period has an administration, fiscal year, number, start and an end that is not earlier';
    end if;

    if new.closed_at < '1000-01-01' or not (new.closed_at <=> new.closed_at + interval 0 day) then
        signal sqlstate '45000' set message_text = 'LED-8: the closing moment of a period exists';
    end if;

    -- Locking the administration makes a second new period wait, so that it sees this one.
    select id into administration from administrations where id = new.administration_id for update;

    if administration is null then
        signal sqlstate '45000' set message_text = 'DATA-1: the administration does not exist';
    end if;

    if exists (
        select 1 from periods
        where administration_id = new.administration_id and starts_on <= new.ends_on and ends_on >= new.starts_on
        lock in share mode
    ) then
        signal sqlstate '45000' set message_text = 'LED-8: periods of an administration cannot overlap';
    end if;
end;
-- next
create trigger periods_update before update on periods for each row
begin
    declare administration bigint unsigned;

    if not (new.id <=> old.id) then
        signal sqlstate '45000' set message_text = 'LED-8: the id of a period never changes';
    end if;

    if new.closed_at < '1000-01-01' or not (new.closed_at <=> new.closed_at + interval 0 day) then
        signal sqlstate '45000' set message_text = 'LED-8: the closing moment of a period exists';
    end if;

    if new.closed_at <> old.closed_at then
        signal sqlstate '45000' set message_text = 'LED-8: a closed period keeps its closing moment until it is reopened';
    end if;

    if not (new.administration_id <=> old.administration_id and new.fiscal_year_id <=> old.fiscal_year_id and new.number <=> old.number
        and new.starts_on <=> old.starts_on and new.ends_on <=> old.ends_on) then
        if old.closed_at is not null or exists (select 1 from journal_entries where period_id = old.id lock in share mode) then
            signal sqlstate '45000' set message_text = 'LED-8: a closed period, or one with entries, keeps its dates, number, fiscal year and administration';
        end if;

        if new.administration_id is null or new.fiscal_year_id is null or new.number is null or new.starts_on is null or new.ends_on is null
            or new.starts_on < '1000-01-01' or new.starts_on > new.ends_on
            or not (new.starts_on <=> new.starts_on + interval 0 day and new.ends_on <=> new.ends_on + interval 0 day) then
            signal sqlstate '45000' set message_text = 'LED-8: a period has an administration, fiscal year, number, start and an end that is not earlier';
        end if;

        -- Locking the administration makes a second new period wait, so that it sees this one.
        select id into administration from administrations where id = new.administration_id for update;

        if administration is null then
            signal sqlstate '45000' set message_text = 'DATA-1: the administration does not exist';
        end if;

        if exists (
            select 1 from periods
            where administration_id = new.administration_id and starts_on <= new.ends_on and ends_on >= new.starts_on and id <> old.id
            lock in share mode
        ) then
            signal sqlstate '45000' set message_text = 'LED-8: periods of an administration cannot overlap';
        end if;
    end if;
end;
-- next
create trigger periods_delete before delete on periods for each row
begin
    if old.closed_at is not null or exists (select 1 from journal_entries where period_id = old.id lock in share mode) then
        signal sqlstate '45000' set message_text = 'LED-8: a closed period, or one with entries, cannot be deleted';
    end if;
end;
-- next
create trigger journal_entries_insert before insert on journal_entries for each row
begin
    if new.status is null or cast(new.status as binary) <> 'draft' or new.finalized_at is not null then
        signal sqlstate '45000' set message_text = 'LED-2: a new entry starts as a draft';
    end if;

    if new.administration_id is null then
        signal sqlstate '45000' set message_text = 'DATA-1: an entry has an administration';
    end if;

    if new.period_id is null or new.entry_date is null or new.entry_date < '1000-01-01'
        or not (new.entry_date <=> new.entry_date + interval 0 day) then
        signal sqlstate '45000' set message_text = 'LED-8: an entry has a period and a date';
    end if;
end;
-- next
create trigger journal_entries_update before update on journal_entries for each row
begin
    declare is_open, is_inside boolean;
    declare line_count, foreign_lines, unbalanced int;

    if old.status = 'final' then
        signal sqlstate '45000' set message_text = 'LED-2: a final entry never changes';
    end if;

    if not (new.id <=> old.id) then
        signal sqlstate '45000' set message_text = 'LED-2: the id of an entry never changes';
    end if;

    if not (new.administration_id <=> old.administration_id) then
        signal sqlstate '45000' set message_text = 'DATA-1: an entry stays in its administration';
    end if;

    if new.status is null or cast(new.status as binary) not in ('draft', 'final')
        or (new.status = 'final') <> (new.finalized_at is not null) or new.finalized_at < '1000-01-01'
        or not (new.finalized_at <=> new.finalized_at + interval 0 day) then
        signal sqlstate '45000' set message_text = 'LED-2: the status is draft, or final with a date';
    end if;

    if new.period_id is null or new.entry_date is null or new.entry_date < '1000-01-01'
        or not (new.entry_date <=> new.entry_date + interval 0 day) then
        signal sqlstate '45000' set message_text = 'LED-8: an entry has a period and a date';
    end if;

    if new.status = 'final' then
        -- The share lock keeps the period open until this transaction ends, and lets others finalize in it too.
        select closed_at is null, new.entry_date between starts_on and ends_on into is_open, is_inside
        from periods where id = new.period_id and administration_id = new.administration_id lock in share mode;

        if is_open is null then
            signal sqlstate '45000' set message_text = 'DATA-1: the period belongs to another administration';
        end if;

        if not is_open then
            signal sqlstate '45000' set message_text = 'LED-8: the period is closed';
        end if;

        if not is_inside then
            signal sqlstate '45000' set message_text = 'LED-8: the entry date is outside the period';
        end if;

        select count(*), coalesce(sum(administration_id <> new.administration_id), 0) into line_count, foreign_lines
        from journal_lines where journal_entry_id = new.id lock in share mode;

        if foreign_lines > 0 then
            signal sqlstate '45000' set message_text = 'DATA-1: a line belongs to another administration';
        end if;

        if line_count < 2 then
            signal sqlstate '45000' set message_text = 'LED-1: a final entry has at least two lines';
        end if;

        select count(*) into unbalanced from (
            select currency from journal_lines where journal_entry_id = new.id
            group by currency having sum(amount) <> 0 or sum(base_amount) <> 0
            lock in share mode
        ) as totals;

        if unbalanced > 0 then
            signal sqlstate '45000' set message_text = 'LED-1: debit and credit differ in at least one currency';
        end if;
    end if;
end;
-- next
create trigger journal_entries_delete before delete on journal_entries for each row
begin
    if old.status = 'final' then
        signal sqlstate '45000' set message_text = 'LED-2: a final entry cannot be deleted';
    end if;
end;
-- next
create trigger journal_lines_insert before insert on journal_lines for each row
begin
    declare entry_status varchar(10);

    -- Locking the entry makes finalizing wait for this line, and this line wait for finalizing.
    select status into entry_status from journal_entries
    where id = new.journal_entry_id and administration_id = new.administration_id lock in share mode;

    if entry_status is null then
        signal sqlstate '45000' set message_text = 'DATA-1: the entry belongs to another administration';
    end if;

    if entry_status = 'final' then
        signal sqlstate '45000' set message_text = 'LED-2: a final entry takes no new lines';
    end if;

    if new.currency is null or new.currency collate utf8mb4_bin not regexp '^[A-Z]{3}$' then
        signal sqlstate '45000' set message_text = 'LED-3: a currency is three capitals';
    end if;

    if new.amount is null or new.base_amount is null then
        signal sqlstate '45000' set message_text = 'LED-3: a line has an amount and a base amount';
    end if;

    if new.amount = 0 and new.base_amount = 0 then
        signal sqlstate '45000' set message_text = 'LED-1: one of the amounts of a line is not zero';
    end if;

    if sign(new.amount) = -sign(new.base_amount) then
        signal sqlstate '45000' set message_text = 'LED-1: both amounts of a line are debit, or both are credit';
    end if;
end;
-- next
create trigger journal_lines_update before update on journal_lines for each row
begin
    declare old_status, new_status varchar(10);

    select status into old_status from journal_entries where id = old.journal_entry_id lock in share mode;

    if old_status is null then
        signal sqlstate '45000' set message_text = 'DATA-1: the entry of this line is missing';
    end if;

    if old_status = 'final' then
        signal sqlstate '45000' set message_text = 'LED-2: lines of a final entry never change';
    end if;

    if not (new.id <=> old.id) then
        signal sqlstate '45000' set message_text = 'LED-2: the id of a line never changes';
    end if;

    select status into new_status from journal_entries
    where id = new.journal_entry_id and administration_id = new.administration_id lock in share mode;

    if new_status is null then
        signal sqlstate '45000' set message_text = 'DATA-1: the entry belongs to another administration';
    end if;

    if new_status = 'final' then
        signal sqlstate '45000' set message_text = 'LED-2: a final entry takes no new lines';
    end if;

    if new.currency is null or new.currency collate utf8mb4_bin not regexp '^[A-Z]{3}$' then
        signal sqlstate '45000' set message_text = 'LED-3: a currency is three capitals';
    end if;

    if new.amount is null or new.base_amount is null then
        signal sqlstate '45000' set message_text = 'LED-3: a line has an amount and a base amount';
    end if;

    if new.amount = 0 and new.base_amount = 0 then
        signal sqlstate '45000' set message_text = 'LED-1: one of the amounts of a line is not zero';
    end if;

    if sign(new.amount) = -sign(new.base_amount) then
        signal sqlstate '45000' set message_text = 'LED-1: both amounts of a line are debit, or both are credit';
    end if;
end;
-- next
create trigger journal_lines_delete before delete on journal_lines for each row
begin
    declare entry_status varchar(10);

    select status into entry_status from journal_entries where id = old.journal_entry_id lock in share mode;

    if entry_status is null then
        signal sqlstate '45000' set message_text = 'DATA-1: the entry of this line is missing';
    end if;

    if entry_status = 'final' then
        signal sqlstate '45000' set message_text = 'LED-2: lines of a final entry cannot be deleted';
    end if;
end;
