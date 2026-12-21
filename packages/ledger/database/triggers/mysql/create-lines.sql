create trigger journal_lines_insert before insert on journal_lines for each row
begin
    declare entry_status varchar(10);
    declare rate_parts int;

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

    if new.currency_exponent is null or new.currency_exponent not between 0 and 4 or (new.currency = 'EUR' and new.currency_exponent <> 2) then
        signal sqlstate '45000' set message_text = 'LED-3: a currency has 0 to 4 decimals, and the euro has 2';
    end if;

    if new.line_no is null or new.line_no < 1 or new.account_id is null then
        signal sqlstate '45000' set message_text = 'LED-2: a line has an account and a number from 1';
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

    if new.line_kind is null or cast(new.line_kind as binary) not in ('ordinary', 'exchange_difference', 'revaluation')
        or (new.line_kind = 'ordinary') <> (new.amount <> 0) then
        signal sqlstate '45000' set message_text = 'LED-1: only an exchange difference or revaluation has no amount, and it never has one';
    end if;

    if new.currency = 'EUR' and new.amount <> new.base_amount then
        signal sqlstate '45000' set message_text = 'LED-3: both amounts of a line in euro are the same';
    end if;

    set rate_parts = (new.rate is not null) + (new.rate_basis is not null) + (new.rate_date is not null) + (new.rate_source is not null);

    if (new.currency = 'EUR' and rate_parts <> 0) or (new.currency <> 'EUR' and rate_parts <> 4 and (rate_parts <> 0 or new.amount <> 0)) then
        signal sqlstate '45000' set message_text = 'LED-4: an amount in another currency has a rate with its basis, date and source, and euro has none';
    end if;

    if new.rate <= 0 or cast(new.rate_basis as binary) not in ('foreign_per_base', 'base_per_foreign') or new.rate_source = ''
        or new.rate_date < '1000-01-01' or not (new.rate_date <=> new.rate_date + interval 0 day) then
        signal sqlstate '45000' set message_text = 'LED-4: a rate is above zero, with a known basis, a date and a source';
    end if;
end;
-- next
create trigger journal_lines_update before update on journal_lines for each row
begin
    declare old_status, new_status varchar(10);
    declare rate_parts int;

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

    if new.currency_exponent is null or new.currency_exponent not between 0 and 4 or (new.currency = 'EUR' and new.currency_exponent <> 2) then
        signal sqlstate '45000' set message_text = 'LED-3: a currency has 0 to 4 decimals, and the euro has 2';
    end if;

    if new.line_no is null or new.line_no < 1 or new.account_id is null then
        signal sqlstate '45000' set message_text = 'LED-2: a line has an account and a number from 1';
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

    if new.line_kind is null or cast(new.line_kind as binary) not in ('ordinary', 'exchange_difference', 'revaluation')
        or (new.line_kind = 'ordinary') <> (new.amount <> 0) then
        signal sqlstate '45000' set message_text = 'LED-1: only an exchange difference or revaluation has no amount, and it never has one';
    end if;

    if new.currency = 'EUR' and new.amount <> new.base_amount then
        signal sqlstate '45000' set message_text = 'LED-3: both amounts of a line in euro are the same';
    end if;

    set rate_parts = (new.rate is not null) + (new.rate_basis is not null) + (new.rate_date is not null) + (new.rate_source is not null);

    if (new.currency = 'EUR' and rate_parts <> 0) or (new.currency <> 'EUR' and rate_parts <> 4 and (rate_parts <> 0 or new.amount <> 0)) then
        signal sqlstate '45000' set message_text = 'LED-4: an amount in another currency has a rate with its basis, date and source, and euro has none';
    end if;

    if new.rate <= 0 or cast(new.rate_basis as binary) not in ('foreign_per_base', 'base_per_foreign') or new.rate_source = ''
        or new.rate_date < '1000-01-01' or not (new.rate_date <=> new.rate_date + interval 0 day) then
        signal sqlstate '45000' set message_text = 'LED-4: a rate is above zero, with a known basis, a date and a source';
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
