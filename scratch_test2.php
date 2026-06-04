<?php
require 'backend/db.php';
$conn=db();

$tables = ['payments', 'bills', 'bill_items', 'prescriptions', 'visits'];

foreach($tables as $table) {
    echo "--- $table ---\n";
    $r = $conn->query("DESCRIBE $table");
    if($r) {
        while($row = $r->fetch_assoc()) {
            echo $row['Field']." (".$row['Type'].")\n";
        }
    } else {
        echo "Missing!\n";
    }
}
