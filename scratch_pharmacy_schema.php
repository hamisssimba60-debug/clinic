<?php
$c = new mysqli('localhost', 'root', '', 'clinic_hamis');
if ($c->connect_error) die($c->connect_error);

echo "--- DRUG_STOCK ---\n";
$res = $c->query("DESCRIBE drug_stock");
while($row = $res->fetch_assoc()) {
    echo "{$row['Field']} - {$row['Type']}\n";
}

echo "\n--- PRESCRIPTIONS ---\n";
$res = $c->query("DESCRIBE prescriptions");
while($row = $res->fetch_assoc()) {
    echo "{$row['Field']} - {$row['Type']}\n";
}
?>
