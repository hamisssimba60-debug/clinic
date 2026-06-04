<?php
require 'backend/db.php';
$conn=db();
var_dump($conn->query("SELECT COUNT(*) FROM payments")->fetch_assoc());
var_dump($conn->query("SELECT COUNT(*) FROM prescriptions")->fetch_assoc());
var_dump($conn->query("SELECT COUNT(*) FROM lab_orders")->fetch_assoc());
var_dump($conn->query("SELECT COUNT(*) FROM lab_results")->fetch_assoc());
var_dump($conn->query("SELECT COUNT(*) FROM bills")->fetch_assoc());
