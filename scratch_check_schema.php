<?php
$c = mysqli_connect('localhost', 'root', '', 'clinic_hamis');
if (!$c) die("Connection failed: " . mysqli_connect_error());
$tables = ['services', 'bill_items', 'invoices', 'invoice_items', 'bills', 'payments'];
foreach ($tables as $t) {
    echo "--- Table: $t ---\n";
    $r = $c->query("DESCRIBE $t");
    if ($r) {
        while($row = $r->fetch_assoc()) {
            printf("%-20s %-15s %-10s %-10s\n", $row['Field'], $row['Type'], $row['Null'], $row['Key']);
        }
    } else {
        echo "Error describing $t: " . $c->error . "\n";
    }
    echo "\n";
}
