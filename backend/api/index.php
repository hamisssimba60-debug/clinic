<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../middleware/auth.php';

start_session();

$path = trim((string)($_GET['path'] ?? ''), '/');
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

// Allow CORS for local dev
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($method === 'OPTIONS') { http_response_code(204); exit; }

function not_found(): void { respond_error('Not found', 404); }
function get_body(): array { return read_json_body(); }
function clean(mixed $v): string { return trim((string)$v); }

function audit(mysqli $c, ?int $uid, string $action, ?string $etype = null, ?string $eid = null): void {
  $ip = get_client_ip();
  $s = $c->prepare('INSERT INTO audit_log (user_id,action,entity_type,entity_id,ip_address) VALUES (?,?,?,?,?)');
  if ($uid === null) { $n=null; $s->bind_param('issss',$n,$action,$etype,$eid,$ip); }
  else { $s->bind_param('issss',$uid,$action,$etype,$eid,$ip); }
  $s->execute();
}

// Allowed roles constant
const VALID_ROLES = ['admin','receptionist','clinical','lab','pharmacy','cashier'];
const ALL_ROLES = ['admin','receptionist','clinical','lab','pharmacy','cashier'];

$conn = db();

try {

// ========== AUTH ==========
if ($path === 'auth/login' && $method === 'POST') {
  $b = get_body();
  $email = (string)($b['email'] ?? '');
  $pw = (string)($b['password'] ?? '');
  if ($email === '' || $pw === '') respond_error('Email and password required', 422);
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respond_error('Invalid email', 422);

  $s = $conn->prepare('SELECT id,full_name,email,phone,password_hash,role,status,avatar_url,created_at FROM users WHERE email=? LIMIT 1');
  $s->bind_param('s', $email); $s->execute();
  $r = $s->get_result()->fetch_assoc();

  if (!$r || ($r['status']??'') !== 'active' || !password_verify($pw, (string)$r['password_hash']))
    respond_error('Invalid credentials', 401);

  $_SESSION['user'] = [
    'id' => (int)$r['id'],
    'full_name' => $r['full_name'],
    'email' => $r['email'],
    'phone' => $r['phone'] ?? '',
    'role' => $r['role'],
    'status' => $r['status'] ?? 'active',
    'avatar_url' => $r['avatar_url'] ?? null,
    'created_at' => $r['created_at'] ?? date('Y-m-d H:i:s')
  ];
  audit($conn, (int)$r['id'], 'LOGIN_SUCCESS', 'user', (string)$r['id']);
  session_write_close();
  respond(['ok'=>true,'user'=>$_SESSION['user']]);
}

if ($path === 'auth/logout' && $method === 'POST') {
  $u = current_user();
  if ($u) audit($conn, (int)$u['id'], 'LOGOUT', 'user', (string)$u['id']);
  $_SESSION = [];
  if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
  respond(['ok'=>true]);
}

if ($path === 'auth/me' && $method === 'GET') {
  $u = require_login();
  session_write_close();
  respond(['ok'=>true, 'user'=>$u]);
}

// ========== USERS (Admin only) ==========
if ($path === 'users') {
  if ($method === 'GET') {
    require_role('admin');
    $q = clean($_GET['q'] ?? '');
    if ($q !== '') {
      $sql = 'SELECT id,full_name,email,phone,role,status,created_at FROM users WHERE full_name LIKE ? OR email LIKE ? OR role LIKE ? ORDER BY id DESC';
      $l = "%$q%";
      $s = $conn->prepare($sql);
      $s->bind_param('sss', $l, $l, $l);
      $s->execute(); $r = $s->get_result();
    } else {
      $r = $conn->query('SELECT id,full_name,email,phone,role,status,created_at FROM users ORDER BY id DESC');
    }
    $users = [];
    while ($row = $r->fetch_assoc()) $users[] = $row;
    respond(['ok'=>true, 'users'=>$users]);
  }
  if ($method === 'POST') {
    $admin = require_role('admin');
    $b = get_body();
    $fn = clean($b['full_name']??''); $em = (string)($b['email']??'');
    $ph = clean($b['phone']??''); $pw = (string)($b['password']??'');
    $rl = (string)($b['role']??'receptionist'); $st = (string)($b['status']??'active');

    if ($fn===''||$em===''||$pw==='') respond_error('full_name, email, password required', 422);
    if (!filter_var($em, FILTER_VALIDATE_EMAIL)) respond_error('Invalid email', 422);
    if (!in_array($rl, VALID_ROLES, true)) respond_error('Invalid role', 422);
    if (!in_array($st, ['active','disabled'], true)) respond_error('Invalid status', 422);
    if (mb_strlen($pw) < 6) respond_error('Password min 6 chars', 422);

    $ck = $conn->prepare('SELECT id FROM users WHERE email=? LIMIT 1');
    $ck->bind_param('s',$em); $ck->execute();
    if ($ck->get_result()->fetch_assoc()) respond_error('Email already exists', 409);

    $hash = password_hash($pw, PASSWORD_BCRYPT);
    $s = $conn->prepare('INSERT INTO users (full_name,email,phone,password_hash,role,status) VALUES (?,?,?,?,?,?)');
    $s->bind_param('ssssss', $fn,$em,$ph,$hash,$rl,$st); $s->execute();
    $nid = (int)$conn->insert_id;
    audit($conn, (int)$admin['id'], 'USER_CREATE', 'user', (string)$nid);
    respond(['ok'=>true,'user'=>['id'=>$nid,'full_name'=>$fn,'email'=>$em,'phone'=>$ph,'role'=>$rl,'status'=>$st]], 201);
  }
}

if (preg_match('#^users/(\d+)$#', $path, $m)) {
  $uid = (int)$m[1];
  if ($method === 'PATCH') {
    $admin = require_role('admin');
    $b = get_body();
    $fields=[]; $types=''; $vals=[];

    if (array_key_exists('full_name',$b)) { $v=clean($b['full_name']); if($v==='') respond_error('Name required',422); $fields[]='full_name=?'; $types.='s'; $vals[]=$v; }
    if (array_key_exists('phone',$b)) { $fields[]='phone=?'; $types.='s'; $vals[]=clean($b['phone']); }
    if (array_key_exists('email',$b)) {
      $v=(string)$b['email']; if(!filter_var($v,FILTER_VALIDATE_EMAIL)) respond_error('Invalid email',422);
      $ck=$conn->prepare('SELECT id FROM users WHERE email=? AND id<>? LIMIT 1'); $ck->bind_param('si',$v,$uid); $ck->execute();
      if($ck->get_result()->fetch_assoc()) respond_error('Email exists',409);
      $fields[]='email=?'; $types.='s'; $vals[]=$v;
    }
    if (array_key_exists('role',$b)) { $v=(string)$b['role']; if(!in_array($v,VALID_ROLES,true)) respond_error('Invalid role',422); $fields[]='role=?'; $types.='s'; $vals[]=$v; }
    if (array_key_exists('status',$b)) { $v=(string)$b['status']; if(!in_array($v,['active','disabled'],true)) respond_error('Invalid status',422); $fields[]='status=?'; $types.='s'; $vals[]=$v; }
    if (array_key_exists('password',$b)) { $v=(string)$b['password']; if(mb_strlen($v)<6) respond_error('Password min 6',422); $fields[]='password_hash=?'; $types.='s'; $vals[]=password_hash($v,PASSWORD_BCRYPT); }

    if (!$fields) respond_error('No fields',422);
    $sql='UPDATE users SET '.implode(',',$fields).' WHERE id=?'; $types.='i'; $vals[]=$uid;
    $s=$conn->prepare($sql); $s->bind_param($types,...$vals); $s->execute();
    audit($conn,(int)$admin['id'],'USER_UPDATE','user',(string)$uid);
    respond(['ok'=>true]);
  }
  if ($method === 'DELETE') {
    $admin = require_role('admin');
    if ($uid === (int)$admin['id']) respond_error('Cannot delete yourself', 400);
    
    try {
      $s = $conn->prepare('DELETE FROM users WHERE id = ? LIMIT 1');
      $s->bind_param('i', $uid);
      $s->execute();
      audit($conn, (int)$admin['id'], 'USER_DELETE', 'user', (string)$uid);
      respond(['ok' => true, 'message' => 'User deleted permanently']);
    } catch (mysqli_sql_exception $e) {
      // 1451 is the code for foreign key constraint failure
      if ($e->getCode() === 1451) {
        $s = $conn->prepare("UPDATE users SET status = 'disabled' WHERE id = ?");
        $s->bind_param('i', $uid);
        $s->execute();
        audit($conn, (int)$admin['id'], 'USER_DISABLE', 'user', (string)$uid);
        respond([
          'ok' => true, 
          'message' => 'User has active records and was deactivated for safety.',
          'deactivated' => true
        ]);
      } else {
        throw $e;
      }
    }
  }
}

// ========== PATIENTS ==========
if ($path === 'patients') {
  if ($method === 'GET') {
    require_roles(ALL_ROLES);
    $q = clean($_GET['q'] ?? '');
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
    $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;

    if ($q !== '') {
      $like = "%$q%";
      $s = $conn->prepare('SELECT * FROM patients WHERE patient_no LIKE ? OR first_name LIKE ? OR last_name LIKE ? ORDER BY id DESC LIMIT ? OFFSET ?');
      $s->bind_param('sssii', $like, $like, $like, $limit, $offset);
      $s->execute();
      $r = $s->get_result();
    } else {
      $s = $conn->prepare('SELECT * FROM patients ORDER BY id DESC LIMIT ? OFFSET ?');
      $s->bind_param('ii', $limit, $offset);
      $s->execute();
      $r = $s->get_result();
    }
    $rows=[]; while($row=$r->fetch_assoc()) $rows[]=$row;
    respond(['ok'=>true,'patients'=>$rows]);
  }
    if ($method === 'POST') {
      $u = require_roles(['admin', 'receptionist']);
      $b = get_body();
      $pno=clean($b['patient_no']??''); $fn=clean($b['first_name']??''); $ln=clean($b['last_name']??'');
      $sex=clean($b['sex']??''); $dob=clean($b['date_of_birth']??'');
      $ph=clean($b['phone']??''); $addr=clean($b['address']??'');
      $ins=clean($b['insurance_type']??'None');
      $insNo=clean($b['insurance_no']??'');
      $controlNo=clean($b['control_number']??'');

      if($fn===''||$ln==='') respond_error('first_name and last_name required',422);

      // Normalize None/Cash insurance type
      if (strtolower($ins) === 'none' || strtolower($ins) === 'cash' || $ins === '') {
        $ins = 'None';
      }

      // Auto-generate patient_no if not provided (format: P-YYYYNNNN)
      if ($pno === '') {
        $year = date('Y');
        $maxRes = $conn->query("SELECT patient_no FROM patients WHERE patient_no LIKE 'P-{$year}%' ORDER BY patient_no DESC LIMIT 1");
        $maxRow = $maxRes->fetch_assoc();
        if ($maxRow) {
          $lastNum = (int)substr((string)$maxRow['patient_no'], 6); // after "P-2026"
          $pno = 'P-' . $year . str_pad((string)($lastNum + 1), 4, '0', STR_PAD_LEFT);
        } else {
          $pno = 'P-' . $year . '0001';
        }
      }

      $ck=$conn->prepare('SELECT id FROM patients WHERE patient_no=? LIMIT 1'); $ck->bind_param('s',$pno); $ck->execute();
      if($ck->get_result()->fetch_assoc()) respond_error('patient_no exists',409);

      $s=$conn->prepare('INSERT INTO patients (patient_no,first_name,last_name,sex,date_of_birth,phone,address,insurance_type,insurance_no,control_number) VALUES (?,?,?,?,?,?,?,?,?,?)');
      $sexV=$sex===''?null:$sex; $dobV=$dob===''?null:$dob; $phV=$ph===''?null:$ph; $addrV=$addr===''?null:$addr; $insNoV=$insNo===''?null:$insNo; $controlNoV=$controlNo===''?null:$controlNo;
      $s->bind_param('ssssssssss',$pno,$fn,$ln,$sexV,$dobV,$phV,$addrV,$ins,$insNoV,$controlNoV); $s->execute();
      $nid=(int)$conn->insert_id;
      audit($conn,(int)$u['id'],'PATIENT_CREATE','patient',(string)$nid);
      respond(['ok'=>true,'id'=>$nid,'patient_no'=>$pno],201);
    }
}

if (preg_match('#^patients/(\d+)$#', $path, $m)) {
  $pid=(int)$m[1];
  if ($method==='GET') {
    require_roles(ALL_ROLES);
    $s=$conn->prepare('SELECT * FROM patients WHERE id=? LIMIT 1'); $s->bind_param('i',$pid); $s->execute();
    $p=$s->get_result()->fetch_assoc();
    if(!$p) respond_error('Not found',404);
    respond(['ok'=>true,'patient'=>$p]);
  }
  if ($method==='PATCH') {
    $u=require_roles(['admin', 'receptionist']);
    $b=get_body(); $fields=[]; $types=''; $vals=[];
    foreach(['first_name','last_name','sex','date_of_birth','phone','address','insurance_no','control_number'] as $f) {
      if(array_key_exists($f,$b)) { $fields[]="$f=?"; $types.='s'; $vals[]=clean($b[$f]); }
    }
    if(array_key_exists('insurance_type',$b)) {
      $ins=clean($b['insurance_type']);
      if (strtolower($ins) === 'none' || strtolower($ins) === 'cash' || $ins === '') {
        $ins = 'None';
      }
      $fields[]='insurance_type=?'; $types.='s'; $vals[]=$ins;
    }
    if(!$fields) respond_error('No fields',422);
    $sql='UPDATE patients SET '.implode(',',$fields).' WHERE id=?'; $types.='i'; $vals[]=$pid;
    $s=$conn->prepare($sql); $s->bind_param($types,...$vals); $s->execute();
    respond(['ok'=>true]);
  }
  if ($method === 'DELETE') {
    $u = require_roles(['admin', 'receptionist']);
    $conn->begin_transaction();
    try {
      // Delete from all related tables to ensure full removal
      $conn->query("DELETE FROM queue WHERE patient_id = $pid");
      $conn->query("DELETE FROM lab_results WHERE lab_order_id IN (SELECT id FROM lab_orders WHERE patient_id = $pid)");
      $conn->query("DELETE FROM lab_orders WHERE patient_id = $pid");
      $conn->query("DELETE FROM prescriptions WHERE patient_id = $pid");
      $conn->query("DELETE FROM bill_items WHERE bill_id IN (SELECT id FROM bills WHERE patient_id = $pid)");
      $conn->query("DELETE FROM payments WHERE patient_id = $pid");
      $conn->query("DELETE FROM bills WHERE patient_id = $pid");
      $conn->query("DELETE FROM visits WHERE patient_id = $pid");

      $s = $conn->prepare('DELETE FROM patients WHERE id = ? LIMIT 1');
      $s->bind_param('i', $pid);
      $s->execute();

      audit($conn, (int)$u['id'], 'PATIENT_DELETE_CASCADE', 'patient', (string)$pid);
      $conn->commit();
      respond(['ok' => true, 'message' => 'Patient and all related records deleted successfully']);
    } catch (Exception $e) {
      $conn->rollback();
      respond_error('Failed to delete patient: ' . $e->getMessage(), 500);
    }
  }
}

// ========== QUEUE ==========
if ($path === 'queue') {
  if ($method === 'GET') {
    $u = require_login();
    $dept = clean($_GET['department'] ?? '');
    $status = clean($_GET['status'] ?? '');
    $q = clean($_GET['q'] ?? '');
    $sql = 'SELECT q.*, p.patient_no, p.first_name, p.last_name, p.insurance_type FROM queue q JOIN patients p ON p.id=q.patient_id WHERE 1=1';
    $params=[]; $types='';
    if ($dept) { $sql.=' AND q.department=?'; $types.='s'; $params[]=$dept; }
    if ($status) { $sql.=' AND q.status=?'; $types.='s'; $params[]=$status; }
    if ($q !== '') {
      $sql .= ' AND (p.first_name LIKE ? OR p.last_name LIKE ? OR p.patient_no LIKE ?)';
      $types .= 'sss';
      $l = "%$q%"; $params[] = $l; $params[] = $l; $params[] = $l;
    }
    $sql .= ' ORDER BY FIELD(q.priority,"emergency","urgent","normal"), q.queue_number ASC';
    $s=$conn->prepare($sql);
    if($types) $s->bind_param($types,...$params);
    $s->execute(); $r=$s->get_result();
    $rows=[]; while($row=$r->fetch_assoc()) $rows[]=$row;
    respond(['ok'=>true,'queue'=>$rows]);
  }
  if ($method === 'POST') {
    $u = require_roles(['admin','receptionist','clinical']);
    $b = get_body();
    $patId=(int)($b['patient_id']??0); $dept=clean($b['department']??'reception');
    $priority=clean($b['priority']??'normal'); $notes=clean($b['notes']??'');
    $visitId = !empty($b['visit_id']) ? (int)$b['visit_id'] : null;
    if(!$patId) respond_error('patient_id required',422);

    // Auto queue number
    $today = date('Y-m-d');
    $qr=$conn->prepare("SELECT COALESCE(MAX(queue_number),0)+1 AS next_num FROM queue WHERE DATE(created_at)=?");
    $qr->bind_param('s',$today); $qr->execute(); $qnum=(int)$qr->get_result()->fetch_assoc()['next_num'];

    $notesV=$notes===''?null:$notes; $uid=(int)$u['id'];
    $st='waiting';
    if ($visitId) {
      $s=$conn->prepare('INSERT INTO queue (patient_id,visit_id,department,status,priority,queue_number,notes,created_by_user_id) VALUES (?,?,?,?,?,?,?,?)');
      $s->bind_param('iisssisi', $patId,$visitId,$dept,$st,$priority,$qnum,$notesV,$uid);
    } else {
      $s=$conn->prepare('INSERT INTO queue (patient_id,department,status,priority,queue_number,notes,created_by_user_id) VALUES (?,?,?,?,?,?,?)');
      $s->bind_param('isssisi', $patId,$dept,$st,$priority,$qnum,$notesV,$uid);
    }
    $s->execute();
    $nid=(int)$conn->insert_id;
    audit($conn,$uid,'QUEUE_ADD','queue',(string)$nid);
    respond(['ok'=>true,'id'=>$nid,'queue_number'=>$qnum],201);
  }
}

if (preg_match('#^queue/(\d+)$#', $path, $m)) {
  $qid=(int)$m[1];
  if ($method==='PATCH') {
    $u=require_login();
    $b=get_body(); $fields=[]; $types=''; $vals=[];
    foreach(['status','department','notes','priority'] as $f) {
      if(array_key_exists($f,$b)) { $fields[]="$f=?"; $types.='s'; $vals[]=clean($b[$f]); }
    }
    // Handle visit_id separately as integer
    if(array_key_exists('visit_id',$b) && $b['visit_id']) { $fields[]="visit_id=?"; $types.='i'; $vals[]=(int)$b['visit_id']; }
    if(!$fields) respond_error('No fields',422);
    $sql='UPDATE queue SET '.implode(',',$fields).' WHERE id=?'; $types.='i'; $vals[]=$qid;
    $s=$conn->prepare($sql); $s->bind_param($types,...$vals); $s->execute();
    audit($conn,(int)$u['id'],'QUEUE_UPDATE','queue',(string)$qid);
    respond(['ok'=>true]);
  }
}

// ========== VISITS ==========
if ($path === 'visits') {
  if ($method === 'GET') {
    require_roles(ALL_ROLES);
    $patId = !empty($_GET['patient_id']) ? (int)$_GET['patient_id'] : null;
    if ($patId) {
      $s=$conn->prepare('SELECT v.*,u.full_name AS created_by_name FROM visits v LEFT JOIN users u ON u.id=v.created_by_user_id WHERE v.patient_id=? ORDER BY v.visit_date DESC');
      $s->bind_param('i',$patId); $s->execute(); $r=$s->get_result();
    } else {
      $r=$conn->query('SELECT v.*,u.full_name AS created_by_name,p.patient_no,p.first_name,p.last_name FROM visits v LEFT JOIN users u ON u.id=v.created_by_user_id LEFT JOIN patients p ON p.id=v.patient_id ORDER BY v.visit_date DESC LIMIT 100');
    }
    $rows=[]; while($row=$r->fetch_assoc()) $rows[]=$row;
    respond(['ok'=>true,'visits'=>$rows]);
  }
  if ($method === 'POST') {
    $u=require_roles(['admin','clinical','receptionist']);
    $b=get_body();
    $patId=(int)($b['patient_id']??0); $vd=clean($b['visit_date']??date('Y-m-d H:i:s'));
    $reason=clean($b['reason_for_visit']??''); $notes=clean($b['clinical_notes']??''); $diag=clean($b['diagnosis']??'');
    if(!$patId) respond_error('patient_id required',422);
    
    $vFields = ['weight_kg','height_cm','temperature_c','bp_systolic','bp_diastolic','pulse_rate','respiratory_rate','spo2','triage_notes'];
    $vData = []; foreach($vFields as $f) $vData[$f] = isset($b[$f]) && $b[$f]!=='' ? $b[$f] : null;

    $s=$conn->prepare('INSERT INTO visits (patient_id,visit_date,reason_for_visit,clinical_notes,diagnosis,created_by_user_id,weight_kg,height_cm,temperature_c,bp_systolic,bp_diastolic,pulse_rate,respiratory_rate,spo2,triage_notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $s->bind_param('issssidddiiiiis',$patId,$vd,$reason,$notes,$diag,$u['id'],$vData['weight_kg'],$vData['height_cm'],$vData['temperature_c'],$vData['bp_systolic'],$vData['bp_diastolic'],$vData['pulse_rate'],$vData['respiratory_rate'],$vData['spo2'],$vData['triage_notes']);
    $s->execute();
    $nid=(int)$conn->insert_id;
    audit($conn,(int)$u['id'],'VISIT_CREATE','visit',(string)$nid);
    respond(['ok'=>true,'id'=>$nid],201);
  }
}

if (preg_match('#^visits/(\d+)$#', $path, $m)) {
  $vid=(int)$m[1];
  if ($method==='GET') {
    require_roles(ALL_ROLES);
    $s=$conn->prepare('SELECT v.*,u.full_name AS created_by_name FROM visits v LEFT JOIN users u ON u.id=v.created_by_user_id WHERE v.id=? LIMIT 1');
    $s->bind_param('i',$vid); $s->execute();
    $v=$s->get_result()->fetch_assoc();
    if(!$v) respond_error('Not found',404);
    respond(['ok'=>true,'visit'=>$v]);
  }
  if ($method==='PATCH') {
    $u=require_roles(['admin','clinical','receptionist']);
    $b=get_body(); $fields=[]; $types=''; $vals=[];
    $updatable = ['reason_for_visit','clinical_notes','diagnosis','weight_kg','height_cm','temperature_c','bp_systolic','bp_diastolic','pulse_rate','respiratory_rate','spo2','triage_notes'];
    foreach($updatable as $f) {
      if(array_key_exists($f,$b)) { $fields[]="$f=?"; $types.= (in_array($f, ['weight_kg','height_cm','temperature_c']) ? 'd' : (is_int($b[$f])?'i':'s')); $vals[]= $b[$f]==='' ? null : $b[$f]; }
    }
    if(!$fields) respond_error('No fields',422);
    $sql='UPDATE visits SET '.implode(',',$fields).' WHERE id=?'; $types.='i'; $vals[]=$vid;
    $s=$conn->prepare($sql); $s->bind_param($types,...$vals); $s->execute();
    audit($conn,(int)$u['id'],'VISIT_UPDATE','visit',(string)$vid);
    respond(['ok'=>true]);
  }
}

// ========== PRESCRIPTIONS ==========
if ($path === 'prescriptions') {
  if ($method === 'GET') {
    $u=require_roles(['admin','clinical','pharmacy']);
    $visitId = !empty($_GET['visit_id']) ? (int)$_GET['visit_id'] : null;
    $status = clean($_GET['status'] ?? '');
    $sql='SELECT pr.*,p.first_name,p.last_name,p.patient_no,p.insurance_type,u.full_name AS prescribed_by_name FROM prescriptions pr JOIN patients p ON p.id=pr.patient_id LEFT JOIN users u ON u.id=pr.prescribed_by WHERE 1=1';
    $params=[]; $types='';
    if($visitId) { $sql.=' AND pr.visit_id=?'; $types.='i'; $params[]=$visitId; }
    if($status) { $sql.=' AND pr.status=?'; $types.='s'; $params[]=$status; }
    $sql.=' ORDER BY pr.created_at DESC';
    $s=$conn->prepare($sql); if($types) $s->bind_param($types,...$params);
    $s->execute(); $r=$s->get_result();
    $rows=[]; while($row=$r->fetch_assoc()) $rows[]=$row;
    respond(['ok'=>true,'prescriptions'=>$rows]);
  }
  if ($method === 'POST') {
    $u=require_roles(['admin','clinical']);
    $b=get_body();
    $vid=(int)($b['visit_id']??0); $patId=(int)($b['patient_id']??0);
    $drug=clean($b['drug_name']??''); $dosage=clean($b['dosage']??'');
    $freq=clean($b['frequency']??''); $dur=clean($b['duration']??'');
    $qty=(int)($b['quantity']??1); $instr=clean($b['instructions']??'');
    if(!$vid||!$patId||$drug==='') respond_error('visit_id, patient_id, drug_name required',422);
    $uid=(int)$u['id'];
    $s=$conn->prepare('INSERT INTO prescriptions (visit_id,patient_id,drug_name,dosage,frequency,duration,quantity,instructions,prescribed_by) VALUES (?,?,?,?,?,?,?,?,?)');
    $dosV=$dosage===''?null:$dosage; $freqV=$freq===''?null:$freq; $durV=$dur===''?null:$dur; $instrV=$instr===''?null:$instr;
    $s->bind_param('iissssisi', $vid,$patId,$drug,$dosV,$freqV,$durV,$qty,$instrV,$uid);
    $s->execute();
    respond(['ok'=>true,'id'=>(int)$conn->insert_id],201);
  }
}

if (preg_match('#^prescriptions/(\d+)/dispense$#', $path, $m) && $method==='POST') {
  $prid=(int)$m[1];
  $u=require_roles(['admin','pharmacy']);
  // Check if prescription exists and is pending
  $s=$conn->prepare('SELECT pr.*,p.insurance_type FROM prescriptions pr JOIN patients p ON p.id=pr.patient_id WHERE pr.id=? LIMIT 1');
  $s->bind_param('i',$prid); $s->execute();
  $pr=$s->get_result()->fetch_assoc();
  if(!$pr) respond_error('Prescription not found',404);
  if($pr['status']==='dispensed') respond_error('Already dispensed',400);

  // Check payment for uninsured
  $insLower = strtolower($pr['insurance_type'] ?? 'none');
  if($insLower === 'none' || $insLower === 'cash') {
    $ck=$conn->prepare('SELECT b.status FROM bills b WHERE b.visit_id=? AND b.status IN ("paid","waived") LIMIT 1');
    $ck->bind_param('i',$pr['visit_id']); $ck->execute();
    if(!$ck->get_result()->fetch_assoc()) {
      respond_error('Payment required before dispensing for uninsured patients',403);
    }
  }

  $uid=(int)$u['id']; $now=date('Y-m-d H:i:s');
  $s=$conn->prepare('UPDATE prescriptions SET status="dispensed",dispensed_by=?,dispensed_at=? WHERE id=?');
  $s->bind_param('isi',$uid,$now,$prid); $s->execute();

  // Reduce stock
  $s=$conn->prepare('UPDATE drug_stock SET quantity_in_stock = GREATEST(0, quantity_in_stock - ?) WHERE drug_name=? LIMIT 1');
  $qty=(int)$pr['quantity'];
  $s->bind_param('is',$qty,$pr['drug_name']); $s->execute();

  audit($conn,$uid,'PRESCRIPTION_DISPENSE','prescription',(string)$prid);
  respond(['ok'=>true]);
}

// Bulk dispense all pending prescriptions for a patient
if ($path === 'prescriptions/dispense-all' && $method === 'POST') {
  $u = require_roles(['admin', 'pharmacy']);
  $b = get_body();
  $patId = (int)($b['patient_id'] ?? 0);
  $queueId = !empty($b['queue_id']) ? (int)$b['queue_id'] : null;
  if (!$patId) respond_error('patient_id required', 422);

  // 1. Get all pending prescriptions and check insurance
  $s = $conn->prepare('SELECT pr.*, p.insurance_type, p.first_name, p.last_name FROM prescriptions pr JOIN patients p ON p.id = pr.patient_id WHERE pr.patient_id = ? AND pr.status = "pending"');
  $s->bind_param('i', $patId);
  $s->execute();
  $result = $s->get_result();
  $prescriptions = [];
  $visitIds = [];
  $insuranceType = 'None';
  while ($row = $result->fetch_assoc()) {
    $prescriptions[] = $row;
    $visitIds[] = (int)$row['visit_id'];
    $insuranceType = $row['insurance_type'];
  }
  if (empty($prescriptions)) respond_error('No pending prescriptions found', 404);
  $visitId = $visitIds[0];

  // 2. Logic Check: Insurance vs Cash
  $insLower = strtolower($insuranceType ?? 'none');
  $isInsured = ($insLower !== 'none' && $insLower !== 'cash' && $insLower !== '');
  if (!$isInsured) {
    // Must be paid or waived
    $ck = $conn->prepare('SELECT status FROM bills WHERE visit_id = ? AND (status = "paid" OR status = "waived") LIMIT 1');
    $ck->bind_param('i', $visitId);
    $ck->execute();
    if (!$ck->get_result()->fetch_assoc()) {
      respond_error('Payment required before dispensing for cash patients. Please settle the bill first.', 403);
    }
  }

  // 3. Stock & Expiry Validation
  $errors = [];
  $validatedStock = [];
  foreach ($prescriptions as $pr) {
    $ds = $conn->prepare('SELECT id, quantity_in_stock, expiry_date FROM drug_stock WHERE drug_name = ? LIMIT 1');
    $ds->bind_param('s', $pr['drug_name']);
    $ds->execute();
    $drug = $ds->get_result()->fetch_assoc();

    if (!$drug) {
      $errors[] = "Drug '{$pr['drug_name']}' not found in inventory.";
      continue;
    }

    if ($drug['quantity_in_stock'] < $pr['quantity']) {
      $errors[] = "Insufficient stock for '{$pr['drug_name']}'. In stock: {$drug['quantity_in_stock']}, Required: {$pr['quantity']}.";
    }

    if ($drug['expiry_date'] && strtotime($drug['expiry_date']) < time()) {
      $errors[] = "Drug '{$pr['drug_name']}' is expired (Expiry: {$drug['expiry_date']}). Cannot dispense.";
    }
    
    $validatedStock[] = [
      'id' => (int)$pr['id'],
      'drug_name' => $pr['drug_name'],
      'qty' => (int)$pr['quantity']
    ];
  }

  if (!empty($errors)) {
    respond(['ok' => false, 'error' => 'Dispensing blocked', 'details' => $errors], 400);
  }

  // 4. Perform Dispensing
  $uid = (int)$u['id'];
  $now = date('Y-m-d H:i:s');
  $conn->begin_transaction();
  try {
    foreach ($validatedStock as $item) {
      // Update prescription
      $up = $conn->prepare('UPDATE prescriptions SET status = "dispensed", dispensed_by = ?, dispensed_at = ? WHERE id = ?');
      $up->bind_param('isi', $uid, $now, $item['id']);
      $up->execute();

      // Reduce stock
      $st = $conn->prepare('UPDATE drug_stock SET quantity_in_stock = quantity_in_stock - ? WHERE drug_name = ? LIMIT 1');
      $st->bind_param('is', $item['qty'], $item['drug_name']);
      $st->execute();

      audit($conn, $uid, 'PRESCRIPTION_DISPENSE', 'prescription', (string)$item['id']);
    }

    // Update queue
    if ($queueId) {
      $sq = $conn->prepare('UPDATE queue SET status = "completed" WHERE id = ?');
      $sq->bind_param('i', $queueId);
      $sq->execute();
    }

    $conn->commit();
    respond(['ok' => true, 'message' => 'Successfully dispensed ' . count($validatedStock) . ' medications.']);
  } catch (Exception $e) {
    $conn->rollback();
    respond_error('Database error during dispensing: ' . $e->getMessage(), 500);
  }
}

// ========== LAB ORDERS ==========
if ($path === 'lab-orders') {
  if ($method === 'GET') {
    $u=require_roles(['admin','clinical','lab']);
    $status=clean($_GET['status']??'');
    $q=clean($_GET['q']??'');
    $visitId=!empty($_GET['visit_id'])?(int)$_GET['visit_id']:null;
    $sql='SELECT lo.*,p.patient_no,p.first_name,p.last_name,u.full_name AS ordered_by_name,v.clinical_notes,v.diagnosis FROM lab_orders lo JOIN patients p ON p.id=lo.patient_id LEFT JOIN users u ON u.id=lo.ordered_by LEFT JOIN visits v ON v.id=lo.visit_id WHERE 1=1';
    $params=[]; $types='';
    if($status) { $sql.=' AND lo.status=?'; $types.='s'; $params[]=$status; }
    if($visitId) { $sql.=' AND lo.visit_id=?'; $types.='i'; $params[]=$visitId; }
    if($q !== '') {
      $sql .= ' AND (p.first_name LIKE ? OR p.last_name LIKE ? OR p.patient_no LIKE ?)';
      $types .= 'sss';
      $l = "%$q%"; $params[] = $l; $params[] = $l; $params[] = $l;
    }
    $sql.=' ORDER BY lo.created_at DESC';
    $s=$conn->prepare($sql); if($types) $s->bind_param($types,...$params);
    $s->execute(); $r=$s->get_result();
    $rows=[]; while($row=$r->fetch_assoc()) $rows[]=$row;
    
    // Fetch results for these orders
    if (count($rows) > 0) {
      $orderIds = array_column($rows, 'id');
      $in = str_repeat('?,', count($orderIds) - 1) . '?';
      $sql_res = "SELECT * FROM lab_results WHERE lab_order_id IN ($in)";
      $s_res = $conn->prepare($sql_res);
      $types_res = str_repeat('i', count($orderIds));
      $s_res->bind_param($types_res, ...$orderIds);
      $s_res->execute();
      $r_res = $s_res->get_result();
      $results = []; while($row_res=$r_res->fetch_assoc()) $results[$row_res['lab_order_id']] = $row_res;
      foreach ($rows as &$row) {
        $row['result'] = $results[$row['id']] ?? null;
      }
    }
    
    respond(['ok'=>true,'lab_orders'=>$rows]);
  }
  if ($method === 'POST') {
    $u=require_roles(['admin','clinical']);
    $b=get_body();
    $vid=(int)($b['visit_id']??0); $patId=(int)($b['patient_id']??0);
    $test=clean($b['test_name']??''); $info=clean($b['clinical_info']??'');
    if(!$vid||!$patId||$test==='') respond_error('visit_id, patient_id, test_name required',422);
    $uid=(int)$u['id']; $infoV=$info===''?null:$info;
    $s=$conn->prepare('INSERT INTO lab_orders (visit_id,patient_id,test_name,clinical_info,ordered_by) VALUES (?,?,?,?,?)');
    $s->bind_param('iissi',$vid,$patId,$test,$infoV,$uid); 
    if(!$s->execute()) {
        respond_error('SQL Error: ' . $conn->error, 500);
    }
    respond(['ok'=>true,'id'=>(int)$conn->insert_id],201);
  }
}

if (preg_match('#^lab-orders/(\d+)$#', $path, $m)) {
  $loid=(int)$m[1];
  if ($method==='PATCH') {
    $u=require_roles(['admin','lab']);
    $b=get_body();
    $st=clean($b['status']??'');
    if($st) {
      $s=$conn->prepare('UPDATE lab_orders SET status=? WHERE id=?');
      $s->bind_param('si',$st,$loid); $s->execute();
    }
    respond(['ok'=>true]);
  }
}

// ========== LAB RESULTS ==========
if ($path === 'lab-results' && $method === 'POST') {
  $u=require_roles(['admin','lab']);
  $b=get_body();
  $orderId=(int)($b['lab_order_id']??0);
  $text=clean($b['result_text']??''); $val=clean($b['result_value']??'');
  $ref=clean($b['reference_range']??''); $abn=(int)($b['is_abnormal']??0);
  if(!$orderId) respond_error('lab_order_id required',422);
  $uid=(int)$u['id'];
  $textV=$text===''?null:$text; $valV=$val===''?null:$val; $refV=$ref===''?null:$ref;
  $s=$conn->prepare('INSERT INTO lab_results (lab_order_id,result_text,result_value,reference_range,is_abnormal,entered_by) VALUES (?,?,?,?,?,?)');
  $s->bind_param('isssii',$orderId,$textV,$valV,$refV,$abn,$uid); $s->execute();
  // Mark order completed
  $conn->query("UPDATE lab_orders SET status='completed' WHERE id=$orderId");

  // Check if all lab orders for this visit are completed
  $lo_info = $conn->query("SELECT visit_id, patient_id FROM lab_orders WHERE id=$orderId")->fetch_assoc();
  if ($lo_info) {
    $vid = (int)$lo_info['visit_id'];
    $pid = (int)$lo_info['patient_id'];
    $pending_orders = $conn->query("SELECT id FROM lab_orders WHERE visit_id=$vid AND status='pending'")->fetch_assoc();
    
    // If no pending orders, complete lab queue and create clinical queue
    if (!$pending_orders) {
      $conn->query("UPDATE queue SET status='completed' WHERE visit_id=$vid AND department='lab' AND status IN ('waiting','in_progress')");
      
      // Auto queue number
      $today = date('Y-m-d');
      $qr=$conn->prepare("SELECT COALESCE(MAX(queue_number),0)+1 AS next_num FROM queue WHERE DATE(created_at)=?");
      $qr->bind_param('s',$today); $qr->execute(); $qnum=(int)$qr->get_result()->fetch_assoc()['next_num'];
      
      $notes = 'Lab results ready';
      $s=$conn->prepare("INSERT INTO queue (patient_id,visit_id,department,status,priority,queue_number,notes) VALUES (?,?,'clinical','waiting','urgent',?,?)");
      $s->bind_param('iiis', $pid, $vid, $qnum, $notes);
      $s->execute();
    }
  }

  audit($conn,$uid,'LAB_RESULT_ENTER','lab_result',(string)$conn->insert_id);
  respond(['ok'=>true,'id'=>(int)$conn->insert_id],201);
}

if (preg_match('#^lab-orders/(\d+)/results$#', $path, $m) && $method==='GET') {
  require_roles(['admin','clinical','lab']);
  $loid=(int)$m[1];
  $s=$conn->prepare('SELECT lr.*,u.full_name AS entered_by_name FROM lab_results lr LEFT JOIN users u ON u.id=lr.entered_by WHERE lr.lab_order_id=? ORDER BY lr.created_at DESC');
  $s->bind_param('i',$loid); $s->execute();
  $rows=[]; while($row=$s->get_result()->fetch_assoc()) $rows[]=$row;
  respond(['ok'=>true,'results'=>$rows]);
}

// ========== DRUG STOCK ==========
if ($path === 'drug-stock') {
  if ($method === 'GET') {
    require_roles(['admin','pharmacy','clinical']);
    $r=$conn->query('SELECT * FROM drug_stock ORDER BY drug_name ASC');
    $rows=[]; while($row=$r->fetch_assoc()) $rows[]=$row;
    respond(['ok'=>true,'drugs'=>$rows]);
  }
  if ($method === 'POST') {
    $u=require_roles(['admin','pharmacy']);
    $b=get_body();
    $s=$conn->prepare('INSERT INTO drug_stock (drug_name,generic_name,category,unit,quantity_in_stock,reorder_level,unit_price,expiry_date,batch_number,supplier) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $dn=clean($b['drug_name']??''); $gn=clean($b['generic_name']??''); $cat=clean($b['category']??'');
    $un=clean($b['unit']??'tablet'); $qty=(int)($b['quantity_in_stock']??0); $rl=(int)($b['reorder_level']??10);
    $pr=(float)($b['unit_price']??0); $ex=clean($b['expiry_date']??''); $bn=clean($b['batch_number']??'');
    $sup=clean($b['supplier']??'');
    if($dn==='') respond_error('drug_name required',422);
    $gnV=$gn===''?null:$gn; $catV=$cat===''?null:$cat; $exV=$ex===''?null:$ex; $bnV=$bn===''?null:$bn; $supV=$sup===''?null:$sup;
    $s->bind_param('ssssiidsss',$dn,$gnV,$catV,$un,$qty,$rl,$pr,$exV,$bnV,$supV); $s->execute();
    respond(['ok'=>true,'id'=>(int)$conn->insert_id],201);
  }
}

if (preg_match('#^drug-stock/(\d+)$#', $path, $m) && $method==='PATCH') {
  $did=(int)$m[1];
  $u=require_roles(['admin','pharmacy']);
  $b=get_body(); $fields=[]; $types=''; $vals=[];
  foreach(['drug_name','generic_name','category','unit','batch_number','supplier'] as $f) {
    if(array_key_exists($f,$b)) { $fields[]="$f=?"; $types.='s'; $vals[]=clean($b[$f]); }
  }
  foreach(['quantity_in_stock','reorder_level'] as $f) {
    if(array_key_exists($f,$b)) { $fields[]="$f=?"; $types.='i'; $vals[]=(int)$b[$f]; }
  }
  if(array_key_exists('unit_price',$b)) { $fields[]='unit_price=?'; $types.='d'; $vals[]=(float)$b['unit_price']; }
  if(array_key_exists('expiry_date',$b)) { $fields[]='expiry_date=?'; $types.='s'; $vals[]=clean($b['expiry_date']); }
  if(!$fields) respond_error('No fields',422);
    $sql='UPDATE drug_stock SET '.implode(',',$fields).' WHERE id=?'; $types.='i'; $vals[]=$did;
    $s=$conn->prepare($sql); $s->bind_param($types,...$vals); $s->execute();
    respond(['ok'=>true]);
}

// ========== SERVICES ==========
if ($path === 'services') {
  if ($method === 'GET') {
    require_roles(ALL_ROLES);
    $r=$conn->query('SELECT * FROM services ORDER BY name ASC');
    $rows=[]; while($row=$r->fetch_assoc()) $rows[]=$row;
    respond(['ok'=>true,'services'=>$rows]);
  }
  if ($method === 'POST') {
    $u=require_roles(['admin','cashier']);
    $b=get_body();
    $name=clean($b['name']??''); $cat=clean($b['category']??'other');
    $price=(float)($b['price']??0); $desc=clean($b['description']??'');
    if($name==='') respond_error('name required',422);
    $s=$conn->prepare('INSERT INTO services (name,category,price,description) VALUES (?,?,?,?)');
    $s->bind_param('ssds',$name,$cat,$price,$desc); $s->execute();
    respond(['ok'=>true,'id'=>(int)$conn->insert_id],201);
  }
}

if (preg_match('#^services/(\d+)$#', $path, $m)) {
  $sid = (int)$m[1];
  if ($method === 'PATCH') {
    $u=require_roles(['admin','cashier']);
    $b=get_body(); $fields=[]; $types=''; $vals=[];
    foreach(['name','category','description'] as $f) {
      if(array_key_exists($f,$b)) { $fields[]="$f=?"; $types.='s'; $vals[]=clean($b[$f]); }
    }
    if(array_key_exists('price',$b)) { $fields[]='price=?'; $types.='d'; $vals[]=(float)$b['price']; }
    if(!$fields) respond_error('No fields',422);
    $sql='UPDATE services SET '.implode(',',$fields).' WHERE id=?'; $types.='i'; $vals[]=$sid;
    $s=$conn->prepare($sql); $s->bind_param($types,...$vals); $s->execute();
    respond(['ok'=>true]);
  }
  if ($method === 'DELETE') {
    $u=require_roles(['admin']);
    $s=$conn->prepare('DELETE FROM services WHERE id=?');
    $s->bind_param('i',$sid); $s->execute();
    respond(['ok'=>true]);
  }
}

// ========== BILLING ==========
if ($path === 'bills') {
  if ($method === 'GET') {
    $u=require_roles(['admin','cashier']);
    $status=clean($_GET['status']??'');
    $q=clean($_GET['q']??'');
    $sql='SELECT b.*,p.patient_no,p.first_name,p.last_name,p.insurance_type FROM bills b JOIN patients p ON p.id=b.patient_id WHERE 1=1';
    $params=[]; $types='';
    $pid=!empty($_GET['patient_id'])?(int)$_GET['patient_id']:null;
    $vid=!empty($_GET['visit_id'])?(int)$_GET['visit_id']:null;
    if($status) { $sql.=' AND b.status=?'; $types.='s'; $params[]=$status; }
    if($pid) { $sql.=' AND b.patient_id=?'; $types.='i'; $params[]=$pid; }
    if($vid) { $sql.=' AND b.visit_id=?'; $types.='i'; $params[]=$vid; }
    if($q !== '') {
      $sql .= ' AND (p.first_name LIKE ? OR p.last_name LIKE ? OR p.patient_no LIKE ?)';
      $types .= 'sss';
      $l = "%$q%"; $params[] = $l; $params[] = $l; $params[] = $l;
    }
    $sql.=' ORDER BY b.created_at DESC';
    $s=$conn->prepare($sql); if($types) $s->bind_param($types,...$params);
    $s->execute(); $r=$s->get_result();
    $rows=[]; while($row=$r->fetch_assoc()) $rows[]=$row;
    respond(['ok'=>true,'bills'=>$rows]);
  }
  if ($method === 'POST') {
    $u=require_roles(['admin','cashier','clinical']);
    $b=get_body();
    $patId=(int)($b['patient_id']??0); $visitId=!empty($b['visit_id'])?(int)$b['visit_id']:null;
    $total=(float)($b['total_amount']??0);
    if(!$patId) respond_error('patient_id required',422);
    $uid=(int)$u['id']; $balance=$total;
    if($visitId) {
      $s=$conn->prepare('INSERT INTO bills (patient_id,visit_id,total_amount,balance,created_by) VALUES (?,?,?,?,?)');
      $s->bind_param('iiddi',$patId,$visitId,$total,$balance,$uid);
    } else {
      $s=$conn->prepare('INSERT INTO bills (patient_id,total_amount,balance,created_by) VALUES (?,?,?,?)');
      $s->bind_param('iddi',$patId,$total,$balance,$uid);
    }
    $s->execute();
    $billId=(int)$conn->insert_id;

    // Add bill items if provided
    if(!empty($b['items']) && is_array($b['items'])) {
      foreach($b['items'] as $item) {
        $desc=clean($item['description']??''); $type=clean($item['item_type']??'other');
        $amt=(float)($item['amount']??0); $qty=(int)($item['quantity']??1);
        if($desc!=='') {
          $si=$conn->prepare('INSERT INTO bill_items (bill_id,description,item_type,amount,quantity) VALUES (?,?,?,?,?)');
          $si->bind_param('issdi',$billId,$desc,$type,$amt,$qty); $si->execute();
        }
      }
    }
    audit($conn,$uid,'BILL_CREATE','bill',(string)$billId);
    respond(['ok'=>true,'id'=>$billId],201);
  }
}

if (preg_match('#^bills/(\d+)$#', $path, $m) && $method==='GET') {
  require_roles(['admin','cashier']);
  $billId=(int)$m[1];
  $s=$conn->prepare('SELECT b.*, p.first_name, p.last_name, p.patient_no, p.insurance_type FROM bills b JOIN patients p ON p.id=b.patient_id WHERE b.id=? LIMIT 1');
  $s->bind_param('i',$billId); $s->execute();
  $bill=$s->get_result()->fetch_assoc();
  if(!$bill) respond_error('Bill not found',404);
  
  $si=$conn->prepare('SELECT * FROM bill_items WHERE bill_id=? ORDER BY id ASC');
  $si->bind_param('i',$billId); $si->execute();
  $items=[]; $ri=$si->get_result(); while($row=$ri->fetch_assoc()) $items[]=$row;
  $bill['items']=$items;
  
  respond(['ok'=>true,'bill'=>$bill]);
}

if (preg_match('#^bills/(\d+)/items$#', $path, $m) && $method==='GET') {
  require_roles(['admin','cashier']);
  $billId=(int)$m[1];
  $s=$conn->prepare('SELECT * FROM bill_items WHERE bill_id=? ORDER BY id');
  $s->bind_param('i',$billId); $s->execute();
  $rows=[]; while($row=$s->get_result()->fetch_assoc()) $rows[]=$row;
  respond(['ok'=>true,'items'=>$rows]);
}

// ========== PAYMENTS ==========
if ($path === 'payments' && $method === 'POST') {
  $u=require_roles(['admin','cashier']);
  $b=get_body();
  $billId=(int)($b['bill_id']??0); $patId=(int)($b['patient_id']??0);
  $amt=(float)($b['amount']??0); $pm=clean($b['payment_method']??'cash');
  $ref=clean($b['reference_no']??'');
  if(!$billId||!$patId||$amt<=0) respond_error('bill_id, patient_id, amount required',422);
  $uid=(int)$u['id']; $refV=$ref===''?null:$ref;
  $s=$conn->prepare('INSERT INTO payments (bill_id,patient_id,amount,payment_method,reference_no,received_by) VALUES (?,?,?,?,?,?)');
  $s->bind_param('iidssi',$billId,$patId,$amt,$pm,$refV,$uid); $s->execute();

  // Update bill
  $conn->query("UPDATE bills SET paid_amount = paid_amount + $amt, balance = total_amount - (paid_amount + $amt), status = IF(total_amount <= paid_amount + $amt, 'paid', 'partial') WHERE id = $billId");

  audit($conn,$uid,'PAYMENT_RECEIVE','payment',(string)$conn->insert_id);
  respond(['ok'=>true,'id'=>(int)$conn->insert_id],201);
}

if ($path === 'payments' && $method === 'GET') {
  $u=require_roles(['admin','cashier']);
  $billId=!empty($_GET['bill_id'])?(int)$_GET['bill_id']:null;
  if($billId) {
    $s=$conn->prepare('SELECT py.*,u.full_name AS received_by_name FROM payments py LEFT JOIN users u ON u.id=py.received_by WHERE py.bill_id=? ORDER BY py.created_at DESC');
    $s->bind_param('i',$billId); $s->execute(); $r=$s->get_result();
  } else {
    $r=$conn->query('SELECT py.*,u.full_name AS received_by_name,p.first_name,p.last_name FROM payments py LEFT JOIN users u ON u.id=py.received_by LEFT JOIN patients p ON p.id=py.patient_id ORDER BY py.created_at DESC LIMIT 100');
  }
  $rows=[]; while($row=$r->fetch_assoc()) $rows[]=$row;
  respond(['ok'=>true,'payments'=>$rows]);
}

// ========== DOCTORS / ACTIVE ==========
if ($path === 'doctors/active' && $method === 'GET') {
  require_roles(['admin','receptionist','clinical']);
  // Get all clinical role users with their current queue assignments
  $sql = "
    SELECT u.id, u.full_name, u.email, u.phone, u.status,
      (SELECT COUNT(*) FROM queue q WHERE q.department='clinical' AND q.status IN ('waiting','in_progress') AND DATE(q.created_at)=CURDATE()) AS queue_count,
      (SELECT COUNT(*) FROM visits v WHERE v.created_by_user_id=u.id AND DATE(v.visit_date)=CURDATE()) AS today_visits
    FROM users u
    WHERE u.role='clinical' AND u.status='active'
    ORDER BY u.full_name ASC
  ";
  $r = $conn->query($sql);
  $doctors = [];
  while ($row = $r->fetch_assoc()) {
    // Get current patient in queue for each doctor
    $row['queue_count'] = (int)$row['queue_count'];
    $row['today_visits'] = (int)$row['today_visits'];
    $doctors[] = $row;
  }

  // Get patients currently waiting for clinical department
  $qr = $conn->query("
    SELECT q.id AS queue_id, q.patient_id, q.status, q.priority, q.queue_number, q.visit_id, q.created_at,
      p.patient_no, p.first_name, p.last_name, p.sex, p.insurance_type
    FROM queue q
    JOIN patients p ON p.id=q.patient_id
    WHERE q.department='clinical' AND q.status IN ('waiting','in_progress') AND DATE(q.created_at)=CURDATE()
    ORDER BY FIELD(q.priority,'emergency','urgent','normal'), q.queue_number ASC
  ");
  $waiting = [];
  while ($row = $qr->fetch_assoc()) $waiting[] = $row;

  respond(['ok'=>true,'doctors'=>$doctors,'waiting_patients'=>$waiting]);
}

// ========== REPORTS / DASHBOARD SUMMARY ==========
if ($path === 'reports/summary' && $method === 'GET') {
  require_roles(ALL_ROLES);
  $today = date('Y-m-d');

  $tp = $conn->query('SELECT COUNT(*) AS c FROM patients')->fetch_assoc()['c'];
  $wq = $conn->query("SELECT COUNT(*) AS c FROM queue WHERE status IN ('waiting','in_progress') AND DATE(created_at)='$today'")->fetch_assoc()['c'];
  $rev = $conn->query("SELECT COALESCE(SUM(amount),0) AS c FROM payments WHERE DATE(created_at)='$today'")->fetch_assoc()['c'];
  $exp = $conn->query("SELECT COUNT(*) AS c FROM drug_stock WHERE expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND quantity_in_stock > 0")->fetch_assoc()['c'];
  $tv = $conn->query("SELECT COUNT(*) AS c FROM visits WHERE DATE(visit_date)='$today'")->fetch_assoc()['c'];
  $pendLab = $conn->query("SELECT COUNT(*) AS c FROM lab_orders WHERE status='pending'")->fetch_assoc()['c'];
  $pendPresc = $conn->query("SELECT COUNT(*) AS c FROM prescriptions WHERE status='pending'")->fetch_assoc()['c'];
  $pendBills = $conn->query("SELECT COUNT(*) AS c FROM bills WHERE status IN ('pending','partial')")->fetch_assoc()['c'];
  $totalDoctors = $conn->query("SELECT COUNT(*) AS c FROM users WHERE role='clinical' AND status='active'")->fetch_assoc()['c'];

  respond(['ok'=>true,'total_patients'=>(int)$tp,'waiting_count'=>(int)$wq,'today_revenue'=>$rev,
    'expiring_drugs'=>(int)$exp,'today_visits'=>(int)$tv,'pending_lab'=>(int)$pendLab,
    'pending_prescriptions'=>(int)$pendPresc,'pending_bills'=>(int)$pendBills,'total_doctors'=>(int)$totalDoctors]);
}

if ($path === 'reports/trends' && $method === 'GET') {
  require_roles(ALL_ROLES);
  // Return daily visit counts for the past 7 days
  $r = $conn->query("
    SELECT DATE(visit_date) AS visit_day, COUNT(*) AS visit_count
    FROM visits
    WHERE visit_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY DATE(visit_date)
    ORDER BY visit_day ASC
  ");
  $rows = [];
  while ($row = $r->fetch_assoc()) $rows[] = $row;

  // Fill in missing days with 0
  $days = [];
  for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $count = 0;
    foreach ($rows as $row) {
      if ($row['visit_day'] === $d) { $count = (int)$row['visit_count']; break; }
    }
    $days[] = ['date' => $d, 'label' => date('D', strtotime($d)), 'count' => $count];
  }
  respond(['ok' => true, 'trends' => $days]);
}

if ($path === 'reports/visits' && $method === 'GET') {
  require_roles(['admin']);
  $from=clean($_GET['from']??''); $to=clean($_GET['to']??'');
  if($from===''||$to==='') respond_error('from/to required',422);
  $s=$conn->prepare('SELECT v.id,v.visit_date,v.reason_for_visit,p.patient_no,p.first_name,p.last_name FROM visits v JOIN patients p ON p.id=v.patient_id WHERE v.visit_date BETWEEN ? AND ? ORDER BY v.visit_date DESC');
  $fd=$from.' 00:00:00'; $td=$to.' 23:59:59';
  $s->bind_param('ss',$fd,$td); $s->execute(); $r=$s->get_result();
  $rows=[]; while($row=$r->fetch_assoc()) $rows[]=$row;
  $cnt=$conn->prepare('SELECT COUNT(*) AS tv, COUNT(DISTINCT patient_id) AS up FROM visits WHERE visit_date BETWEEN ? AND ?');
  $cnt->bind_param('ss',$fd,$td); $cnt->execute(); $sum=$cnt->get_result()->fetch_assoc();
  respond(['ok'=>true,'summary'=>['total_visits'=>(int)$sum['tv'],'unique_patients'=>(int)$sum['up']],'rows'=>$rows]);
}

if ($path === 'auth/profile' && $method === 'PATCH') {
  $u = require_login();
  $b = get_body();
  $uid = (int)$u['id'];
  $fields = []; $types = ''; $vals = [];
  
  if (!empty($b['full_name'])) { $fields[] = 'full_name=?'; $types .= 's'; $vals[] = clean($b['full_name']); }
  if (!empty($b['email'])) { $fields[] = 'email=?'; $types .= 's'; $vals[] = clean($b['email']); }
  if (isset($b['phone'])) { $fields[] = 'phone=?'; $types .= 's'; $vals[] = clean($b['phone']); }
  if (isset($b['avatar_url'])) { $fields[] = 'avatar_url=?'; $types .= 's'; $vals[] = clean($b['avatar_url']); }
  if (!empty($b['password'])) {
    if (strlen($b['password']) < 6) respond_error('Password must be at least 6 characters', 400);
    $fields[] = 'password_hash=?'; $types .= 's'; $vals[] = password_hash($b['password'], PASSWORD_DEFAULT);
  }

  if (!$fields) respond_error('No changes provided', 400);
  
  $sql = 'UPDATE users SET ' . implode(',', $fields) . ' WHERE id=?';
  $types .= 'i'; $vals[] = $uid;
  
  $s = $conn->prepare($sql);
  $s->bind_param($types, ...$vals);
  if ($s->execute()) {
    audit($conn, $uid, 'PROFILE_UPDATE', 'user', (string)$uid);
    respond(['ok' => true]);
  } else {
    if ($conn->errno === 1062) respond_error('Email already in use', 409);
    respond_error('Update failed: ' . $conn->error);
  }
}

if ($path === 'audit' && $method === 'GET') {
  require_roles(['admin']);
  $r=$conn->query('SELECT a.*,u.full_name FROM audit_log a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.created_at DESC LIMIT 50');
  $rows=[]; while($row=$r->fetch_assoc()) $rows[]=$row;
  respond(['ok'=>true,'data'=>$rows]);
}

// ========== FILE UPLOAD ==========
if ($path === 'upload' && $method === 'POST') {
  require_login();
  if (empty($_FILES['file'])) respond_error('No file uploaded', 400);
  
  $file = $_FILES['file'];
  $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
  if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) respond_error('Invalid image type', 400);
  if ($file['size'] > 2 * 1024 * 1024) respond_error('File too large (max 2MB)', 400);

  $newName = bin2hex(random_bytes(16)) . '.' . $ext;
  $target = __DIR__ . '/../uploads/' . $newName;

  if (!move_uploaded_file($file['tmp_name'], $target)) respond_error('Upload failed');
  
  respond(['ok' => true, 'url' => 'backend/uploads/' . $newName]);
}

// ========== CLINIC SETTINGS ==========
if ($path === 'settings') {
  if ($method === 'GET') {
    require_roles(ALL_ROLES);
    $s = $conn->query('SELECT * FROM clinic_settings WHERE id = 1 LIMIT 1');
    $row = $s->fetch_assoc();
    respond(['ok' => true, 'settings' => $row]);
  }
  if ($method === 'POST' || $method === 'PATCH') {
    $u = require_roles(['admin']);
    $b = get_body();
    $name = clean($b['clinic_name'] ?? '');
    $tagline = clean($b['clinic_tagline'] ?? '');
    $phone = clean($b['phone'] ?? '');
    $email = clean($b['email'] ?? '');
    $addr = clean($b['address'] ?? '');
    $footer = clean($b['footer_text'] ?? '');
    $logo = clean($b['logo_url'] ?? '');
    
    if(!$name) respond_error('Clinic name required', 422);

    $s = $conn->prepare('UPDATE clinic_settings SET clinic_name=?, clinic_tagline=?, phone=?, email=?, address=?, footer_text=?, logo_url=? WHERE id=1');
    $s->bind_param('sssssss', $name, $tagline, $phone, $email, $addr, $footer, $logo);
    $s->execute();
    
    audit($conn, (int)$u['id'], 'SETTINGS_UPDATE', 'settings', '1');
    respond(['ok' => true]);
  }
}


  not_found();
} catch (Throwable $e) {
  respond_error('Server error', 500, ['exception' => $e->getMessage()]);
}
