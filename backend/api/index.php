<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../middleware/auth.php';

start_session();

$path = trim((string)($_GET['path'] ?? ''), '/');
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

function not_found(): void
{
  respond_error('Not found', 404);
}

function get_body(): array
{
  return read_json_body();
}

function audit(mysqli $conn, ?int $userId, string $action, ?string $entityType = null, ?string $entityId = null): void
{
  $ip = get_client_ip();
  $stmt = $conn->prepare(
    'INSERT INTO audit_log (user_id, action, entity_type, entity_id, ip_address) VALUES (?, ?, ?, ?, ?)'
  );
  $entityTypeVal = $entityType;
  $entityIdVal = $entityId;

  // user_id can be NULL.
  if ($userId === null) {
    $null = null;
    $stmt->bind_param('issss', $null, $action, $entityTypeVal, $entityIdVal, $ip);
  } else {
    $stmt->bind_param('issss', $userId, $action, $entityTypeVal, $entityIdVal, $ip);
  }
  $stmt->execute();
}

function clean_string(mixed $value): string
{
  return trim((string)$value);
}

$conn = db();

try {
  // AUTH
  if ($path === 'auth/login' && $method === 'POST') {
    $body = get_body();
    $email = (string)($body['email'] ?? '');
    $password = (string)($body['password'] ?? '');

    if ($email === '' || $password === '') {
      respond_error('Email and password are required', 422);
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
      respond_error('Invalid email format', 422);
    }

    $stmt = $conn->prepare('SELECT id, full_name, email, password_hash, role, status FROM users WHERE email=? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!$row || ($row['status'] ?? '') !== 'active' || !password_verify($password, (string)$row['password_hash'])) {
      respond_error('Invalid credentials', 401);
    }

    $_SESSION['user'] = [
      'id' => (int)$row['id'],
      'full_name' => (string)$row['full_name'],
      'email' => (string)$row['email'],
      'role' => (string)$row['role'],
    ];

    audit($conn, (int)$row['id'], 'LOGIN_SUCCESS', 'user', (string)$row['id']);

    respond([
      'ok' => true,
      'user' => [
        'id' => (int)$row['id'],
        'full_name' => (string)$row['full_name'],
        'role' => (string)$row['role'],
        'email' => (string)$row['email'],
      ],
    ]);
  }

  if ($path === 'auth/logout' && $method === 'POST') {
    $user = current_user();
    if ($user !== null) {
      audit($conn, (int)$user['id'], 'LOGOUT', 'user', (string)$user['id']);
    }
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
      session_destroy();
    }
    respond(['ok' => true]);
  }

  if ($path === 'auth/me' && $method === 'GET') {
    $user = require_login();
    respond([
      'ok' => true,
      'user' => [
        'id' => (int)$user['id'],
        'full_name' => (string)$user['full_name'],
        'role' => (string)$user['role'],
        'email' => (string)$user['email'],
      ],
    ]);
  }

  if ($path === 'auth/register' && $method === 'POST') {
    // Proposal mentions user registration; this phase creates new accounts as "staff".
    // Admin can later change roles via the admin users endpoints.
    $body = get_body();
    $fullName = trim((string)($body['full_name'] ?? ''));
    $email = (string)($body['email'] ?? '');
    $password = (string)($body['password'] ?? '');

    if ($fullName === '' || $email === '' || $password === '') {
      respond_error('full_name, email, and password are required', 422);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
      respond_error('Invalid email format', 422);
    }
    if (mb_strlen($password) < 6) {
      respond_error('Password must be at least 6 characters', 422);
    }

    // Check email uniqueness.
    $check = $conn->prepare('SELECT id FROM users WHERE email=? LIMIT 1');
    $check->bind_param('s', $email);
    $check->execute();
    if ($check->get_result()->fetch_assoc()) {
      respond_error('Email already exists', 409);
    }

    $passwordHash = password_hash($password, PASSWORD_BCRYPT);
    $role = 'staff';
    $status = 'active';

    $stmt = $conn->prepare('INSERT INTO users (full_name, email, password_hash, role, status) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('sssss', $fullName, $email, $passwordHash, $role, $status);
    $stmt->execute();

    $newId = (int)$conn->insert_id;
    audit($conn, $newId, 'REGISTER', 'user', (string)$newId);

    respond([
      'ok' => true,
      'user' => [
        'id' => $newId,
        'full_name' => $fullName,
        'role' => $role,
        'email' => $email,
      ],
    ], 201);
  }

  // ADMIN: USERS MANAGEMENT
  if ($path === 'users') {
    if ($method === 'GET') {
      require_role('admin');

      $result = $conn->query('SELECT id, full_name, email, role, status, created_at, updated_at FROM users ORDER BY id DESC');
      $users = [];
      while ($row = $result->fetch_assoc()) {
        $users[] = $row;
      }
      respond(['ok' => true, 'users' => $users]);
    }

    if ($method === 'POST') {
      $admin = require_role('admin');
      $body = get_body();

      $fullName = trim((string)($body['full_name'] ?? ''));
      $email = (string)($body['email'] ?? '');
      $password = (string)($body['password'] ?? '');
      $role = (string)($body['role'] ?? 'staff');
      $status = (string)($body['status'] ?? 'active');

      $allowedRoles = ['admin', 'staff'];
      $allowedStatus = ['active', 'disabled'];

      if ($fullName === '' || $email === '' || $password === '') {
        respond_error('full_name, email, and password are required', 422);
      }
      if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        respond_error('Invalid email format', 422);
      }
      if (!in_array($role, $allowedRoles, true)) {
        respond_error('Invalid role', 422);
      }
      if (!in_array($status, $allowedStatus, true)) {
        respond_error('Invalid status', 422);
      }

      if (mb_strlen($password) < 6) {
        respond_error('Password must be at least 6 characters', 422);
      }

      $check = $conn->prepare('SELECT id FROM users WHERE email=? LIMIT 1');
      $check->bind_param('s', $email);
      $check->execute();
      if ($check->get_result()->fetch_assoc()) {
        respond_error('Email already exists', 409);
      }

      $passwordHash = password_hash($password, PASSWORD_BCRYPT);
      $stmt = $conn->prepare('INSERT INTO users (full_name, email, password_hash, role, status) VALUES (?, ?, ?, ?, ?)');
      $stmt->bind_param('sssss', $fullName, $email, $passwordHash, $role, $status);
      $stmt->execute();

      $newId = (int)$conn->insert_id;
      audit($conn, (int)$admin['id'], 'USER_CREATE', 'user', (string)$newId);

      respond([
        'ok' => true,
        'user' => [
          'id' => $newId,
          'full_name' => $fullName,
          'role' => $role,
          'email' => $email,
          'status' => $status,
        ],
      ], 201);
    }
  }

  if (preg_match('#^users/(\\d+)$#', $path, $m)) {
    $userId = (int)$m[1];

    if ($method === 'PATCH') {
      $admin = require_role('admin');
      $body = get_body();

      $allowedRoles = ['admin', 'staff'];
      $allowedStatus = ['active', 'disabled'];

      $fields = [];
      $types = '';
      $values = [];

      if (array_key_exists('full_name', $body)) {
        $fullName = trim((string)$body['full_name']);
        if ($fullName === '') {
          respond_error('full_name cannot be empty', 422);
        }
        $fields[] = 'full_name=?';
        $types .= 's';
        $values[] = $fullName;
      }

      if (array_key_exists('email', $body)) {
        $email = (string)$body['email'];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
          respond_error('Invalid email format', 422);
        }
        // If changing email, ensure it doesn't belong to another user.
        $check = $conn->prepare('SELECT id FROM users WHERE email=? AND id<>? LIMIT 1');
        $check->bind_param('si', $email, $userId);
        $check->execute();
        if ($check->get_result()->fetch_assoc()) {
          respond_error('Email already exists', 409);
        }
        $fields[] = 'email=?';
        $types .= 's';
        $values[] = $email;
      }

      if (array_key_exists('role', $body)) {
        $role = (string)$body['role'];
        if (!in_array($role, $allowedRoles, true)) {
          respond_error('Invalid role', 422);
        }
        $fields[] = 'role=?';
        $types .= 's';
        $values[] = $role;
      }

      if (array_key_exists('status', $body)) {
        $status = (string)$body['status'];
        if (!in_array($status, $allowedStatus, true)) {
          respond_error('Invalid status', 422);
        }
        $fields[] = 'status=?';
        $types .= 's';
        $values[] = $status;
      }

      if (array_key_exists('password', $body)) {
        $password = (string)$body['password'];
        if (mb_strlen($password) < 6) {
          respond_error('Password must be at least 6 characters', 422);
        }
        $passwordHash = password_hash($password, PASSWORD_BCRYPT);
        $fields[] = 'password_hash=?';
        $types .= 's';
        $values[] = $passwordHash;
      }

      if (count($fields) === 0) {
        respond_error('No valid fields provided', 422);
      }

      $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id=? LIMIT 1';
      $stmt = $conn->prepare($sql);
      $types .= 'i';
      $values[] = $userId;
      $stmt->bind_param($types, ...$values);

      $stmt->execute();

      audit($conn, (int)$admin['id'], 'USER_UPDATE', 'user', (string)$userId);

      respond(['ok' => true]);
    }
  }

  // PATIENTS
  if ($path === 'patients') {
    if ($method === 'GET') {
      require_roles(['admin', 'staff']);

      $q = clean_string($_GET['q'] ?? '');
      if ($q !== '') {
        $like = '%' . $q . '%';
        $stmt = $conn->prepare(
          'SELECT id, patient_no, first_name, last_name, sex, date_of_birth, phone, address, created_at, updated_at
           FROM patients
           WHERE patient_no LIKE ? OR first_name LIKE ? OR last_name LIKE ?
           ORDER BY id DESC'
        );
        $stmt->bind_param('sss', $like, $like, $like);
        $stmt->execute();
        $result = $stmt->get_result();
      } else {
        $result = $conn->query(
          'SELECT id, patient_no, first_name, last_name, sex, date_of_birth, phone, address, created_at, updated_at
           FROM patients
           ORDER BY id DESC'
        );
      }

      $patients = [];
      while ($row = $result->fetch_assoc()) {
        $patients[] = $row;
      }
      respond(['ok' => true, 'patients' => $patients]);
    }

    if ($method === 'POST') {
      $user = require_roles(['admin', 'staff']);
      $body = get_body();

      $patientNo = clean_string($body['patient_no'] ?? '');
      $firstName = clean_string($body['first_name'] ?? '');
      $lastName = clean_string($body['last_name'] ?? '');
      $sex = clean_string($body['sex'] ?? '');
      $dob = clean_string($body['date_of_birth'] ?? '');
      $phone = clean_string($body['phone'] ?? '');
      $address = clean_string($body['address'] ?? '');

      if ($patientNo === '' || $firstName === '' || $lastName === '') {
        respond_error('patient_no, first_name, and last_name are required', 422);
      }

      $allowedSex = ['', 'M', 'F', 'Other', 'Unknown'];
      if (!in_array($sex, $allowedSex, true)) {
        respond_error('Invalid sex value', 422);
      }

      if ($dob !== '' && !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $dob)) {
        respond_error('date_of_birth must be YYYY-MM-DD', 422);
      }

      $check = $conn->prepare('SELECT id FROM patients WHERE patient_no=? LIMIT 1');
      $check->bind_param('s', $patientNo);
      $check->execute();
      if ($check->get_result()->fetch_assoc()) {
        respond_error('patient_no already exists', 409);
      }

      $sexVal = $sex === '' ? null : $sex;
      $dobVal = $dob === '' ? null : $dob;
      $phoneVal = $phone === '' ? null : $phone;
      $addressVal = $address === '' ? null : $address;

      $stmt = $conn->prepare(
        'INSERT INTO patients (patient_no, first_name, last_name, sex, date_of_birth, phone, address)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
      );
      $stmt->bind_param('sssssss', $patientNo, $firstName, $lastName, $sexVal, $dobVal, $phoneVal, $addressVal);
      $stmt->execute();

      $newId = (int)$conn->insert_id;
      audit($conn, (int)$user['id'], 'PATIENT_CREATE', 'patient', (string)$newId);
      respond(['ok' => true, 'id' => $newId], 201);
    }
  }

  if (preg_match('#^patients/(\\d+)$#', $path, $m)) {
    $patientId = (int)$m[1];

    if ($method === 'GET') {
      require_roles(['admin', 'staff']);
      $stmt = $conn->prepare(
        'SELECT id, patient_no, first_name, last_name, sex, date_of_birth, phone, address, created_at, updated_at
         FROM patients WHERE id=? LIMIT 1'
      );
      $stmt->bind_param('i', $patientId);
      $stmt->execute();
      $patient = $stmt->get_result()->fetch_assoc();
      if (!$patient) {
        respond_error('Patient not found', 404);
      }
      respond(['ok' => true, 'patient' => $patient]);
    }

    if ($method === 'PATCH') {
      $user = require_roles(['admin', 'staff']);
      $body = get_body();

      $fields = [];
      $types = '';
      $values = [];

      if (array_key_exists('patient_no', $body)) {
        $patientNo = clean_string($body['patient_no']);
        if ($patientNo === '') {
          respond_error('patient_no cannot be empty', 422);
        }
        $check = $conn->prepare('SELECT id FROM patients WHERE patient_no=? AND id<>? LIMIT 1');
        $check->bind_param('si', $patientNo, $patientId);
        $check->execute();
        if ($check->get_result()->fetch_assoc()) {
          respond_error('patient_no already exists', 409);
        }
        $fields[] = 'patient_no=?';
        $types .= 's';
        $values[] = $patientNo;
      }

      if (array_key_exists('first_name', $body)) {
        $firstName = clean_string($body['first_name']);
        if ($firstName === '') {
          respond_error('first_name cannot be empty', 422);
        }
        $fields[] = 'first_name=?';
        $types .= 's';
        $values[] = $firstName;
      }

      if (array_key_exists('last_name', $body)) {
        $lastName = clean_string($body['last_name']);
        if ($lastName === '') {
          respond_error('last_name cannot be empty', 422);
        }
        $fields[] = 'last_name=?';
        $types .= 's';
        $values[] = $lastName;
      }

      if (array_key_exists('sex', $body)) {
        $sex = clean_string($body['sex']);
        $allowedSex = ['M', 'F', 'Other', 'Unknown', ''];
        if (!in_array($sex, $allowedSex, true)) {
          respond_error('Invalid sex value', 422);
        }
        $sexVal = $sex === '' ? null : $sex;
        $fields[] = 'sex=?';
        $types .= 's';
        $values[] = $sexVal;
      }

      if (array_key_exists('date_of_birth', $body)) {
        $dob = clean_string($body['date_of_birth']);
        if ($dob !== '' && !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $dob)) {
          respond_error('date_of_birth must be YYYY-MM-DD', 422);
        }
        $dobVal = $dob === '' ? null : $dob;
        $fields[] = 'date_of_birth=?';
        $types .= 's';
        $values[] = $dobVal;
      }

      if (array_key_exists('phone', $body)) {
        $phone = clean_string($body['phone']);
        $phoneVal = $phone === '' ? null : $phone;
        $fields[] = 'phone=?';
        $types .= 's';
        $values[] = $phoneVal;
      }

      if (array_key_exists('address', $body)) {
        $address = clean_string($body['address']);
        $addressVal = $address === '' ? null : $address;
        $fields[] = 'address=?';
        $types .= 's';
        $values[] = $addressVal;
      }

      if (count($fields) === 0) {
        respond_error('No valid fields provided', 422);
      }

      $sql = 'UPDATE patients SET ' . implode(', ', $fields) . ' WHERE id=? LIMIT 1';
      $stmt = $conn->prepare($sql);
      $types .= 'i';
      $values[] = $patientId;
      $stmt->bind_param($types, ...$values);
      $stmt->execute();

      if ($stmt->affected_rows === 0) {
        $checkExists = $conn->prepare('SELECT id FROM patients WHERE id=? LIMIT 1');
        $checkExists->bind_param('i', $patientId);
        $checkExists->execute();
        if (!$checkExists->get_result()->fetch_assoc()) {
          respond_error('Patient not found', 404);
        }
      }

      audit($conn, (int)$user['id'], 'PATIENT_UPDATE', 'patient', (string)$patientId);
      respond(['ok' => true]);
    }
  }

  if (preg_match('#^patients/(\\d+)/visits$#', $path, $m)) {
    $patientId = (int)$m[1];

    if ($method === 'GET') {
      require_roles(['admin', 'staff']);

      $checkPatient = $conn->prepare('SELECT id FROM patients WHERE id=? LIMIT 1');
      $checkPatient->bind_param('i', $patientId);
      $checkPatient->execute();
      if (!$checkPatient->get_result()->fetch_assoc()) {
        respond_error('Patient not found', 404);
      }

      $stmt = $conn->prepare(
        'SELECT v.id, v.patient_id, v.visit_date, v.reason_for_visit, v.clinical_notes,
                v.created_by_user_id, v.created_at, v.updated_at,
                u.full_name AS created_by_name
         FROM visits v
         LEFT JOIN users u ON u.id = v.created_by_user_id
         WHERE v.patient_id=?
         ORDER BY v.visit_date DESC, v.id DESC'
      );
      $stmt->bind_param('i', $patientId);
      $stmt->execute();
      $result = $stmt->get_result();

      $visits = [];
      while ($row = $result->fetch_assoc()) {
        $visits[] = $row;
      }
      respond(['ok' => true, 'visits' => $visits]);
    }

    if ($method === 'POST') {
      $user = require_roles(['admin', 'staff']);
      $body = get_body();

      $visitDate = clean_string($body['visit_date'] ?? '');
      $reason = clean_string($body['reason_for_visit'] ?? '');
      $notes = clean_string($body['clinical_notes'] ?? '');

      if ($visitDate === '') {
        respond_error('visit_date is required', 422);
      }
      if (!preg_match('/^\\d{4}-\\d{2}-\\d{2}(?:[ T]\\d{2}:\\d{2}(?::\\d{2})?)?$/', $visitDate)) {
        respond_error('visit_date format must be YYYY-MM-DD HH:MM:SS (or close equivalent)', 422);
      }

      // Normalize date to MySQL DATETIME string.
      $normalizedVisitDate = str_replace('T', ' ', $visitDate);
      if (preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $normalizedVisitDate)) {
        $normalizedVisitDate .= ' 00:00:00';
      } elseif (preg_match('/^\\d{4}-\\d{2}-\\d{2} \\d{2}:\\d{2}$/', $normalizedVisitDate)) {
        $normalizedVisitDate .= ':00';
      }

      $checkPatient = $conn->prepare('SELECT id FROM patients WHERE id=? LIMIT 1');
      $checkPatient->bind_param('i', $patientId);
      $checkPatient->execute();
      if (!$checkPatient->get_result()->fetch_assoc()) {
        respond_error('Patient not found', 404);
      }

      $reasonVal = $reason === '' ? null : $reason;
      $notesVal = $notes === '' ? null : $notes;
      $createdBy = (int)$user['id'];

      $stmt = $conn->prepare(
        'INSERT INTO visits (patient_id, visit_date, reason_for_visit, clinical_notes, created_by_user_id)
         VALUES (?, ?, ?, ?, ?)'
      );
      $stmt->bind_param('isssi', $patientId, $normalizedVisitDate, $reasonVal, $notesVal, $createdBy);
      $stmt->execute();

      $visitId = (int)$conn->insert_id;
      audit($conn, (int)$user['id'], 'VISIT_CREATE', 'visit', (string)$visitId);
      respond(['ok' => true, 'id' => $visitId], 201);
    }
  }

  if (preg_match('#^visits/(\\d+)$#', $path, $m)) {
    $visitId = (int)$m[1];

    if ($method === 'GET') {
      require_roles(['admin', 'staff']);
      $stmt = $conn->prepare(
        'SELECT v.id, v.patient_id, v.visit_date, v.reason_for_visit, v.clinical_notes, v.created_by_user_id,
                v.created_at, v.updated_at, u.full_name AS created_by_name
         FROM visits v
         LEFT JOIN users u ON u.id = v.created_by_user_id
         WHERE v.id=? LIMIT 1'
      );
      $stmt->bind_param('i', $visitId);
      $stmt->execute();
      $visit = $stmt->get_result()->fetch_assoc();
      if (!$visit) {
        respond_error('Visit not found', 404);
      }
      respond(['ok' => true, 'visit' => $visit]);
    }

    if ($method === 'PATCH') {
      $user = require_roles(['admin', 'staff']);
      $body = get_body();

      $fields = [];
      $types = '';
      $values = [];

      if (array_key_exists('visit_date', $body)) {
        $visitDate = clean_string($body['visit_date']);
        if ($visitDate === '') {
          respond_error('visit_date cannot be empty', 422);
        }
        if (!preg_match('/^\\d{4}-\\d{2}-\\d{2}(?:[ T]\\d{2}:\\d{2}(?::\\d{2})?)?$/', $visitDate)) {
          respond_error('visit_date format must be YYYY-MM-DD HH:MM:SS (or close equivalent)', 422);
        }
        $normalizedVisitDate = str_replace('T', ' ', $visitDate);
        if (preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $normalizedVisitDate)) {
          $normalizedVisitDate .= ' 00:00:00';
        } elseif (preg_match('/^\\d{4}-\\d{2}-\\d{2} \\d{2}:\\d{2}$/', $normalizedVisitDate)) {
          $normalizedVisitDate .= ':00';
        }
        $fields[] = 'visit_date=?';
        $types .= 's';
        $values[] = $normalizedVisitDate;
      }

      if (array_key_exists('reason_for_visit', $body)) {
        $reason = clean_string($body['reason_for_visit']);
        $reasonVal = $reason === '' ? null : $reason;
        $fields[] = 'reason_for_visit=?';
        $types .= 's';
        $values[] = $reasonVal;
      }

      if (array_key_exists('clinical_notes', $body)) {
        $notes = clean_string($body['clinical_notes']);
        $notesVal = $notes === '' ? null : $notes;
        $fields[] = 'clinical_notes=?';
        $types .= 's';
        $values[] = $notesVal;
      }

      if (count($fields) === 0) {
        respond_error('No valid fields provided', 422);
      }

      $sql = 'UPDATE visits SET ' . implode(', ', $fields) . ' WHERE id=? LIMIT 1';
      $stmt = $conn->prepare($sql);
      $types .= 'i';
      $values[] = $visitId;
      $stmt->bind_param($types, ...$values);
      $stmt->execute();

      if ($stmt->affected_rows === 0) {
        $checkExists = $conn->prepare('SELECT id FROM visits WHERE id=? LIMIT 1');
        $checkExists->bind_param('i', $visitId);
        $checkExists->execute();
        if (!$checkExists->get_result()->fetch_assoc()) {
          respond_error('Visit not found', 404);
        }
      }

      audit($conn, (int)$user['id'], 'VISIT_UPDATE', 'visit', (string)$visitId);
      respond(['ok' => true]);
    }
  }

  // REPORTS
  if ($path === 'reports/visits' && $method === 'GET') {
    require_roles(['admin', 'staff']);

    $from = clean_string($_GET['from'] ?? '');
    $to = clean_string($_GET['to'] ?? '');
    if ($from === '' || $to === '') {
      respond_error('from and to are required', 422);
    }
    if (!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $from) || !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $to)) {
      respond_error('from/to format must be YYYY-MM-DD', 422);
    }

    $fromDate = $from . ' 00:00:00';
    $toDate = $to . ' 23:59:59';

    $stmt = $conn->prepare(
      'SELECT v.id, v.visit_date, v.reason_for_visit, p.patient_no, p.first_name, p.last_name
       FROM visits v
       INNER JOIN patients p ON p.id = v.patient_id
       WHERE v.visit_date BETWEEN ? AND ?
       ORDER BY v.visit_date DESC'
    );
    $stmt->bind_param('ss', $fromDate, $toDate);
    $stmt->execute();
    $result = $stmt->get_result();

    $rows = [];
    while ($row = $result->fetch_assoc()) {
      $rows[] = $row;
    }

    $countStmt = $conn->prepare(
      'SELECT COUNT(*) AS total_visits, COUNT(DISTINCT patient_id) AS total_unique_patients
       FROM visits
       WHERE visit_date BETWEEN ? AND ?'
    );
    $countStmt->bind_param('ss', $fromDate, $toDate);
    $countStmt->execute();
    $summary = $countStmt->get_result()->fetch_assoc();

    respond([
      'ok' => true,
      'summary' => [
        'total_visits' => (int)($summary['total_visits'] ?? 0),
        'total_unique_patients' => (int)($summary['total_unique_patients'] ?? 0),
      ],
      'rows' => $rows,
    ]);
  }

  if ($path === 'reports/new-patients' && $method === 'GET') {
    require_roles(['admin', 'staff']);

    $from = clean_string($_GET['from'] ?? '');
    $to = clean_string($_GET['to'] ?? '');
    if ($from === '' || $to === '') {
      respond_error('from and to are required', 422);
    }
    if (!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $from) || !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $to)) {
      respond_error('from/to format must be YYYY-MM-DD', 422);
    }

    $fromDate = $from . ' 00:00:00';
    $toDate = $to . ' 23:59:59';

    $stmt = $conn->prepare(
      'SELECT id, patient_no, first_name, last_name, sex, phone, created_at
       FROM patients
       WHERE created_at BETWEEN ? AND ?
       ORDER BY created_at DESC'
    );
    $stmt->bind_param('ss', $fromDate, $toDate);
    $stmt->execute();
    $result = $stmt->get_result();

    $rows = [];
    while ($row = $result->fetch_assoc()) {
      $rows[] = $row;
    }

    respond([
      'ok' => true,
      'summary' => ['total_new_patients' => count($rows)],
      'rows' => $rows,
    ]);
  }

  not_found();
} catch (Throwable $e) {
  respond_error('Server error', 500, ['exception' => $e->getMessage()]);
}

