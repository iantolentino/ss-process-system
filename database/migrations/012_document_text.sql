-- Text found inside each uploaded file, so search can match words in the document (not only the title).
-- Filled on upload (backend/services/doctext.php); for files uploaded earlier run: php database/backfill_text.php
ALTER TABLE document_versions ADD COLUMN content_text MEDIUMTEXT NULL;
