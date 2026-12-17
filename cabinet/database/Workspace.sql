CREATE TABLE saved_views (actor INTEGER, team INTEGER, filters TEXT, PRIMARY KEY(actor,team));
CREATE TABLE resources (id TEXT PRIMARY KEY, team INTEGER, kind TEXT, title TEXT, body TEXT, restricted INTEGER);
CREATE TABLE links (task TEXT REFERENCES work(task), resource TEXT REFERENCES resources(id), PRIMARY KEY(task,resource));
