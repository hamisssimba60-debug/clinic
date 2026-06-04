<?php
require_once 'db.php';
$conn = db();

$updates = [
    2 => 'staff',
    3 => 'doctor',
    4 => 'pharmacy'
];

foreach ($updates as $id => $role) {
    $stmt = $conn->prepare("UPDATE users SET role=? WHERE id=?");
    $stmt->bind_param('si', $role, $id);
    if ($stmt->execute()) {
        echo "User ID $id role updated to $role\n";
    } else {
        echo "Error updating user ID $id: " . $conn->error . "\n";
    }
}
