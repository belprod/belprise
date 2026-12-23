-- Encoding chosen by each user (CAHIER_DES_CHARGES §5.7 bis, 3.3): "browser"
-- by default; "server" only counts while the operator allows it.

ALTER TABLE users ADD COLUMN encoding TEXT NOT NULL DEFAULT 'browser';
