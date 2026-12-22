-- E-mail notices of the clients' revisions (CAHIER_DES_CHARGES §5.14, 3.2):
-- for administrators and editors, grouped one hour after the first activity
-- not yet told, or once a day. The table activity is the source: each user
-- keeps the last activity told.

CREATE TABLE revision_notices (
    user_id           INTEGER PRIMARY KEY REFERENCES users (id) ON DELETE CASCADE,
    rhythm            TEXT    NOT NULL DEFAULT 'grouped' CHECK (rhythm IN ('grouped', 'daily', 'off')),
    last_activity_id  INTEGER NOT NULL DEFAULT 0,
    last_sent_at      TEXT    NULL
);

-- Existing administrators and editors start now: no notice of the past.
INSERT INTO revision_notices (user_id, last_activity_id)
    SELECT id, (SELECT COALESCE(MAX(id), 0) FROM activity) FROM users WHERE role IN ('admin', 'editor');
