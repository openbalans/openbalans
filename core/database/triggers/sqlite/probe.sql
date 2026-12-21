drop trigger if exists ledger_probe;
-- next
create trigger ledger_probe before insert on periods begin select 1; end;
-- next
drop trigger ledger_probe;
