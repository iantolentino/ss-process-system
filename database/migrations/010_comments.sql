-- Comments on published documents and processes, with @mentions (Sir Bones, 19 + 23 Nov 2026).
-- A reply points at the first comment of its thread. Nothing is deleted: an admin "removes" a comment (deleted_at), the text stays for the audit.
CREATE TABLE comments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entity ENUM('document','process') NOT NULL,
  entity_id INT UNSIGNED NOT NULL,
  parent_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  edited_at DATETIME NULL,
  deleted_at DATETIME NULL,
  deleted_by INT UNSIGNED NULL,
  INDEX idx_comment_item (entity, entity_id, id),
  FOREIGN KEY (parent_id) REFERENCES comments(id),
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (deleted_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Who was @mentioned in which comment (shown on their Home page; an email comes later).
CREATE TABLE comment_mentions (
  comment_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (comment_id, user_id),
  INDEX idx_mention_user (user_id),
  FOREIGN KEY (comment_id) REFERENCES comments(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
