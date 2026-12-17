CREATE TABLE archived_imports (object_id TEXT PRIMARY KEY, batch TEXT);
CREATE TABLE import_undo (batch TEXT PRIMARY KEY, actor INTEGER, happened INTEGER, kept TEXT);
