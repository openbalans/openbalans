drop trigger if exists ledger_probe;
-- next
create trigger ledger_probe on periods after insert as return;
-- next
drop trigger ledger_probe;
