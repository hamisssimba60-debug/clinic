<?php
require_once __DIR__ . '/../backend/db.php';
$c = db();
echo "=== VISITS TABLE COLUMNS ===\n";
$r = $c->query('DESCRIBE visits');
while($row = $r->fetch_assoc()) {
    echo $row['Field'] . ' | ' . $row['Type'] . "\n";
}

echo "\n=== PATIENTS COUNT ===\n";
$r = $c->query('SELECT COUNT(*) AS c FROM patients');
echo "Total: " . $r->fetch_assoc()['c'] . "\n";

echo "\n=== QUEUE COUNT (today) ===\n";
$today = date('Y-m-d');
$r = $c->query("SELECT COUNT(*) AS c FROM queue WHERE status IN ('waiting','in_progress') AND DATE(created_at)='$today'");
echo "Waiting: " . $r->fetch_assoc()['c'] . "\n";

echo "\n=== PAYMENTS (today) ===\n";
$r = $c->query("SELECT COALESCE(SUM(amount),0) AS c FROM payments WHERE DATE(created_at)='$today'");
echo "Revenue: " . $r->fetch_assoc()['c'] . "\n";

echo "\n=== DRUG STOCK EXPIRING ===\n";
$r = $c->query("SELECT COUNT(*) AS c FROM drug_stock WHERE expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND quantity_in_stock > 0");
echo "Expiring: " . $r->fetch_assoc()['c'] . "\n";

echo "\n=== TEST reports/summary query ===\n";
try {
    $tp = $c->query('SELECT COUNT(*) AS c FROM patients')->fetch_assoc()['c'];
    echo "OK - total_patients = $tp\n";
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
