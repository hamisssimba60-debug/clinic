-- Seed data for initial access.
-- Default credentials (change after first login):
--   Admin: admin@clinic.local / Admin123!
--   Staff: staff@clinic.local / Staff123!

-- IMPORTANT:
-- Run this after applying `schema.sql`.

USE clinic_hamis;

INSERT INTO users (full_name, email, password_hash, role, status)
VALUES
  ('System Admin', 'admin@clinic.local', '$2y$10$xORLjfqLEC1oNHeu0pJjxuBPEZ44c5S4DJZ4laQTAJPKYv3mUG91.', 'admin', 'active')
ON DUPLICATE KEY UPDATE
  full_name = VALUES(full_name),
  password_hash = VALUES(password_hash),
  role = VALUES(role),
  status = VALUES(status);

INSERT INTO users (full_name, email, password_hash, role, status)
VALUES
  ('Sample Staff', 'staff@clinic.local', '$2y$10$Ick9AkIf7BF50a.XmoyB7.yKx72u2yFFSt6JeJbydtG3Shz0TFNFG', 'staff', 'active')
ON DUPLICATE KEY UPDATE
  full_name = VALUES(full_name),
  password_hash = VALUES(password_hash),
  role = VALUES(role),
  status = VALUES(status);

