<?php
require 'backend/db.php';
$conn=db();
$r=$conn->query('DESCRIBE payments');
while($row=$r->fetch_assoc()) {
    var_dump($row);
}
