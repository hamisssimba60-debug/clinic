<?php
$c = mysqli_connect('localhost', 'root', '', 'clinic_hamis');
if (!$c) die("Connection failed: " . mysqli_connect_error());

$sqls = [
    "CREATE TABLE IF NOT EXISTS services (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(200) NOT NULL,
        category ENUM('consultation', 'lab', 'pharmacy', 'procedure', 'admission', 'other') NOT NULL,
        price DECIMAL(12,2) NOT NULL DEFAULT 0,
        description TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )",
    "CREATE TABLE IF NOT EXISTS bill_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        bill_id INT NOT NULL,
        service_id INT NULL,
        item_name VARCHAR(200) NOT NULL,
        quantity INT NOT NULL DEFAULT 1,
        unit_price DECIMAL(12,2) NOT NULL,
        total_price DECIMAL(12,2) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (bill_id)
    )",
    "INSERT IGNORE INTO services (name, category, price) VALUES 
        ('General Consultation', 'consultation', 10000),
        ('Specialist Consultation', 'consultation', 30000),
        ('Full Blood Picture', 'lab', 15000),
        ('Malaria mRDT', 'lab', 5000),
        ('Urinalysis', 'lab', 10000),
        ('Blood Sugar', 'lab', 5000),
        ('Admission / Bed (Normal)', 'admission', 20000),
        ('Admission / Bed (ICU)', 'admission', 150000),
        ('Surgical Procedure (Minor)', 'procedure', 50000),
        ('Surgical Procedure (Major)', 'procedure', 500000)"
];

foreach ($sqls as $sql) {
    if ($c->query($sql)) {
        echo "Executed: " . substr($sql, 0, 50) . "...\n";
    } else {
        echo "Error: " . $c->error . "\n";
    }
}
echo "Billing tables setup complete.\n";
