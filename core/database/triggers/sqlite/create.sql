-- REPLACE deletes the old row without firing a delete trigger, so every insert trigger looks for the row it would replace.
-- SQLite does not enforce column types, so whole amounts and plain dates are checked here too. The '+0 days' rejects 30 February.
-- Text functions stop at a zero byte, so the length of a currency is counted in bytes.

create trigger administrations_insert before insert on administrations
begin
    select raise(abort, 'DATA-1: an administration with periods or entries keeps its base currency')
    where exists (select 1 from administrations where id = new.id and base_currency is not new.base_currency)
        and (exists (select 1 from periods where administration_id = new.id) or exists (select 1 from journal_entries where administration_id = new.id));
end;
-- next
create trigger administrations_update before update on administrations
begin
    select raise(abort, 'DATA-1: the id of an administration never changes')
    where new.id is not old.id;

    select raise(abort, 'DATA-1: an administration with periods or entries keeps its base currency')
    where new.base_currency is not old.base_currency
        and (exists (select 1 from periods where administration_id = old.id) or exists (select 1 from journal_entries where administration_id = old.id));
end;
-- next
create trigger administrations_delete before delete on administrations
when exists (select 1 from periods where administration_id = old.id) or exists (select 1 from journal_entries where administration_id = old.id)
begin
    select raise(abort, 'DATA-1: an administration with periods or entries cannot be deleted');
end;
-- next
create trigger periods_insert before insert on periods
begin
    select raise(abort, 'LED-8: a closed period, or one with entries, cannot be replaced')
    where exists (select 1 from journal_entries where period_id = new.id)
        or exists (select 1 from periods where id = new.id and closed_at is not null);

    select raise(abort, 'LED-8: period dates are written as YYYY-MM-DD, and the end is not before the start')
    where new.starts_on is not date(new.starts_on, '+0 days') or new.ends_on is not date(new.ends_on, '+0 days')
        or new.starts_on > new.ends_on;

    select raise(abort, 'LED-8: the closing moment is written as YYYY-MM-DD HH:MM:SS')
    where new.closed_at is not datetime(new.closed_at, '+0 days');

    select raise(abort, 'DATA-1: the administration does not exist')
    where not exists (select 1 from administrations where id = new.administration_id);

    select raise(abort, 'LED-8: periods of an administration cannot overlap')
    where exists (
        select 1 from periods
        where administration_id = new.administration_id and starts_on <= new.ends_on and ends_on >= new.starts_on and id is not new.id
    );
end;
-- next
create trigger periods_update before update on periods
begin
    select raise(abort, 'LED-8: the id of a period never changes')
    where new.id is not old.id;

    select raise(abort, 'LED-8: a closed period keeps its closing moment until it is reopened')
    where new.closed_at <> old.closed_at;

    select raise(abort, 'LED-8: a closed period, or one with entries, keeps its dates, number, fiscal year and administration')
    where (new.administration_id is not old.administration_id or new.fiscal_year_id is not old.fiscal_year_id or new.number is not old.number
            or new.starts_on is not old.starts_on or new.ends_on is not old.ends_on)
        and (old.closed_at is not null or exists (select 1 from journal_entries where period_id = old.id));

    select raise(abort, 'LED-8: period dates are written as YYYY-MM-DD, and the end is not before the start')
    where new.starts_on is not date(new.starts_on, '+0 days') or new.ends_on is not date(new.ends_on, '+0 days')
        or new.starts_on > new.ends_on;

    select raise(abort, 'LED-8: the closing moment is written as YYYY-MM-DD HH:MM:SS')
    where new.closed_at is not datetime(new.closed_at, '+0 days');

    select raise(abort, 'DATA-1: the administration does not exist')
    where not exists (select 1 from administrations where id = new.administration_id);

    select raise(abort, 'LED-8: periods of an administration cannot overlap')
    where exists (
        select 1 from periods
        where administration_id = new.administration_id and starts_on <= new.ends_on and ends_on >= new.starts_on and id is not old.id
    );
end;
-- next
create trigger periods_delete before delete on periods
when old.closed_at is not null or exists (select 1 from journal_entries where period_id = old.id)
begin
    select raise(abort, 'LED-8: a closed period, or one with entries, cannot be deleted');
end;
