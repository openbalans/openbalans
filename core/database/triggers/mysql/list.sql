select trigger_name as name from information_schema.triggers where trigger_schema = database();
