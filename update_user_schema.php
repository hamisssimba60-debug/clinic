<?php
$c = new mysqli('localhost', 'root', '', 'clinic_hamis');
if ($c->connect_error) die("Connection failed: " . $c->connect_error);
$sql = "ALTER TABLE users ADD COLUMN avatar_url VARCHAR(255) AFTER status";
if ($c->query($sql)) {
    echo "Column avatar_url added successfully.";
} else {
    echo "Error or Column exists: " . $c->error;
}
$c->close();
?>
