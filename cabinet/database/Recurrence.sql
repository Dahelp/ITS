CREATE TABLE occurrences (
 template TEXT REFERENCES work(task), period TEXT NOT NULL, version INTEGER NOT NULL, task TEXT UNIQUE REFERENCES work(task),
 PRIMARY KEY(template,period)
);
CREATE TABLE issues (
 fingerprint TEXT PRIMARY KEY, team INTEGER NOT NULL, resource TEXT NOT NULL, check_name TEXT NOT NULL, code TEXT NOT NULL,
 status TEXT NOT NULL, version INTEGER NOT NULL
);
CREATE TABLE observations (
 team INTEGER, event TEXT, fingerprint TEXT REFERENCES issues(fingerprint), status TEXT, happened INTEGER, actor INTEGER,
 PRIMARY KEY(team,event)
);
