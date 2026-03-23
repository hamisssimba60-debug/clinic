<?php
// Generates a bcrypt hash for the initial staff password.
// Run from the XAMPP CLI: php tools/hash_staff.php

$password = 'Staff123!';
echo password_hash($password, PASSWORD_BCRYPT);

