<?php
/**
 * Seed all default RBAC users.
 * Default password: 123456 (hashed with bcrypt)
 * Run via CLI: php backend/seed_users.php
 */
declare(strict_types=1);

require_once __DIR__ . '/db.php';

$conn = db();
$passwordHash = password_hash('123456', PASSWORD_BCRYPT);

$users = [
    ['Admin User',          'admin@clinic.com',     '0700000001', 'admin'],
    ['Clinic Receptionist', 'reception@clinic.com', '0700000002', 'receptionist'],
    ['Clinical Officer',    'doctor@clinic.com',    '0700000003', 'clinical'],
    ['Lab Technician',      'lab@clinic.com',       '0700000004', 'lab'],
    ['Chief Pharmacist',    'pharmacy@clinic.com',  '0700000005', 'pharmacy'],
    ['Clinic Cashier',      'cashier@clinic.com',   '0700000006', 'cashier'],
];

echo "=== Seeding RBAC Users ===\n\n";

foreach ($users as [$name, $email, $phone, $role]) {
    // Check if exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();

    if ($existing) {
        // Update existing user to match expected role
        $update = $conn->prepare("UPDATE users SET full_name=?, phone=?, password_hash=?, role=?, status='active' WHERE email=?");
        $update->bind_param('sssss', $name, $phone, $passwordHash, $role, $email);
        $update->execute();
        echo "  Updated: $email → $role\n";
    } else {
        $insert = $conn->prepare("INSERT INTO users (full_name, email, phone, password_hash, role, status) VALUES (?, ?, ?, ?, ?, 'active')");
        $insert->bind_param('sssss', $name, $email, $phone, $passwordHash, $role);
        if ($insert->execute()) {
            echo "  Created: $email → $role\n";
        } else {
            echo "  ERROR creating $email: " . $insert->error . "\n";
        }
    }
}

// Also seed some sample drug stock
echo "\n=== Seeding Drug Stock ===\n\n";
$drugs = [
    ['Paracetamol 500mg',   'Acetaminophen',   'Analgesic',     'tablet', 500, 50, 100.00, '2027-06-30', 'BATCH-001', 'MedSupply Co.'],
    ['Amoxicillin 250mg',   'Amoxicillin',     'Antibiotic',    'capsule', 300, 30, 250.00, '2027-03-15', 'BATCH-002', 'PharmaCo Ltd.'],
    ['Metformin 500mg',     'Metformin HCl',   'Antidiabetic',  'tablet', 200, 20, 150.00, '2027-12-01', 'BATCH-003', 'DiabetCare Inc.'],
    ['Ibuprofen 400mg',     'Ibuprofen',       'NSAID',         'tablet', 400, 40, 120.00, '2027-09-20', 'BATCH-004', 'MedSupply Co.'],
    ['Chloroquine 250mg',   'Chloroquine',     'Antimalarial',  'tablet', 150, 25, 200.00, '2027-08-10', 'BATCH-005', 'TropMed Ltd.'],
    ['ORS Sachets',         'Oral Rehydration','Electrolytes',  'sachet', 600, 100, 50.00, '2028-01-01', 'BATCH-006', 'HealthKit Co.'],
    ['Cetirizine 10mg',     'Cetirizine',      'Antihistamine', 'tablet', 250, 30, 80.00, '2027-07-15', 'BATCH-007', 'AllergyFree Inc.'],
    ['Omeprazole 20mg',     'Omeprazole',      'Antacid',       'capsule', 180, 20, 300.00, '2027-11-30', 'BATCH-008', 'GastroMed Ltd.'],
];

foreach ($drugs as [$name, $generic, $cat, $unit, $qty, $reorder, $price, $expiry, $batch, $supplier]) {
    $check = $conn->prepare("SELECT id FROM drug_stock WHERE drug_name = ? AND batch_number = ?");
    $check->bind_param('ss', $name, $batch);
    $check->execute();
    if ($check->get_result()->fetch_assoc()) {
        echo "  Skipped: $name ($batch) - already exists\n";
        continue;
    }
    $stmt = $conn->prepare("INSERT INTO drug_stock (drug_name, generic_name, category, unit, quantity_in_stock, reorder_level, unit_price, expiry_date, batch_number, supplier) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param('ssssiidsss', $name, $generic, $cat, $unit, $qty, $reorder, $price, $expiry, $batch, $supplier);
    if ($stmt->execute()) {
        echo "  Added drug: $name ($qty $unit)\n";
    } else {
        echo "  ERROR: " . $stmt->error . "\n";
    }
}

echo "\n=== Seeding Complete! ===\n";
echo "Default password for all users: 123456\n";
echo "\nLogin credentials:\n";
echo "  admin@clinic.com      (Admin)\n";
echo "  reception@clinic.com  (Receptionist)\n";
echo "  doctor@clinic.com     (Clinical Officer)\n";
echo "  lab@clinic.com        (Lab Technician)\n";
echo "  pharmacy@clinic.com   (Pharmacist)\n";
echo "  cashier@clinic.com    (Cashier)\n";
