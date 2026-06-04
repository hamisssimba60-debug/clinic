<?php
$c = new mysqli('localhost', 'root', '', 'clinic_hamis');
if ($c->connect_error) die("Connection failed: " . $c->connect_error);
$sql = "ALTER TABLE clinic_settings ADD COLUMN logo_url VARCHAR(255) AFTER footer_text";
if ($c->query($sql)) {
    echo "Column logo_url added successfully.";
} else {
    echo "Error or Column exists: " . $c->error;
}
$c->close();
?>
