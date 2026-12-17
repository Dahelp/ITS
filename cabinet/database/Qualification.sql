CREATE TABLE clients (
 id VARCHAR(64) PRIMARY KEY, team INTEGER NOT NULL, name VARCHAR(160) NOT NULL,
 UNIQUE(id,team)
);
CREATE TABLE contacts (
 client_id VARCHAR(64) NOT NULL, team INTEGER NOT NULL,
 kind VARCHAR(8) NOT NULL CHECK(kind IN ('phone','email')),
 original VARCHAR(254) NOT NULL, normalized VARCHAR(254) NOT NULL,
 PRIMARY KEY(client_id,kind,normalized),
 FOREIGN KEY(client_id,team) REFERENCES clients(id,team)
);
CREATE INDEX contact_match ON contacts(team,kind,normalized);
ALTER TABLE leads ADD COLUMN version INTEGER NOT NULL DEFAULT 1 CHECK(version>=1);
ALTER TABLE leads ADD COLUMN need TEXT;
ALTER TABLE leads ADD COLUMN reason TEXT;
ALTER TABLE leads ADD COLUMN client_id VARCHAR(64) REFERENCES clients(id);
CREATE INDEX lead_history ON activity(lead_id,happened);
CREATE INDEX task_history ON activity(task_id,happened);
