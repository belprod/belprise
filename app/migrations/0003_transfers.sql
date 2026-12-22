-- Transfers of files (CAHIER_DES_CHARGES §5.18, 3.1): files sent by a link
-- that expires after 30 days, a download page per organization, and the
-- e-mails each user chooses.

-- Links: a new type, "transfer" (SQLite cannot change a CHECK: the table is rebuilt).
CREATE TABLE links_new (
    id             INTEGER PRIMARY KEY,
    type           TEXT    NOT NULL CHECK (type IN ('space', 'client', 'view', 'collection', 'transfer')),
    target_id      INTEGER NOT NULL,
    key            TEXT    NOT NULL UNIQUE CHECK (length(key) = 10),
    password_hash  TEXT    NULL,
    expires_at     TEXT    NULL,
    is_active      INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    created_at     TEXT    NOT NULL DEFAULT (datetime('now')),
    updated_at     TEXT    NOT NULL DEFAULT (datetime('now')),
    UNIQUE (type, target_id)
);
INSERT INTO links_new (id, type, target_id, key, password_hash, expires_at, is_active, created_at, updated_at)
    SELECT id, type, target_id, key, password_hash, expires_at, is_active, created_at, updated_at FROM links;
DROP TABLE links;
ALTER TABLE links_new RENAME TO links;

CREATE TABLE transfers (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    organization_id     INTEGER NOT NULL REFERENCES organizations (id) ON DELETE CASCADE,
    author_id           INTEGER NULL REFERENCES users (id) ON DELETE SET NULL,
    author_name         TEXT    NOT NULL,
    title               TEXT    NOT NULL,
    message             TEXT    NOT NULL DEFAULT '',
    -- uploading: files arriving, no link yet; active: online (the link may be disabled);
    -- expired / deleted: files erased, a trace kept for 90 days
    state               TEXT    NOT NULL DEFAULT 'uploading' CHECK (state IN ('uploading', 'active', 'expired', 'deleted')),
    total_bytes         INTEGER NOT NULL DEFAULT 0,
    file_count          INTEGER NOT NULL DEFAULT 0,
    downloads           INTEGER NOT NULL DEFAULT 0,
    first_download_at   TEXT    NULL,
    last_download_at    TEXT    NULL,
    reported_downloads  INTEGER NOT NULL DEFAULT 0,     -- downloads already told by e-mail ("each download")
    reported_at         TEXT    NULL,
    first_reported      INTEGER NOT NULL DEFAULT 0 CHECK (first_reported IN (0, 1)),
    reminded_for        TEXT    NULL,                   -- expiry date the J-3 reminder was sent for
    expiry_reported     INTEGER NOT NULL DEFAULT 0 CHECK (expiry_reported IN (0, 1)),
    sent_at             TEXT    NULL,
    expires_at          TEXT    NULL,
    extended_at         TEXT    NULL,
    erased_at           TEXT    NULL,
    created_at          TEXT    NOT NULL DEFAULT (datetime('now')),
    updated_at          TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE INDEX transfers_organization ON transfers (organization_id, created_at);
CREATE INDEX transfers_state ON transfers (state, expires_at);

CREATE TABLE transfer_files (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    transfer_id       INTEGER NOT NULL REFERENCES transfers (id) ON DELETE CASCADE,
    position          INTEGER NOT NULL,
    path              TEXT    NOT NULL,                 -- as shown: "Rushes/A001.mov"
    size_bytes        INTEGER NOT NULL CHECK (size_bytes >= 0),
    fingerprint       TEXT    NOT NULL,                 -- same formula as the masters
    bytes_received    INTEGER NOT NULL DEFAULT 0,
    crc_state         TEXT    NULL,                     -- running CRC-32 while the file arrives
    crc32             INTEGER NULL,                     -- known once complete (ZIP built on the fly)
    downloads         INTEGER NOT NULL DEFAULT 0,
    last_download_at  TEXT    NULL,
    UNIQUE (transfer_id, path)
);

CREATE INDEX transfer_files_transfer ON transfer_files (transfer_id, position);

-- One download page per organization, for all its transfers.
CREATE TABLE transfer_pages (
    organization_id   INTEGER PRIMARY KEY REFERENCES organizations (id) ON DELETE CASCADE,
    logo              TEXT    NULL,                     -- NULL: the organization's
    bg_color          TEXT    NOT NULL DEFAULT '#0a0a0b',
    text_color        TEXT    NOT NULL DEFAULT '#fafafa',
    accent_color      TEXT    NOT NULL DEFAULT '#e8515f',
    background        TEXT    NOT NULL DEFAULT 'color' CHECK (background IN ('color', 'image', 'video')),
    background_image  TEXT    NULL,
    background_video  TEXT    NULL,                     -- version shown (H.264, no sound)
    background_still  TEXT    NULL,                     -- still image of the video (telephones, reduced motion)
    video_state       TEXT    NULL CHECK (video_state IS NULL OR video_state IN ('uploading', 'queued', 'running', 'failed')),
    video_size        INTEGER NULL,                     -- file being sent
    video_received    INTEGER NOT NULL DEFAULT 0,
    video_fingerprint TEXT    NULL,
    video_encoded     INTEGER NOT NULL DEFAULT 0 CHECK (video_encoded IN (0, 1)),  -- 1: already prepared by the browser
    video_attempts    INTEGER NOT NULL DEFAULT 0,
    video_error       TEXT    NULL,
    video_heartbeat   TEXT    NULL,
    welcome_text      TEXT    NOT NULL DEFAULT '',
    updated_at        TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE transfer_page_links (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    organization_id  INTEGER NOT NULL REFERENCES organizations (id) ON DELETE CASCADE,
    position         INTEGER NOT NULL,
    type             TEXT    NOT NULL CHECK (type IN ('website', 'instagram', 'linkedin', 'facebook', 'youtube', 'vimeo', 'tiktok', 'x', 'behance', 'other')),
    url              TEXT    NOT NULL,
    label            TEXT    NOT NULL DEFAULT ''
);

CREATE INDEX transfer_page_links_organization ON transfer_page_links (organization_id, position);

-- E-mails each user chooses to receive about their own transfers (§5.14).
CREATE TABLE notification_settings (
    user_id  INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    type     TEXT    NOT NULL,
    enabled  INTEGER NOT NULL CHECK (enabled IN (0, 1)),
    PRIMARY KEY (user_id, type)
);
