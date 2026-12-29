-- Manual install (alternative to scripts/install.php).
-- Run from the project folder, in the mysql command-line client:
--
--   mysql -uroot -p < database/schema.sql
--
-- Preferred: php scripts/install.php --seed   (applies every file in database/migrations/ once and tracks them)

CREATE DATABASE IF NOT EXISTS tenant_rental_management CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE tenant_rental_management;
SOURCE database/migrations/0001_foundation.sql
