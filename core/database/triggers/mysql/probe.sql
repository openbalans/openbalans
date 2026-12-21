drop trigger if exists ledger_probe;
-- next
create trigger ledger_probe before insert on periods for each row set new.id = new.id;
-- next
drop trigger ledger_probe;
