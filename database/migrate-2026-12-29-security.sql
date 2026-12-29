-- Run once on an existing database (MariaDB).
-- Lets a password change log out other devices, and makes the login limit per account fast.
ALTER TABLE users ADD COLUMN IF NOT EXISTS session_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER birth_date;
ALTER TABLE login_attempts ADD INDEX IF NOT EXISTS idx_email (email, created_at);
