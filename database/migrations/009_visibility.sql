-- Private and confidential items (Sir Bones, 19 Nov 2026):
-- everyone = all signed-in staff; private = the item's department + Admins + Superadmin; confidential = the creator + Superadmin only.
ALTER TABLE documents ADD COLUMN visibility ENUM('everyone','private','confidential') NOT NULL DEFAULT 'everyone' AFTER status;
ALTER TABLE processes ADD COLUMN visibility ENUM('everyone','private','confidential') NOT NULL DEFAULT 'everyone' AFTER status,
                      ADD COLUMN created_by INT UNSIGNED NULL AFTER visibility,
                      ADD FOREIGN KEY (created_by) REFERENCES users(id);
-- The creator of an existing process is whoever saved its first version.
UPDATE processes p SET created_by = (SELECT v.created_by FROM process_versions v WHERE v.process_id = p.id ORDER BY v.version_no LIMIT 1);
