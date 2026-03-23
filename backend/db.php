<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function db(): mysqli
{
  static $conn = null;

  if ($conn instanceof mysqli) {
    return $conn;
  }

  $config = require __DIR__ . '/config.php';
  $host = (string)$config['db_host'];
  $port = (int)($config['db_port'] ?? 3306);
  $dbName = (string)$config['db_name'];
  $user = (string)$config['db_user'];
  $pass = (string)$config['db_pass'];

  try {
    $conn = new mysqli($host, $user, $pass, $dbName, $port);
  } catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
      'ok' => false,
      'error' => 'Database connection failed',
      'details' => 'Please start MySQL in XAMPP and verify database credentials/port in backend/config.php',
      'exception' => $e->getMessage(),
    ]);
    exit;
  }

  if ($conn->connect_error) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
      'ok' => false,
      'error' => 'Database connection failed',
      'details' => 'Please start MySQL in XAMPP and verify database credentials/port in backend/config.php',
      'exception' => $conn->connect_error,
    ]);
    exit;
  }

  $conn->set_charset('utf8mb4');
  return $conn;
}

