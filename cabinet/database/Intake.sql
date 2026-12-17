CREATE TABLE leads (
 number VARCHAR(64) PRIMARY KEY,
 team INTEGER NOT NULL,
 form VARCHAR(16) NOT NULL CHECK(form IN ('callback','oneclick')),
 intent VARCHAR(64) NOT NULL,
 digest VARCHAR(64) NOT NULL,
 created BIGINT NOT NULL,
 source VARCHAR(64) NOT NULL,
 snapshot TEXT NOT NULL,
 status VARCHAR(16) NOT NULL DEFAULT 'new',
 UNIQUE(form,intent),
 FOREIGN KEY(number,team) REFERENCES contexts(id,team)
);
CREATE INDEX leads_queue ON leads(team,status,created);
