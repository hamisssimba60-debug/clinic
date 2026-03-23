<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

function current_user(): ?array
{
  start_session();
  if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    return null;
  }
  return $_SESSION['user'];
}

function require_login(): array
{
  $user = current_user();
  if ($user === null) {
    respond_error('Unauthorized', 401);
  }
  return $user;
}

function require_role(string $role): array
{
  $user = require_login();
  if (($user['role'] ?? null) !== $role) {
    respond_error('Forbidden', 403);
  }
  return $user;
}

function require_roles(array $roles): array
{
  $user = require_login();
  $userRole = (string)($user['role'] ?? '');
  if (!in_array($userRole, $roles, true)) {
    respond_error('Forbidden', 403);
  }
  return $user;
}

