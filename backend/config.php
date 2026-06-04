<?php
declare(strict_types=1);

// Database credentials for local XAMPP usage.
// If your MySQL root password is not empty, update DB_PASS.
return [
  'db_host' => 'localhost',
  'db_port' => 3306,
  'db_name' => 'clinic_hamis',
  'db_user' => 'root',
  'db_pass' => '',

  // Session/cookie settings
  'session_name' => 'clinic_hamis_session',
  'session_lifetime_seconds' => 3600,
];

