CREATE INDEX leads_filter ON leads(team,source,created);
CREATE INDEX context_owner ON contexts(team,owner,id);
CREATE INDEX tasks_overdue ON tasks(context_id,state,due);
