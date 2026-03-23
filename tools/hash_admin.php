<?php
// Generates a bcrypt hash for the initial admin password.
// Run from the XAMPP CLI: php tools/hash_admin.php

$password = 'Admin123!';
echo password_hash($password, PASSWORD_BCRYPT);

