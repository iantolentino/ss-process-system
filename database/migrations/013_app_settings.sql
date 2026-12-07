-- Settings changed from the app (Settings page), e.g. email (SMTP). A value here wins over .env; empty or missing = use .env.
-- The SMTP password is stored encrypted with APP_KEY from .env (never in plain text). Every change is in audit_log.
CREATE TABLE app_settings (
  name VARCHAR(60) PRIMARY KEY,
  value TEXT NOT NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
