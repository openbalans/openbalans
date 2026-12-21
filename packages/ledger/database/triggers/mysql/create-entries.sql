create trigger journal_entries_insert before insert on journal_entries for each row
begin
    if new.status is null or cast(new.status as binary) <> 'draft' 
        or new.number is not null or new.approved_by is not null or new.posted_at is not null then
        signal sqlstate '45000' set message_text = 'LED-2: a new entry starts as a draft';
    end if;

    if new.administration_id is null then
        signal sqlstate '45000' set message_text = 'DATA-1: an entry has an administration';
    end if;

    if new.uuid is null or new.journal_id is null or new.fiscal_year_id is null or new.description is null or new.source_type is null
        or new.source_id is null or new.source_version is null or new.source_part is null or new.source_hash is null
        or new.created_by is null or new.channel is null or not (cast(new.kind as binary) <=> cast('ordinary' as binary)) then
        signal sqlstate '45000' set message_text = 'LED-2: an entry has a journal, fiscal year, description, source and maker, and its kind is ordinary';
    end if;

    if new.document_date < '1000-01-01' or not (new.document_date <=> new.document_date + interval 0 day) then
        signal sqlstate '45000' set message_text = 'LED-8: the document date exists';
    end if;

    if new.period_id is null or new.entry_date is null or new.entry_date < '1000-01-01'
        or not (new.entry_date <=> new.entry_date + interval 0 day) then
        signal sqlstate '45000' set message_text = 'LED-8: an entry has a period and a date';
    end if;
end;
-- next
create trigger journal_entries_update before update on journal_entries for each row
begin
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
        or (new.status = 'final') <> (new.posted_at is not null) or (new.status = 'final') <> (new.number is not null)
        or (new.status = 'final') <> (new.approved_by is not null) or new.approved_by = '' or new.number < 1
        or new.posted_at < '1000-01-01' or not (new.posted_at <=> new.posted_at + interval 0 day) then
        signal sqlstate '45000' set message_text = 'LED-2: the status is draft, or final with a number, a moment and who approved it';
    end if;

    if new.uuid is null or new.journal_id is null or new.fiscal_year_id is null or new.description is null or new.source_type is null
        or new.source_id is null or new.source_version is null or new.source_part is null or new.source_hash is null
        or new.created_by is null or new.channel is null or not (cast(new.kind as binary) <=> cast('ordinary' as binary)) then
        signal sqlstate '45000' set message_text = 'LED-2: an entry has a journal, fiscal year, description, source and maker, and its kind is ordinary';
    end if;

    if new.document_date < '1000-01-01' or not (new.document_date <=> new.document_date + interval 0 day) then
        signal sqlstate '45000' set message_text = 'LED-8: the document date exists';
    end if;

    if new.period_id is null or new.entry_date is null or new.entry_date < '1000-01-01'
        or not (new.entry_date <=> new.entry_date + interval 0 day) then
        signal sqlstate '45000' set message_text = 'LED-8: an entry has a period and a date';
    end if;
end;
-- next
create trigger journal_entries_finalize before update on journal_entries for each row follows journal_entries_update
begin
    declare is_open, is_inside boolean;
    declare line_count, foreign_lines, unbalanced, blocked int;

    if new.status = 'final' then
        -- The share locks here keep the books as they are until this transaction ends, and let others finalize too.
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

        if not exists (select 1 from journals where id = new.journal_id and blocked_at is null lock in share mode) then
            signal sqlstate '45000' set message_text = 'LED-2: the journal is blocked';
        end if;

        if new.number > 1 and not exists (
            select 1 from journal_entries
            where journal_id = new.journal_id and fiscal_year_id = new.fiscal_year_id and number = new.number - 1 and status = 'final'
            lock in share mode
        ) then
            signal sqlstate '45000' set message_text = 'LED-7: the numbers of a journal and fiscal year have no gap';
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

        -- The test is in the select list: under read committed InnoDB lets go of a row that the where clause leaves out.
        select coalesce(sum(a.blocked_at is not null
            or not exists (select 1 from account_rgs_mappings m where m.account_id = a.id and m.rgs_code <> '' lock in share mode)), 0) into blocked
        from journal_lines l join accounts a on a.id = l.account_id
        where l.journal_entry_id = new.id
        lock in share mode;

        if blocked > 0 then
            signal sqlstate '45000' set message_text = 'LED-2: an account is blocked or has no RGS code';
        end if;

        if (
            select coalesce(sum(l.base_amount), 0) from journal_lines l join accounts a on a.id = l.account_id
            where l.journal_entry_id = new.id and a.code = '1190' lock in share mode
        ) <> 0 then
            signal sqlstate '45000' set message_text = 'LED-1: account 1190, for exchanging currencies, does not end at zero';
        end if;

        if exists (
            select 1 from journal_lines l join journals j on j.offset_account_id = l.account_id
            where l.journal_entry_id = new.id and j.fixed_currency <> l.currency
                and (j.blocked_at is null or exists (select 1 from journal_entries e where e.journal_id = j.id lock in share mode))
            lock in share mode
        ) then
            signal sqlstate '45000' set message_text = 'LED-3: a line on a bank or cash account is in the currency of its journal';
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
