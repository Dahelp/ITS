CREATE TABLE origins (
 team INTEGER, code TEXT, object_id TEXT NOT NULL, base TEXT NOT NULL, revision TEXT NOT NULL,
 source TEXT NOT NULL, PRIMARY KEY(team,code)
);
CREATE TABLE batches (id TEXT PRIMARY KEY, team INTEGER, actor INTEGER, happened INTEGER, changes TEXT);
