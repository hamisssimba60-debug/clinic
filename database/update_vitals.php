<?php
require_once __DIR__ . '/../backend/db.php';

$conn = db();

echo "Updating visits table with vitals columns...\n";

$sql = "ALTER TABLE visits 
        ADD COLUMN IF NOT EXISTS weight_kg DECIMAL(5,2) NULL,
        ADD COLUMN IF NOT EXISTS height_cm DECIMAL(5,2) NULL,
        ADD COLUMN IF NOT EXISTS temperature_c DECIMAL(4,1) NULL,
        ADD COLUMN IF NOT EXISTS bp_systolic INT NULL,
        ADD COLUMN IF NOT EXISTS bp_diastolic INT NULL,
        ADD COLUMN IF NOT EXISTS pulse_rate INT NULL,
        ADD COLUMN IF NOT EXISTS respiratory_rate INT NULL,
        ADD COLUMN IF NOT EXISTS spo2 INT NULL,
        ADD COLUMN IF NOT EXISTS triage_notes TEXT NULL";

if ($conn->query($sql)) {
    echo "Schema updated successfully.\n";
} else {
    echo "Error updating schema: " . $conn->error . "\n";
}
?>
