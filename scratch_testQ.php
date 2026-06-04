<?php
require 'backend/db.php';
$conn=db();
$r=$conn->query('SELECT * FROM queue');
while($row=$r->fetch_assoc()) var_dump($row);
