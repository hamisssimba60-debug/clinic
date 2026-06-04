<?php
require_once __DIR__ . '/../backend/db.php';

$conn = db();

echo "Removing nida_no column from patients table...\n";

$sql = "ALTER TABLE patients DROP COLUMN IF EXISTS nida_no";

if ($conn->query($sql)) {
    echo "Schema updated successfully. NIDA column removed.\n";
} else {
    echo "Error updating schema: " . $conn->error . "\n";
}
?>
