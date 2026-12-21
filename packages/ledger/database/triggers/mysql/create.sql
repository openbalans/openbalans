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
