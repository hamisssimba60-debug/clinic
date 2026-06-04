<?php
$c = new mysqli("localhost", "root", "", "clinic_hamis");
$tables = ['patients', 'visits', 'lab_orders', 'prescriptions', 'bills', 'queue', 'users'];
foreach ($tables as $t) {
    $r = $c->query("SELECT COUNT(*) FROM $t")->fetch_row()[0];
    echo "$t: $r\n";
}
$res = $c->query("SELECT * FROM lab_orders");
while ($r = $res->fetch_assoc()) print_r($r);
