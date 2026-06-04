<?php
require 'backend/db.php';
$conn=db();
var_dump($conn->query("SELECT CURDATE(), NOW()")->fetch_assoc());
