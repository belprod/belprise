-- Closing the revisions of a video (CAHIER_DES_CHARGES §5.5, 3.3): the client
-- link only plays the video; the team keeps every revision. Reversible.

ALTER TABLE videos ADD COLUMN reviews_closed_at TEXT NULL;
