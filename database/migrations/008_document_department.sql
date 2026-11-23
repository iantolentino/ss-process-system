-- A document can belong to one department (NULL = company-wide), so the department page can list its policies and forms.
ALTER TABLE documents ADD COLUMN department_id INT UNSIGNED NULL AFTER category, ADD INDEX idx_doc_dept (department_id, status),
  ADD FOREIGN KEY (department_id) REFERENCES departments(id);
