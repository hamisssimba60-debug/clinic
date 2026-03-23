<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

// JSON API bootstrap.
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=utf-8');

function respond(array $payload, int $statusCode = 200): void
{
  http_response_code($statusCode);
  echo json_encode($payload);
  exit;
}

function respond_error(string $message, int $statusCode = 400, array $details = []): void
{
  respond([
    'ok' => false,
    'error' => $message,
    'details' => $details,
  ], $statusCode);
}

function read_json_body(): array
{
  $raw = file_get_contents('php://input');
  if ($raw === false || trim($raw) === '') {
    return [];
  }
  $data = json_decode($raw, true);
  if (!is_array($data)) {
    respond_error('Invalid JSON body', 400);
  }
  return $data;
}

function start_session(): void
{
  static $started = false;
  if ($started) {
    return;
  }

  $config = require __DIR__ . '/config.php';
  session_name((string)$config['session_name']);
  session_set_cookie_params([
    'lifetime' => (int)$config['session_lifetime_seconds'],
    'path' => '/',
    'httponly' => true,
    'secure' => false, // Local HTTP. Use true for HTTPS deployments.
    'samesite' => 'Lax',
  ]);

  if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
  }

  $started = true;
}

function get_client_ip(): ?string
{
  // Basic best-effort.
  if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
    return explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR'])[0];
  }
  if (!empty($_SERVER['REMOTE_ADDR'])) {
    return (string)$_SERVER['REMOTE_ADDR'];
  }
  return null;
}

set_exception_handler(function (Throwable $e) {
  respond_error('Server error', 500, ['exception' => $e->getMessage()]);
});

