CREATE TABLE members (
 team INTEGER NOT NULL, actor INTEGER NOT NULL, active INTEGER NOT NULL DEFAULT 1,
 PRIMARY KEY(team,actor)
);
CREATE TABLE permissions (
 team INTEGER NOT NULL, actor INTEGER NOT NULL, capability VARCHAR(80) NOT NULL,
 PRIMARY KEY(team,actor,capability), FOREIGN KEY(team,actor) REFERENCES members(team,actor)
);
CREATE TABLE contexts (
 id VARCHAR(64) PRIMARY KEY, team INTEGER NOT NULL, kind VARCHAR(16) NOT NULL,
 owner INTEGER, CHECK(kind IN ('lead','initiative')),
 UNIQUE(id,team), FOREIGN KEY(team,owner) REFERENCES members(team,actor)
);
CREATE TABLE tasks (
 id VARCHAR(64) PRIMARY KEY, context_id VARCHAR(64) NOT NULL, team INTEGER NOT NULL,
 parent_id VARCHAR(64), owner INTEGER, due BIGINT, title VARCHAR(240) NOT NULL,
 state VARCHAR(16) NOT NULL, version INTEGER NOT NULL DEFAULT 1,
 CHECK (version >= 1 AND state IN ('backlog','ready','active','review','blocked','done','cancelled')),
 CHECK (owner IS NOT NULL OR state IN ('backlog','cancelled')),
 UNIQUE(id,context_id), FOREIGN KEY(context_id,team) REFERENCES contexts(id,team),
 FOREIGN KEY(parent_id,context_id) REFERENCES tasks(id,context_id),
 FOREIGN KEY(team,owner) REFERENCES members(team,actor)
);
CREATE INDEX tasks_day ON tasks(owner,state,due);
CREATE TABLE activity (
 event_id VARCHAR(64) PRIMARY KEY, task_id VARCHAR(64), lead_id VARCHAR(64),
 actor INTEGER NOT NULL, happened BIGINT NOT NULL, change_code VARCHAR(80) NOT NULL,
 CHECK ((task_id IS NULL) <> (lead_id IS NULL)), FOREIGN KEY(lead_id) REFERENCES contexts(id), FOREIGN KEY(task_id) REFERENCES tasks(id)
);
CREATE TABLE materials (
 id VARCHAR(64) PRIMARY KEY, task_id VARCHAR(64) NOT NULL, actor INTEGER NOT NULL,
 created BIGINT NOT NULL, kind VARCHAR(16) NOT NULL, body MEDIUMBLOB NOT NULL,
 CHECK(kind IN ('comment','check','file','result','reason')),
 FOREIGN KEY(task_id) REFERENCES tasks(id)
);
CREATE TABLE outbox (
 event_id VARCHAR(64) NOT NULL, recipient INTEGER NOT NULL, state VARCHAR(16) NOT NULL,
 attempts INTEGER NOT NULL DEFAULT 0, available BIGINT NOT NULL, lease VARCHAR(64),
 PRIMARY KEY(event_id,recipient), FOREIGN KEY(event_id) REFERENCES activity(event_id),
 CHECK(state IN ('pending','leased','retry','dead','sent'))
);
CREATE INDEX delivery_ready ON outbox(state,available);
