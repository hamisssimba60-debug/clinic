<?php
$c = new mysqli('localhost', 'root', '', 'clinic_hamis');
if ($c->connect_error) die("Connection failed: " . $c->connect_error);

$target = 'users';

// Get foreign keys that point to 'users'
$sql = "SELECT 
  TABLE_NAME, 
  COLUMN_NAME, 
  CONSTRAINT_NAME, 
  REFERENCED_TABLE_NAME, 
  REFERENCED_COLUMN_NAME
FROM
  INFORMATION_SCHEMA.KEY_COLUMN_USAGE
WHERE
  REFERENCED_TABLE_SCHEMA = 'clinic_hamis' AND
  REFERENCED_TABLE_NAME = 'users';";

$res = $c->query($sql);
echo "Tables referencing 'users':\n";
while ($row = $res->fetch_assoc()) {
    echo "- Table: {$row['TABLE_NAME']}, Column: {$row['COLUMN_NAME']}\n";
}
echo "\nChecking if current users have these records...\n";
?>
