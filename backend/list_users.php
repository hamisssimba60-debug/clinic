<?php
require_once 'db.php';
$conn = db();
$res = $conn->query('SELECT id, full_name, email, role, status FROM users ORDER BY id ASC');
echo "ID | Name | Email | Role | Status\n";
echo "---|---|---|---|---\n";
while($row = $res->fetch_assoc()) {
    echo "{$row['id']} | {$row['full_name']} | {$row['email']} | {$row['role']} | {$row['status']}\n";
}
