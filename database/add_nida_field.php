<?php
require_once __DIR__ . '/../backend/db.php';

$conn = db();

echo "Adding nida_no column to patients table...\n";

$sql = "ALTER TABLE patients 
        ADD COLUMN IF NOT EXISTS nida_no VARCHAR(20) NULL UNIQUE AFTER patient_no";

if ($conn->query($sql)) {
    echo "Schema updated successfully.\n";
} else {
    echo "Error updating schema: " . $conn->error . "\n";
}
?>
