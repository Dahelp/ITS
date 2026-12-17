CREATE TABLE automation_control (
 team INTEGER PRIMARY KEY, paused INTEGER NOT NULL DEFAULT 0
);
INSERT INTO automation_control(team) VALUES (1);
INSERT INTO permissions VALUES (1,11,'lead.automate');
CREATE TABLE automation_jobs (
 event_id TEXT PRIMARY KEY REFERENCES activity(event_id), team INTEGER NOT NULL REFERENCES automation_control(team),
 rule TEXT NOT NULL CHECK(rule IN ('assign','sla')), revision INTEGER NOT NULL,
 lead TEXT NOT NULL REFERENCES leads(number), target TEXT NOT NULL, version INTEGER NOT NULL,
 manager INTEGER NOT NULL, due INTEGER NOT NULL, fingerprint TEXT NOT NULL,
 result TEXT CHECK(result IN ('done','skipped')), FOREIGN KEY(team,manager) REFERENCES members(team,actor)
);
CREATE UNIQUE INDEX automation_once ON automation_jobs(team,fingerprint) WHERE result IS NULL OR result='done';
CREATE TABLE automation_log (
 id INTEGER PRIMARY KEY, event_id TEXT REFERENCES automation_jobs(event_id), actor INTEGER NOT NULL,
 happened INTEGER NOT NULL, outcome TEXT NOT NULL
);
CREATE INDEX automation_hour ON automation_log(outcome,happened);
