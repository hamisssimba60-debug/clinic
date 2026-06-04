<?php
require_once __DIR__ . '/db.php';
$conn = db();

$sql = "CREATE TABLE IF NOT EXISTS audit_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    action VARCHAR(255) NOT NULL,
    entity_type VARCHAR(50) NULL,
    entity_id VARCHAR(50) NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)";

if ($conn->query($sql)) {
    echo "Table audit_log created or already exists.\n";
} else {
    echo "Error creating table: " . $conn->error . "\n";
}

// Also ensure phone column exists in users
$res = $conn->query("SHOW COLUMNS FROM users LIKE 'phone'");
if ($res->num_rows === 0) {
    if ($conn->query("ALTER TABLE users ADD COLUMN phone VARCHAR(20) AFTER email")) {
        echo "Column 'phone' added to 'users' table.\n";
    } else {
        echo "Error adding column: " . $conn->error . "\n";
    }
} else {
    echo "Column 'phone' already exists in 'users' table.\n";
}
