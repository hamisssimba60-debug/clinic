<?php
/**
 * Database Migration Script
 * Safely upgrades existing clinic_hamis database to support full RBAC.
 * Run via CLI: php database/migrate.php
 */
declare(strict_types=1);

require_once __DIR__ . '/../backend/db.php';

$conn = db();
echo "=== Clinic HMIS Database Migration ===\n\n";

// Helper
function run_sql(mysqli $conn, string $desc, string $sql): void {
    echo "  [$desc] ... ";
    try {
        if ($conn->query($sql)) {
            echo "OK\n";
        } else {
            echo "ERROR: " . $conn->error . "\n";
        }
    } catch (mysqli_sql_exception $e) {
        if (strpos($e->getMessage(), 'Duplicate column name') !== false || 
            strpos($e->getMessage(), 'Duplicate key name') !== false ||
            strpos($e->getMessage(), 'already exists') !== false) {
            echo "ALREADY EXISTS\n";
        } else {
            echo "ERROR: " . $e->getMessage() . "\n";
        }
    }
}

function column_exists(mysqli $conn, string $table, string $column): bool {
    $res = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
    return $res && $res->num_rows > 0;
}

// 1. Alter users table: expand role enum, add phone column
echo "[1] Updating users table...\n";
run_sql($conn, 'Expand role ENUM',
    "ALTER TABLE users MODIFY COLUMN role ENUM('admin','receptionist','clinical','lab','pharmacy','cashier','staff','doctor','nurse','billing') NOT NULL DEFAULT 'receptionist'"
);
run_sql($conn, 'Add phone column',
    "ALTER TABLE users ADD COLUMN phone VARCHAR(20) NULL AFTER email"
);

// 2. Alter patients table: add insurance columns
echo "\n[2] Updating patients table...\n";
run_sql($conn, 'Add insurance_type',
    "ALTER TABLE patients ADD COLUMN insurance_type VARCHAR(50) NOT NULL DEFAULT 'None' AFTER address"
);
run_sql($conn, 'Modify insurance_type to VARCHAR',
    "ALTER TABLE patients MODIFY COLUMN insurance_type VARCHAR(50) NOT NULL DEFAULT 'None'"
);
run_sql($conn, 'Add insurance_no',
    "ALTER TABLE patients ADD COLUMN insurance_no VARCHAR(50) NULL AFTER insurance_type"
);
run_sql($conn, 'Add control_number',
    "ALTER TABLE patients ADD COLUMN control_number VARCHAR(50) NULL AFTER insurance_no"
);

// 3. Alter visits table: add diagnosis column
echo "\n[3] Updating visits table...\n";
run_sql($conn, 'Add diagnosis column',
    "ALTER TABLE visits ADD COLUMN diagnosis TEXT NULL AFTER clinical_notes"
);

// 4. Create queue table
echo "\n[4] Creating queue table...\n";
run_sql($conn, 'Create queue',
    "CREATE TABLE IF NOT EXISTS queue (
        id INT AUTO_INCREMENT PRIMARY KEY,
        patient_id INT NOT NULL,
        visit_id INT NULL,
        department ENUM('reception','clinical','lab','pharmacy','cashier') NOT NULL DEFAULT 'reception',
        status ENUM('waiting','in_progress','completed','cancelled') NOT NULL DEFAULT 'waiting',
        priority ENUM('normal','urgent','emergency') NOT NULL DEFAULT 'normal',
        queue_number INT NOT NULL,
        notes TEXT NULL,
        created_by_user_id INT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_queue_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
        CONSTRAINT fk_queue_visit FOREIGN KEY (visit_id) REFERENCES visits(id) ON DELETE SET NULL,
        CONSTRAINT fk_queue_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// 5. Create prescriptions table
echo "\n[5] Creating prescriptions table...\n";
run_sql($conn, 'Create prescriptions',
    "CREATE TABLE IF NOT EXISTS prescriptions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        visit_id INT NOT NULL,
        patient_id INT NOT NULL,
        drug_name VARCHAR(200) NOT NULL,
        dosage VARCHAR(100) NULL,
        frequency VARCHAR(100) NULL,
        duration VARCHAR(100) NULL,
        quantity INT NULL DEFAULT 1,
        instructions TEXT NULL,
        status ENUM('pending','dispensed','cancelled') NOT NULL DEFAULT 'pending',
        prescribed_by INT NOT NULL,
        dispensed_by INT NULL,
        dispensed_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_presc_visit FOREIGN KEY (visit_id) REFERENCES visits(id) ON DELETE CASCADE,
        CONSTRAINT fk_presc_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
        CONSTRAINT fk_presc_prescribed FOREIGN KEY (prescribed_by) REFERENCES users(id) ON DELETE RESTRICT,
        CONSTRAINT fk_presc_dispensed FOREIGN KEY (dispensed_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
if (!column_exists($conn, 'prescriptions', 'visit_id')) {
    run_sql($conn, 'Add visit_id to prescriptions', "ALTER TABLE prescriptions ADD COLUMN visit_id INT NOT NULL AFTER id");
}

// 6. Create lab_orders table
echo "\n[6] Creating lab_orders table...\n";
run_sql($conn, 'Create lab_orders',
    "CREATE TABLE IF NOT EXISTS lab_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        visit_id INT NOT NULL,
        patient_id INT NOT NULL,
        test_name VARCHAR(200) NOT NULL,
        clinical_info TEXT NULL,
        status ENUM('pending','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending',
        ordered_by INT NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_laborder_visit FOREIGN KEY (visit_id) REFERENCES visits(id) ON DELETE CASCADE,
        CONSTRAINT fk_laborder_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
        CONSTRAINT fk_laborder_user FOREIGN KEY (ordered_by) REFERENCES users(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
if (!column_exists($conn, 'lab_orders', 'visit_id')) {
    run_sql($conn, 'Add visit_id to lab_orders', "ALTER TABLE lab_orders ADD COLUMN visit_id INT NOT NULL AFTER id");
}

// 7. Create lab_results table
echo "\n[7] Creating lab_results table...\n";
run_sql($conn, 'Create lab_results',
    "CREATE TABLE IF NOT EXISTS lab_results (
        id INT AUTO_INCREMENT PRIMARY KEY,
        lab_order_id INT NOT NULL,
        result_text TEXT NULL,
        result_value VARCHAR(200) NULL,
        reference_range VARCHAR(200) NULL,
        is_abnormal TINYINT(1) NOT NULL DEFAULT 0,
        entered_by INT NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_labresult_order FOREIGN KEY (lab_order_id) REFERENCES lab_orders(id) ON DELETE CASCADE,
        CONSTRAINT fk_labresult_user FOREIGN KEY (entered_by) REFERENCES users(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// 8. Create drug_stock table
echo "\n[8] Creating drug_stock table...\n";
run_sql($conn, 'Create drug_stock',
    "CREATE TABLE IF NOT EXISTS drug_stock (
        id INT AUTO_INCREMENT PRIMARY KEY,
        drug_name VARCHAR(200) NOT NULL,
        generic_name VARCHAR(200) NULL,
        category VARCHAR(100) NULL,
        unit VARCHAR(50) NOT NULL DEFAULT 'tablet',
        quantity_in_stock INT NOT NULL DEFAULT 0,
        reorder_level INT NOT NULL DEFAULT 10,
        unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        expiry_date DATE NULL,
        batch_number VARCHAR(100) NULL,
        supplier VARCHAR(200) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// 9. Create bills table
echo "\n[9] Creating bills table...\n";
run_sql($conn, 'Create bills',
    "CREATE TABLE IF NOT EXISTS bills (
        id INT AUTO_INCREMENT PRIMARY KEY,
        patient_id INT NOT NULL,
        visit_id INT NULL,
        total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        status ENUM('pending','partial','paid','waived') NOT NULL DEFAULT 'pending',
        created_by INT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_bill_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
        CONSTRAINT fk_bill_visit FOREIGN KEY (visit_id) REFERENCES visits(id) ON DELETE SET NULL,
        CONSTRAINT fk_bill_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// 10. Create bill_items table
echo "\n[10] Creating bill_items table...\n";
run_sql($conn, 'Create bill_items',
    "CREATE TABLE IF NOT EXISTS bill_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        bill_id INT NOT NULL,
        description VARCHAR(255) NOT NULL,
        item_type ENUM('consultation','lab','drug','procedure','other') NOT NULL DEFAULT 'other',
        amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        quantity INT NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_billitem_bill FOREIGN KEY (bill_id) REFERENCES bills(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// 11. Create payments table
echo "\n[11] Creating payments table...\n";
run_sql($conn, 'Create payments',
    "CREATE TABLE IF NOT EXISTS payments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        bill_id INT NOT NULL,
        patient_id INT NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        payment_method ENUM('cash','mpesa','insurance','other') NOT NULL DEFAULT 'cash',
        reference_no VARCHAR(100) NULL,
        received_by INT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_payment_bill FOREIGN KEY (bill_id) REFERENCES bills(id) ON DELETE CASCADE,
        CONSTRAINT fk_payment_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
        CONSTRAINT fk_payment_user FOREIGN KEY (received_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
if (!column_exists($conn, 'payments', 'bill_id')) {
    run_sql($conn, 'Add bill_id to payments', "ALTER TABLE payments ADD COLUMN bill_id INT NOT NULL AFTER id");
}

// 12. Create indexes (safe with IF NOT EXISTS logic)
echo "\n[12] Creating indexes...\n";
$indexes = [
    ['idx_queue_department', 'queue', '(department, status)'],
    ['idx_queue_patient', 'queue', '(patient_id)'],
    ['idx_prescriptions_visit', 'prescriptions', '(visit_id)'],
    ['idx_prescriptions_patient', 'prescriptions', '(patient_id)'],
    ['idx_lab_orders_visit', 'lab_orders', '(visit_id)'],
    ['idx_lab_orders_patient', 'lab_orders', '(patient_id)'],
    ['idx_bills_patient', 'bills', '(patient_id)'],
    ['idx_payments_bill', 'payments', '(bill_id)'],
];

foreach ($indexes as [$name, $table, $cols]) {
    $check = $conn->query("SHOW INDEX FROM `$table` WHERE Key_name = '$name'");
    if ($check && $check->num_rows === 0) {
        run_sql($conn, "Index $name", "CREATE INDEX $name ON $table $cols");
    } else {
        echo "  [Index $name] ... EXISTS\n";
    }
}

echo "\n=== Migration complete! ===\n";
echo "Now run: php backend/seed_users.php\n";
