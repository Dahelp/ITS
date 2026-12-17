CREATE TABLE catalog_pages (
 sku TEXT PRIMARY KEY, team INTEGER NOT NULL, price INTEGER NOT NULL, stock INTEGER NOT NULL,
 source TEXT NOT NULL, captured INTEGER NOT NULL, version INTEGER NOT NULL DEFAULT 1,
 state TEXT NOT NULL DEFAULT 'published', current_rev INTEGER NOT NULL DEFAULT 1,
 live INTEGER NOT NULL DEFAULT 1, previous INTEGER, due INTEGER
);
CREATE TABLE catalog_revisions (
 sku TEXT REFERENCES catalog_pages(sku), revision INTEGER NOT NULL, content TEXT NOT NULL,
 PRIMARY KEY(sku,revision)
);
CREATE TABLE catalog_log (
 sku TEXT REFERENCES catalog_pages(sku), version INTEGER, revision INTEGER NOT NULL,
 actor INTEGER NOT NULL, action TEXT NOT NULL, happened INTEGER NOT NULL, PRIMARY KEY(sku,version)
);
INSERT INTO permissions VALUES
 (1,11,'catalog.read'),(1,11,'catalog.team'),(1,11,'catalog.write'),(1,11,'catalog.publish'),
 (1,12,'catalog.read'),(1,12,'catalog.team'),(1,12,'catalog.write');
INSERT INTO catalog_pages(sku,team,price,stock,source,captured) VALUES
 ('ITS-01',1,240000,8,'Учебный снимок 1С',unixepoch()),
 ('ITS-02',1,560000,3,'Учебный снимок 1С',unixepoch());
INSERT INTO catalog_revisions VALUES
 ('ITS-01',1,'{"title":"Фильтр масляный","body":"Сменный фильтр для планового обслуживания.","image":"filter","seo":"Масляный фильтр ITS-01","description":"Характеристики и наличие фильтра ITS-01."}'),
 ('ITS-02',1,'{"title":"Ремень приводной","body":"Ремень для привода вспомогательных агрегатов.","image":"belt","seo":"Приводной ремень ITS-02","description":"Цена и наличие ремня ITS-02."}');
