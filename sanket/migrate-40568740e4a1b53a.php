<?php
// One-time, token-protected migration. Deleted immediately after use.
require __DIR__ . '/app/bootstrap.php';
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok'=>false]); exit; }
if (!hash_equals('ad27903e54fb3ee7fd0fe5dd7a8a7fb6c09a0fc9c7665e4f54a8c9a1f046e81d', hash('sha256', (string)($_POST['token'] ?? '')))) { http_response_code(403); echo json_encode(['ok'=>false]); exit; }
$pass = (string)($_POST['password'] ?? '');
if (strlen($pass) < 8) { http_response_code(400); echo json_encode(['ok'=>false,'error'=>'short']); exit; }
$rows = q("SELECT u.id FROM users u JOIN tenants t ON t.id=u.tenant_id WHERE t.code='sanket' AND u.login_id='admin' AND u.deleted_at IS NULL AND t.deleted_at IS NULL");
if (count($rows) !== 1) { http_response_code(409); echo json_encode(['ok'=>false,'rows'=>count($rows)]); exit; }
$n = execSql('UPDATE users SET password_hash=?, failed_attempts=0, locked_until=NULL WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $rows[0]['id']]);
echo json_encode(['ok'=>true,'updated'=>$n]);
