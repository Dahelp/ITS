CREATE TABLE goals (
 id INTEGER PRIMARY KEY, team INTEGER NOT NULL, owner INTEGER NOT NULL, title TEXT NOT NULL,
 starts INTEGER NOT NULL, ends INTEGER NOT NULL CHECK(ends>starts), baseline REAL, target REAL NOT NULL,
 unit TEXT NOT NULL, method TEXT NOT NULL, source TEXT NOT NULL, refreshed INTEGER NOT NULL,
 FOREIGN KEY(team,owner) REFERENCES members(team,actor)
);
CREATE TABLE initiatives (
 id TEXT PRIMARY KEY REFERENCES contexts(id), title TEXT NOT NULL, hypothesis TEXT NOT NULL,
 effect TEXT NOT NULL, effort TEXT, risk TEXT, conclusion TEXT
);
CREATE TABLE objectives (
 initiative TEXT REFERENCES initiatives(id), goal INTEGER REFERENCES goals(id), PRIMARY KEY(initiative,goal)
);
CREATE TABLE work (
 task TEXT PRIMARY KEY REFERENCES tasks(id), reviewer INTEGER, criteria TEXT NOT NULL,
 direction TEXT NOT NULL, priority TEXT CHECK(priority IN ('P1','P2','P3')), description TEXT,
 opens INTEGER, closes INTEGER, personal INTEGER NOT NULL DEFAULT 0,
 estimate REAL CHECK(estimate>=0), actual REAL CHECK(actual>=0),
 CHECK(opens IS NULL OR closes IS NULL OR closes>opens)
);
CREATE TABLE edges (
 predecessor TEXT REFERENCES work(task), dependent TEXT REFERENCES work(task),
 PRIMARY KEY(predecessor,dependent), CHECK(predecessor<>dependent)
);
CREATE INDEX dependencies ON edges(dependent,predecessor);
