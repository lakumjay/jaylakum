<?php
// Sanket SaaS - bootstrap: DB, session, auth, permissions, helpers.
// Every query in the app must filter by tenant_id (except platform tables).
declare(strict_types=1);
require_once __DIR__ . '/../config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (DB_DRIVER === 'sqlite') {
        $pdo = new PDO('sqlite:' . DB_SQLITE_PATH);
    } else {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function money(float $n): string { return 'Rs ' . number_format($n, 2); }
function ddmmyyyy(?string $d): string { return $d ? date('d-m-Y', strtotime($d)) : '-'; }

function flash(string $type, string $msg): void { $_SESSION['flash'] = ['type' => $type, 'msg' => $msg]; }
function getFlash(): ?array { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }

function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrfField(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function checkCsrf(): void {
    if (($_POST['csrf'] ?? '') !== ($_SESSION['csrf'] ?? '')) {
        http_response_code(403); die('Invalid CSRF token. Please go back and try again.');
    }
}

function currentUser(): ?array {
    if (empty($_SESSION['user_id'])) return null;
    $st = db()->prepare('SELECT u.*, r.slug AS role_slug, r.name AS role_name, t.name AS tenant_name, t.code AS tenant_code
        FROM users u LEFT JOIN roles r ON r.id = u.role_id LEFT JOIN tenants t ON t.id = u.tenant_id
        WHERE u.id = ? AND u.deleted_at IS NULL');
    $st->execute([$_SESSION['user_id']]);
    return $st->fetch() ?: null;
}
function tenantId(): ?int {
    $u = currentUser();
    return $u ? (int)$u['tenant_id'] : null;
}
function isSuperAdmin(): bool {
    $u = currentUser();
    return $u && $u['role_slug'] === 'super-admin';
}
// Tenant scope: super admin sees platform tables only when tenant_id is NULL;
// normal users always see only their own tenant rows.
function tenantWhere(string $alias = ''): array {
    $u = currentUser();
    if (isSuperAdmin()) return ['1=1', []]; // platform pages filter separately
    $p = $alias ? $alias . '.tenant_id' : 'tenant_id';
    return [$p . ' = ?', [$u ? (int)$u['tenant_id'] : 0]];
}

function userPermissions(): array {
    static $perms = null;
    if ($perms !== null) return $perms;
    $perms = [];
    $u = currentUser();
    if (!$u) return $perms;
    if ($u['role_slug'] === 'super-admin') {
        $st = db()->query('SELECT name FROM permissions WHERE deleted_at IS NULL');
        $perms = array_column($st->fetchAll(), 'name');
        return $perms;
    }
    $st = db()->prepare('SELECT p.name FROM role_permissions rp
        JOIN permissions p ON p.id = rp.permission_id
        WHERE rp.role_id = ? AND rp.deleted_at IS NULL AND p.deleted_at IS NULL');
    $st->execute([$u['role_id']]);
    $perms = array_column($st->fetchAll(), 'name');
    // extra roles from user_roles
    $st = db()->prepare('SELECT p.name FROM user_roles ur
        JOIN role_permissions rp ON rp.role_id = ur.role_id
        JOIN permissions p ON p.id = rp.permission_id
        WHERE ur.user_id = ? AND ur.deleted_at IS NULL');
    $st->execute([$u['id']]);
    $perms = array_unique(array_merge($perms, array_column($st->fetchAll(), 'name')));
    return $perms;
}
function can(string $perm): bool {
    $u = currentUser();
    if (!$u) return false;
    if ($u['role_slug'] === 'super-admin') return true;
    return in_array($perm, userPermissions(), true);
}
function requirePerm(string $perm): void {
    if (!can($perm)) { http_response_code(403); die('Access denied: you do not have permission (' . e($perm) . ').'); }
}
function requireLogin(): void {
    if (!currentUser()) { header('Location: ?page=login'); exit; }
}

function logActivity(string $action, ?string $module = null, ?int $recordId = null, ?string $details = null): void {
    $u = currentUser();
    $st = db()->prepare('INSERT INTO activity_logs (tenant_id, user_id, action, module, record_id, details, ip_address, created_by)
        VALUES (?,?,?,?,?,?,?,?)');
    $st->execute([$u['tenant_id'] ?? null, $u['id'] ?? null, $action, $module, $recordId, $details,
        $_SERVER['REMOTE_ADDR'] ?? null, $u['id'] ?? null]);
}

function notify(int $tenantId, ?int $userId, ?int $studentId, string $title, string $message, ?string $event = null): void {
    // WhatsApp-style parent notification LOG. No real SMS is sent yet.
    $u = currentUser();
    $st = db()->prepare('INSERT INTO notifications (tenant_id, user_id, student_id, channel, title, message, event_type, created_by)
        VALUES (?,?,?,?,?,?,?,?)');
    $st->execute([$tenantId, $userId, $studentId, 'whatsapp', $title, $message, $event, $u['id'] ?? null]);
}

// ---- generic list helpers ----
function q(string $sql, array $params = []): array {
    $st = db()->prepare($sql); $st->execute($params); return $st->fetchAll();
}
function q1(string $sql, array $params = []): ?array {
    $st = db()->prepare($sql); $st->execute($params); $r = $st->fetch(); return $r ?: null;
}
function execSql(string $sql, array $params = []): int {
    $st = db()->prepare($sql); $st->execute($params); return $st->rowCount();
}
function options(string $table, string $labelCol = 'name', string $where = '', array $params = []): array {
    [$tw, $tp] = tenantWhere();
    $sql = "SELECT id, $labelCol AS label FROM $table WHERE deleted_at IS NULL AND $tw";
    if ($where) $sql .= " AND ($where)";
    $sql .= " ORDER BY $labelCol";
    return q($sql, array_merge($tp, $params));
}
function selectOptions(array $rows, $selected = null, string $placeholder = '-- Select --'): string {
    $h = '<option value="">' . e($placeholder) . '</option>';
    foreach ($rows as $r) {
        $sel = ((string)$r['id'] === (string)$selected) ? ' selected' : '';
        $h .= '<option value="' . e((string)$r['id']) . '"' . $sel . '>' . e($r['label']) . '</option>';
    }
    return $h;
}
function validateUpload(array $file, array $allowed = UPLOAD_ALLOWED, int $maxMb = UPLOAD_MAX_MB): ?string {
    if (empty($file['name']) || $file['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK) return 'Upload failed.';
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) return 'File type not allowed. Allowed: ' . implode(', ', $allowed);
    if ($file['size'] > $maxMb * 1024 * 1024) return 'File is larger than ' . $maxMb . ' MB.';
    $dest = UPLOAD_DIR . '/' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
    if (!move_uploaded_file($file['tmp_name'], $dest)) return 'Could not save uploaded file.';
    return basename($dest);
}
function nextAdmissionNo(int $tenantId): string {
    $n = (int)(q1('SELECT COUNT(*) c FROM students WHERE tenant_id = ? AND deleted_at IS NULL', [$tenantId])['c'] ?? 0) + 1;
    return 'SCT-' . date('Y') . '-' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
}
function nextStaffCode(int $tenantId): string {
    $n = (int)(q1('SELECT COUNT(*) c FROM staff WHERE tenant_id = ? AND deleted_at IS NULL', [$tenantId])['c'] ?? 0) + 1;
    return 'STF-' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
}
function nextReceiptNo(int $tenantId): string {
    $n = (int)(q1('SELECT COUNT(*) c FROM payments WHERE tenant_id = ? AND deleted_at IS NULL', [$tenantId])['c'] ?? 0) + 1;
    return 'RCP-' . date('Ymd') . '-' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
}
function gradeFor(?float $marks, ?float $total, int $tenantId): ?string {
    if ($marks === null || $total === null || $total <= 0) return null;
    $pct = $marks / $total * 100;
    $g = q1('SELECT grade FROM grades WHERE tenant_id = ? AND ? BETWEEN min_marks AND max_marks AND deleted_at IS NULL', [$tenantId, $pct]);
    return $g['grade'] ?? null;
}
// Custom fields for a module (active, ordered)
function customFields(string $module): array {
    [$tw, $tp] = tenantWhere();
    return q("SELECT * FROM custom_fields WHERE module = ? AND is_active = 1 AND deleted_at IS NULL AND $tw ORDER BY sort_order, id", array_merge([$module], $tp));
}
function renderCustomFields(string $module, array $values = []): string {
    $h = '';
    foreach (customFields($module) as $f) {
        $v = $values[$f['id']] ?? $f['default_value'] ?? '';
        $req = $f['is_required'] ? ' required' : '';
        $label = e($f['label']) . ($f['is_required'] ? ' *' : '');
        $name = 'cf[' . (int)$f['id'] . ']';
        $h .= '<div class="field"><label>' . $label . '</label>';
        switch ($f['field_type']) {
            case 'textarea': $h .= '<textarea name="' . $name . '"' . $req . '>' . e((string)$v) . '</textarea>'; break;
            case 'select': case 'radio':
                $opts = array_filter(array_map('trim', explode(',', (string)($f['options'] ?? ''))));
                $h .= '<select name="' . $name . '"' . $req . '><option value="">-- Select --</option>';
                foreach ($opts as $o) $h .= '<option' . ($o === $v ? ' selected' : '') . '>' . e($o) . '</option>';
                $h .= '</select>'; break;
            case 'number': $h .= '<input type="number" step="any" name="' . $name . '" value="' . e((string)$v) . '"' . $req . '>'; break;
            case 'date': $h .= '<input type="date" name="' . $name . '" value="' . e((string)$v) . '"' . $req . '>'; break;
            case 'email': $h .= '<input type="email" name="' . $name . '" value="' . e((string)$v) . '"' . $req . '>'; break;
            default: $h .= '<input type="text" name="' . $name . '" value="' . e((string)$v) . '"' . $req . '>';
        }
        $h .= '</div>';
    }
    return $h;
}
function saveCustomValues(string $entityType, int $entityId, string $module): void {
    $tid = tenantId();
    foreach (customFields($module) as $f) {
        $v = $_POST['cf'][$f['id']] ?? null;
        if ($v === null || $v === '') continue;
        if ($f['is_unique']) {
            $dup = q1('SELECT id FROM custom_field_values WHERE field_id = ? AND value = ? AND entity_id <> ? AND deleted_at IS NULL', [$f['id'], $v, $entityId]);
            if ($dup) throw new Exception('Custom field "' . $f['label'] . '" must be unique.');
        }
        execSql('INSERT INTO custom_field_values (tenant_id, entity_type, entity_id, field_id, value, created_by)
            VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [$tid, $entityType, $entityId, $f['id'], (string)$v, currentUser()['id'] ?? null]);
    }
}
function customValues(string $entityType, int $entityId): array {
    $rows = q('SELECT field_id, value FROM custom_field_values WHERE entity_type = ? AND entity_id = ? AND deleted_at IS NULL', [$entityType, $entityId]);
    $out = []; foreach ($rows as $r) $out[$r['field_id']] = $r['value'];
    return $out;
}
