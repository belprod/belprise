-- Brake on wrong link keys (CAHIER_DES_CHARGES §6, 3.3): beyond 20 unknown
-- link addresses in 10 minutes, the same network (kept as a salted
-- fingerprint, never in clear) gets the neutral 404 on every link address
-- for 15 minutes, valid ones included.

CREATE TABLE key_brake (
    ip_hash TEXT PRIMARY KEY,
    window_start INTEGER NOT NULL,
    misses INTEGER NOT NULL,
    blocked_until INTEGER NOT NULL DEFAULT 0
);
