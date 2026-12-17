CREATE TABLE reviews (
 id INTEGER PRIMARY KEY, task TEXT REFERENCES work(task), author INTEGER NOT NULL, submitted INTEGER NOT NULL,
 evidence TEXT NOT NULL, decision TEXT NOT NULL DEFAULT 'pending', reviewer INTEGER, decided INTEGER,
 conclusion TEXT, self_check INTEGER DEFAULT 0
);
CREATE UNIQUE INDEX one_pending ON reviews(task) WHERE decision='pending';
CREATE TABLE work_log (
 id INTEGER PRIMARY KEY, task TEXT REFERENCES work(task), actor INTEGER, happened INTEGER, change TEXT
);
