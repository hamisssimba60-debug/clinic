<?php
$c = new mysqli("localhost", "root", "", "clinic_hamis");
$visit_id = 1; // Assuming 1 exists
$patient_id = 1; // Assuming 1 exists
$test_name = "Manual Test";
$ordered_by = 1; // Assuming 1 exists
$sql = "INSERT INTO lab_orders (visit_id, patient_id, test_name, ordered_by) VALUES (?, ?, ?, ?)";
$s = $c->prepare($sql);
$s->bind_param("iisi", $visit_id, $patient_id, $test_name, $ordered_by);
if ($s->execute()) {
    echo "Success: ID " . $c->insert_id . "\n";
} else {
    echo "Error: " . $c->error . "\n";
}
