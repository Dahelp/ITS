CREATE TABLE quotes (
 id INTEGER PRIMARY KEY, deal INTEGER NOT NULL REFERENCES deals(id), revision INTEGER NOT NULL,
 customer TEXT NOT NULL, lines TEXT NOT NULL, total INTEGER NOT NULL CHECK(total>0),
 expires TEXT NOT NULL, author INTEGER NOT NULL, created INTEGER NOT NULL,
 approver INTEGER, approved INTEGER, UNIQUE(deal,revision), UNIQUE(id,deal)
);
CREATE TABLE quote_delivery (
 quote INTEGER PRIMARY KEY REFERENCES quotes(id), actor INTEGER NOT NULL, happened INTEGER NOT NULL
);
CREATE TABLE sales_orders (
 id INTEGER PRIMARY KEY, deal INTEGER NOT NULL UNIQUE, quote INTEGER NOT NULL UNIQUE,
 lines TEXT NOT NULL, total INTEGER NOT NULL CHECK(total>0), delivery TEXT NOT NULL DEFAULT 'new',
 version INTEGER NOT NULL DEFAULT 1, author INTEGER NOT NULL, created INTEGER NOT NULL,
 FOREIGN KEY(quote,deal) REFERENCES quotes(id,deal)
);
CREATE TABLE order_events (
 order_id INTEGER REFERENCES sales_orders(id), token TEXT NOT NULL, kind TEXT NOT NULL,
 amount INTEGER NOT NULL, actor INTEGER NOT NULL, happened INTEGER NOT NULL, version INTEGER NOT NULL,
 PRIMARY KEY(order_id,token), UNIQUE(order_id,version)
);
CREATE TRIGGER protect_order BEFORE UPDATE OF status ON leads
 WHEN NEW.status='closed' AND EXISTS(SELECT 1 FROM sales_orders o JOIN deals d ON d.id=o.deal
 WHERE d.lead=OLD.number AND o.delivery NOT IN ('delivered','returned'))
 BEGIN SELECT RAISE(ABORT,'open order'); END;
CREATE TRIGGER protect_order_stage BEFORE UPDATE OF stage ON deals
 WHEN NEW.stage='lost' AND EXISTS(SELECT 1 FROM sales_orders WHERE deal=OLD.id)
 BEGIN SELECT RAISE(ABORT,'existing order'); END;
INSERT INTO permissions VALUES (1,11,'lead.approve'),(1,11,'lead.payment');
