CREATE TABLE client_profiles (
 client_id TEXT PRIMARY KEY REFERENCES clients(id),
 kind TEXT CHECK(kind IN ('person','company')), details TEXT, consent TEXT
);
CREATE TABLE deals (
 id INTEGER PRIMARY KEY, lead TEXT NOT NULL UNIQUE REFERENCES leads(number),
 amount INTEGER CHECK(amount>=0), probability INTEGER CHECK(probability BETWEEN 0 AND 100),
 basis TEXT, subject TEXT NOT NULL, competitors TEXT, expected TEXT NOT NULL,
 stage TEXT NOT NULL CHECK(stage IN ('need','selection','offer','approval','won','lost')),
 version INTEGER NOT NULL DEFAULT 1, reason TEXT,
 CHECK(probability IS NULL OR length(trim(coalesce(basis,'')))>0),
 CHECK(stage!='lost' OR length(trim(coalesce(reason,'')))>0)
);
CREATE TABLE deal_events (
 deal INTEGER NOT NULL REFERENCES deals(id), sequence INTEGER NOT NULL,
 actor INTEGER NOT NULL, happened INTEGER NOT NULL, stage TEXT NOT NULL, reason TEXT,
 PRIMARY KEY(deal,sequence)
);
CREATE TRIGGER protect_client BEFORE UPDATE OF client_id ON leads
 WHEN NEW.client_id IS NOT OLD.client_id AND EXISTS(SELECT 1 FROM deals WHERE lead=OLD.number)
 BEGIN SELECT RAISE(ABORT,'linked deal'); END;
CREATE TRIGGER protect_active BEFORE UPDATE OF status ON leads
 WHEN NEW.status='closed' AND EXISTS(SELECT 1 FROM deals WHERE lead=OLD.number AND stage NOT IN ('won','lost'))
 BEGIN SELECT RAISE(ABORT,'open deal'); END;
