-- What a final entry refers to stays what it was. A change waits for the share lock of an entry that becomes final, and then sees it.

create trigger accounts_update before update on accounts for each row
begin
    if not (cast(new.uuid as binary) <=> cast(old.uuid as binary) and cast(new.code as binary) <=> cast(old.code as binary)
        and cast(new.type as binary) <=> cast(old.type as binary)) and exists (
        select 1 from journal_lines l join journal_entries e on e.id = l.journal_entry_id
        where l.account_id = old.id and e.status = 'final' lock in share mode
    ) then
        signal sqlstate '45000' set message_text = 'LED-2: an account with final entries keeps its code, type and uuid';
    end if;
end;
-- next
create trigger account_rgs_mappings_update before update on account_rgs_mappings for each row
begin
    if (not (new.account_id <=> old.account_id and cast(new.rgs_version as binary) <=> cast(old.rgs_version as binary))
        or new.rgs_code is null or new.rgs_code = '') and exists (
        select 1 from journal_lines l join journal_entries e on e.id = l.journal_entry_id
        where l.account_id = old.account_id and e.status = 'final' lock in share mode
    ) then
        signal sqlstate '45000' set message_text = 'LED-2: an account with final entries keeps an RGS code, which can only be replaced';
    end if;
end;
-- next
create trigger account_rgs_mappings_delete before delete on account_rgs_mappings for each row
begin
    if exists (
        select 1 from journal_lines l join journal_entries e on e.id = l.journal_entry_id
        where l.account_id = old.account_id and e.status = 'final' lock in share mode
    ) then
        signal sqlstate '45000' set message_text = 'LED-2: an account with final entries keeps an RGS code, which can only be replaced';
    end if;
end;
-- next
create trigger journals_update before update on journals for each row
begin
    if not (cast(new.uuid as binary) <=> cast(old.uuid as binary) and cast(new.code as binary) <=> cast(old.code as binary)
        and cast(new.type as binary) <=> cast(old.type as binary) and new.offset_account_id <=> old.offset_account_id
        and cast(new.fixed_currency as binary) <=> cast(old.fixed_currency as binary))
        and exists (select 1 from journal_entries where journal_id = old.id and status = 'final' lock in share mode) then
        signal sqlstate '45000' set message_text = 'LED-2: a journal with final entries keeps its code, type, uuid, account and currency';
    end if;
end;
-- next
create trigger fiscal_years_update before update on fiscal_years for each row
begin
    if not (cast(new.uuid as binary) <=> cast(old.uuid as binary) and new.starts_on <=> old.starts_on and new.ends_on <=> old.ends_on
        and cast(new.number_prefix as binary) <=> cast(old.number_prefix as binary))
        and exists (select 1 from journal_entries e join periods p on p.id = e.period_id where p.fiscal_year_id = old.id lock in share mode) then
        signal sqlstate '45000' set message_text = 'LED-2: a fiscal year with entries keeps its dates, number prefix and uuid';
    end if;
end;
