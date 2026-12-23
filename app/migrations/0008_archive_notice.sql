-- Notice before the automatic archiving (CAHIER_DES_CHARGES §5.13, 3.3.1):
-- the administrator is told 7 days before; « Conserver » restarts the delay.
-- A notice counts only if it is newer than the video's last activity.

ALTER TABLE videos ADD COLUMN archive_notice_at TEXT;
ALTER TABLE videos ADD COLUMN archive_kept_at TEXT;
