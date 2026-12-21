create or replace function public.ledger_probe() returns trigger language plpgsql as $$ begin return new; end; $$;
-- next
drop trigger if exists ledger_probe on public.periods;
-- next
create trigger ledger_probe before insert on public.periods for each row execute function public.ledger_probe();
-- next
drop function public.ledger_probe() cascade;
