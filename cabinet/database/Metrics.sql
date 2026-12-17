CREATE TABLE measurements (
 id INTEGER PRIMARY KEY, goal INTEGER NOT NULL REFERENCES goals(id), week TEXT NOT NULL, revision INTEGER NOT NULL,
 value REAL, complete INTEGER NOT NULL, source TEXT NOT NULL, method TEXT NOT NULL, filters TEXT NOT NULL,
 received INTEGER NOT NULL, author INTEGER NOT NULL, note TEXT NOT NULL, zone TEXT NOT NULL, unit TEXT NOT NULL,
 UNIQUE(goal,week,revision)
);
