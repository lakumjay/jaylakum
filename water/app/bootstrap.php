<?php
declare(strict_types=1);

/**
 * Core helpers. Pages use only these, the services in services.php and PDO
 * through q(), rows(), row() and val(). Signatures are fixed by CONTRACT.md.
 */

date_default_timezone_set('Asia/Kolkata');

require_once dirname(__DIR__) . '/config.php';

/** Module slug => Gujarati label. Capsules use the stock module. */
const MODULES = [
    'dashboard' => 'ડેશબોર્ડ',
    'orders' => 'ઓર્ડર',
    'recurring' => 'નિયમિત ઓર્ડર',
    'customers' => 'ગ્રાહકો',
    'delivery' => 'ડિલિવરી',
    'stock' => 'પાણી અને જાર સ્ટોક',
    'retail' => 'છૂટક બોટલ વેચાણ',
    'bills' => 'બિલ',
    'payments' => 'ચુકવણી',
    'udhar' => 'ઉધાર',
    'expenses' => 'ખર્ચ',
    'vehicles' => 'રિક્ષા / વાહન',
    'profit' => 'નફો અને નુકસાન',
    'reports' => 'અહેવાલ',
    'staff' => 'સ્ટાફ અને ભાગીદાર',
    'reminders' => 'રિમાઇન્ડર',
    'settings' => 'સેટિંગ્સ',
];

// ---------------------------------------------------------------- session

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    session_name('water_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
} elseif (session_status() === PHP_SESSION_NONE) {
    // CLI tests still need $_SESSION to behave.
    session_start();
}

/** Call after a successful password check. Prevents session fixation. */
function login_user(int $userId): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    $_SESSION['user_id'] = $userId;
    unset($_SESSION['_csrf']);
    $GLOBALS['_current_user_cache'] = null;
    $GLOBALS['_permission_cache'] = null;
}

function logout_user(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $p['path'] ?: '/',
                'secure' => is_https(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        session_destroy();
    }
    $GLOBALS['_current_user_cache'] = null;
    $GLOBALS['_permission_cache'] = null;
}

// ---------------------------------------------------------------- database

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = water_config();
    if ($c === null) {
        throw new RuntimeException('ડેટાબેઝની સેટિંગ હજી થઈ નથી. સર્વર પર config.local.php બનાવો.');
    }
    $dsn = 'mysql:host=' . $c['db_host'] . ';dbname=' . $c['db_name'] . ';charset=' . $c['db_charset'];
    $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+05:30'");
    return $pdo;
}

function q(string $sql, array $p = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute(array_values($p));
    return $st;
}

function rows(string $sql, array $p = []): array
{
    return q($sql, $p)->fetchAll();
}

function row(string $sql, array $p = []): ?array
{
    $r = q($sql, $p)->fetch();
    return $r === false ? null : $r;
}

function val(string $sql, array $p = []): mixed
{
    $v = q($sql, $p)->fetchColumn();
    return $v === false ? null : $v;
}

/** Table and column names only ever come from our own code, never input. */
function _ident(string $name): string
{
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
        throw new InvalidArgumentException('Bad identifier: ' . $name);
    }
    return '`' . $name . '`';
}

function insert(string $table, array $data): int
{
    if ($data === []) {
        throw new InvalidArgumentException('insert needs data');
    }
    $cols = array_keys($data);
    $sql = 'INSERT INTO ' . _ident($table)
        . ' (' . implode(', ', array_map('_ident', $cols)) . ') VALUES ('
        . implode(', ', array_fill(0, count($cols), '?')) . ')';
    q($sql, array_values($data));
    return (int)db()->lastInsertId();
}

function update_row(string $table, int $id, array $data): void
{
    if ($data === []) {
        return;
    }
    $sets = [];
    foreach (array_keys($data) as $col) {
        $sets[] = _ident($col) . ' = ?';
    }
    $params = array_values($data);
    $params[] = $id;
    q('UPDATE ' . _ident($table) . ' SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
}

function soft_delete(string $table, int $id): void
{
    q('UPDATE ' . _ident($table) . ' SET deleted_at = NOW() WHERE id = ?', [$id]);
}

/**
 * Runs $fn in a transaction. If one is already open the callback simply
 * joins it, so services can call each other without nesting errors and the
 * outermost caller still owns commit and rollback.
 */
function with_transaction(callable $fn): mixed
{
    if (db()->inTransaction()) {
        return $fn();
    }
    db()->beginTransaction();
    try {
        $result = $fn();
        db()->commit();
        return $result;
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $e;
    }
}

// ---------------------------------------------------------------- output

function e(mixed $s): string
{
    return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Indian grouping: 1234567 becomes 12,34,567. */
function _indian(string $intPart): string
{
    $sign = '';
    if (str_starts_with($intPart, '-')) {
        $sign = '-';
        $intPart = substr($intPart, 1);
    }
    $intPart = ltrim($intPart, '0');
    if ($intPart === '') {
        return '0';
    }
    if (strlen($intPart) <= 3) {
        return $sign . $intPart;
    }
    $last3 = substr($intPart, -3);
    $rest = substr($intPart, 0, -3);
    $parts = [];
    while (strlen($rest) > 2) {
        array_unshift($parts, substr($rest, -2));
        $rest = substr($rest, 0, -2);
    }
    array_unshift($parts, $rest);
    return $sign . implode(',', $parts) . ',' . $last3;
}

function num(mixed $n, int $d = 0): string
{
    $fixed = number_format((float)($n ?? 0), $d, '.', '');
    [$int, $frac] = array_pad(explode('.', $fixed, 2), 2, '');
    $out = _indian($int);
    if ($d > 0) {
        $out .= '.' . str_pad($frac, $d, '0');
    }
    return $out;
}

function money(mixed $n): string
{
    $v = (float)($n ?? 0);
    $symbol = '₹';
    try {
        $symbol = setting('currency', '₹') ?: '₹';
    } catch (Throwable) {
        $symbol = '₹';
    }
    return ($v < 0 ? '-' : '') . $symbol . ' ' . num(abs($v), 2);
}

function today(): string
{
    return date('Y-m-d');
}

function in_date(?string $d): string
{
    if ($d === null || trim($d) === '' || str_starts_with($d, '0000')) {
        return '-';
    }
    $t = strtotime($d);
    return $t === false ? '-' : date('d/m/Y', $t);
}

// ---------------------------------------------------------------- settings

function setting(string $k, string $default = ''): string
{
    if (!isset($GLOBALS['_settings_cache'])) {
        $GLOBALS['_settings_cache'] = [];
        foreach (rows('SELECT skey, svalue FROM settings') as $r) {
            $GLOBALS['_settings_cache'][(string)$r['skey']] = (string)($r['svalue'] ?? '');
        }
    }
    return $GLOBALS['_settings_cache'][$k] ?? $default;
}

function set_setting(string $k, string $v): void
{
    q(
        'INSERT INTO settings (skey, svalue) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)',
        [$k, $v]
    );
    if (isset($GLOBALS['_settings_cache'])) {
        $GLOBALS['_settings_cache'][$k] = $v;
    }
}

// ---------------------------------------------------------------- auth

function current_user(): ?array
{
    $id = (int)($_SESSION['user_id'] ?? 0);
    if ($id <= 0) {
        return null;
    }
    $cache = $GLOBALS['_current_user_cache'] ?? null;
    if (is_array($cache) && (int)($cache['_for_id'] ?? 0) === $id) {
        return $cache['_user'];
    }
    $user = row(
        'SELECT u.id, u.name, u.username, u.role_id, r.slug AS role_slug,
                r.name_gu AS role_name, u.phone, u.active, u.last_login_at
           FROM users u JOIN roles r ON r.id = u.role_id
          WHERE u.id = ? AND u.active = 1 AND u.deleted_at IS NULL',
        [$id]
    );
    if ($user !== null) {
        $user['id'] = (int)$user['id'];
        $user['role_id'] = (int)$user['role_id'];
    }
    $GLOBALS['_current_user_cache'] = ['_for_id' => $id, '_user' => $user];
    return $user;
}

/** Every permission string in the system, module ones first. */
function all_permissions(): array
{
    $list = [];
    foreach (array_keys(MODULES) as $module) {
        foreach (['view', 'add', 'edit', 'delete'] as $action) {
            $list[] = $module . '.' . $action;
        }
    }
    foreach (['discount.give', 'entries.old_edit', 'payments.reverse', 'expenses.approve', 'backup.manage'] as $extra) {
        $list[] = $extra;
    }
    return $list;
}

function can(string $perm): bool
{
    $user = current_user();
    if ($user === null) {
        return false;
    }
    if (($user['role_slug'] ?? '') === 'partner') {
        return true; // Partners always hold every permission.
    }
    $roleId = (int)$user['role_id'];
    $cache = $GLOBALS['_permission_cache'] ?? null;
    if (!is_array($cache) || (int)($cache['_role'] ?? 0) !== $roleId) {
        $set = [];
        foreach (rows('SELECT permission FROM role_permissions WHERE role_id = ?', [$roleId]) as $r) {
            $set[(string)$r['permission']] = true;
        }
        $cache = ['_role' => $roleId, '_set' => $set];
        $GLOBALS['_permission_cache'] = $cache;
    }
    return !empty($cache['_set'][$perm]);
}

function require_can(string $perm): void
{
    if (can($perm)) {
        return;
    }
    http_response_code(403);
    $title = 'પરવાનગી નથી';
    $body = '<div class="card"><h1>' . e($title) . '</h1>'
        . '<p class="muted">આ ભાગ જોવાની કે આ કામ કરવાની પરવાનગી તમારા ખાતામાં નથી. ભાગીદારને કહો.</p>'
        . '<p class="mt"><a class="btn btn-primary" href="' . e(url('dashboard')) . '">ડેશબોર્ડ પર જાઓ</a></p></div>';
    if (function_exists('layout_start') && current_user() !== null && getp('fragment') !== '1') {
        layout_start($title, '');
        echo $body;
        layout_end();
    } else {
        echo '<!doctype html><html lang="gu"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . e($title) . '</title><link rel="stylesheet" href="assets/style.css"></head><body>'
            . $body . '</body></html>';
    }
    exit;
}

// ---------------------------------------------------------------- csrf, flash

function csrf_token(): string
{
    if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function check_csrf(): void
{
    $sent = (string)($_POST['_csrf'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        exit('<!doctype html><html lang="gu"><head><meta charset="utf-8"><title>ફરી પ્રયત્ન કરો</title></head><body>'
            . '<p>ફોર્મ જૂનું થઈ ગયું છે. પાનું ફરી ખોલીને પ્રયત્ન કરો.</p>'
            . '<p><a href="index.php">ડેશબોર્ડ</a></p></body></html>');
    }
}

function flash(string $msg, string $type = 'ok'): void
{
    $_SESSION['flashes'][] = ['msg' => $msg, 'type' => $type];
}

/** @return list<array{msg:string,type:string}> */
function take_flashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return is_array($flashes) ? $flashes : [];
}

// ---------------------------------------------------------------- routing, input

function url(string $page, array $params = []): string
{
    unset($params['page']);
    $params = array_filter($params, static fn($v) => $v !== null && $v !== '');
    $query = array_merge(['page' => $page], $params);
    return 'index.php?' . http_build_query($query);
}

function redirect(string $page, array $params = []): never
{
    header('Location: ' . url($page, $params));
    exit;
}

function post(string $k, string $d = ''): string
{
    $v = $_POST[$k] ?? $d;
    return is_scalar($v) ? trim((string)$v) : $d;
}

function getp(string $k, string $d = ''): string
{
    $v = $_GET[$k] ?? $d;
    return is_scalar($v) ? trim((string)$v) : $d;
}

/** Nullable int from a form value. Empty and 0 both mean none. */
function null_int(mixed $v): ?int
{
    if ($v === null || $v === '' || (int)$v === 0) {
        return null;
    }
    return (int)$v;
}

function null_str(mixed $v): ?string
{
    $s = trim((string)($v ?? ''));
    return $s === '' ? null : $s;
}

// ---------------------------------------------------------------- audit, live

function audit(string $module, string $action, string $ref = '', mixed $old = null, mixed $new = null): void
{
    $encode = static fn(mixed $v): ?string => $v === null
        ? null
        : (string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $user = null;
    try {
        $user = current_user();
    } catch (Throwable) {
        $user = null;
    }
    insert('activity_log', [
        'user_id' => $user['id'] ?? null,
        'module' => $module,
        'action' => $action,
        'ref' => $ref === '' ? null : $ref,
        'old_json' => $encode($old),
        'new_json' => $encode($new),
        'ip' => isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : null,
    ]);
}

/** Live update version. Every audited change moves it forward. */
function live_version(): int
{
    return (int)(val('SELECT COALESCE(MAX(id), 0) FROM activity_log') ?? 0);
}

// ---------------------------------------------------------------- pagination

/** @return array{page:int,per:int,offset:int,pages:int,total:int} */
function paginate(int $total, int $per = 25): array
{
    $per = max(1, $per);
    $pages = max(1, (int)ceil($total / $per));
    $page = max(1, min($pages, (int)getp('p', '1')));
    return [
        'page' => $page,
        'per' => $per,
        'offset' => ($page - 1) * $per,
        'pages' => $pages,
        'total' => $total,
    ];
}

function pager_html(array $pg, string $page, array $params = []): string
{
    if (($pg['pages'] ?? 1) <= 1) {
        return '';
    }
    $current = (int)$pg['page'];
    $pages = (int)$pg['pages'];
    $link = static function (int $n, string $label, bool $active = false, bool $disabled = false) use ($page, $params): string {
        if ($disabled) {
            return '<span class="pager-item is-disabled">' . e($label) . '</span>';
        }
        return '<a class="pager-item' . ($active ? ' is-active' : '') . '" href="'
            . e(url($page, array_merge($params, ['p' => $n]))) . '">' . e($label) . '</a>';
    };
    $html = '<nav class="pager no-print" aria-label="પાના">';
    $html .= $link(max(1, $current - 1), 'પાછળ', false, $current <= 1);
    $from = max(1, $current - 2);
    $to = min($pages, $current + 2);
    if ($from > 1) {
        $html .= $link(1, '1') . '<span class="pager-gap">…</span>';
    }
    for ($n = $from; $n <= $to; $n++) {
        $html .= $link($n, (string)$n, $n === $current);
    }
    if ($to < $pages) {
        $html .= '<span class="pager-gap">…</span>' . $link($pages, (string)$pages);
    }
    $html .= $link(min($pages, $current + 1), 'આગળ', false, $current >= $pages);
    return $html . '</nav>';
}

function options(array $rows, string $valueKey, string $labelKey, mixed $selected = null): string
{
    $html = '';
    foreach ($rows as $r) {
        $value = $r[$valueKey] ?? '';
        $html .= '<option value="' . e($value) . '"'
            . ((string)$value === (string)($selected ?? '') && $selected !== null && $selected !== '' ? ' selected' : '')
            . '>' . e($r[$labelKey] ?? '') . '</option>';
    }
    return $html;
}

// ---------------------------------------------------------------- uploads

/**
 * Validates an uploaded image or PDF by real mime type, stores it under a
 * random name and returns the relative path. Null when no file was sent.
 */
function upload_file(string $field, string $subdir): ?string
{
    if (empty($_FILES[$field]) || !is_array($_FILES[$field])) {
        return null;
    }
    $file = $_FILES[$field];
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE || (string)($file['name'] ?? '') === '') {
        return null;
    }
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('ફાઈલ અપલોડ થઈ શકી નથી. ફરી પ્રયત્ન કરો.');
    }
    if ((int)($file['size'] ?? 0) > 8 * 1024 * 1024) {
        throw new RuntimeException('ફાઈલ 8 MB કરતા મોટી છે. નાની ફાઈલ મૂકો.');
    }
    $tmp = (string)$file['tmp_name'];
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'application/pdf' => 'pdf',
    ];
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('ફક્ત ફોટો અથવા PDF ફાઈલ ચાલશે.');
    }
    $subdir = trim(preg_replace('/[^A-Za-z0-9_-]/', '', $subdir) ?? '', '-_') ?: 'files';
    $root = dirname(__DIR__) . '/uploads';
    $dir = $root . '/' . $subdir;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('અપલોડ ફોલ્ડર બની શક્યું નથી.');
    }
    // Belt and braces on top of the main .htaccess: code never runs here.
    if (!is_file($root . '/.htaccess')) {
        file_put_contents($root . '/.htaccess', "Options -Indexes -ExecCGI\n<FilesMatch \"\\.(php[0-9]?|phtml|phar|cgi|pl|py|sh)$\">\n    Require all denied\n</FilesMatch>\n");
    }
    $name = date('Ymd') . '-' . bin2hex(random_bytes(10)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($tmp, $dir . '/' . $name)) {
        throw new RuntimeException('ફાઈલ સચવાઈ શકી નથી.');
    }
    chmod($dir . '/' . $name, 0644);
    return 'uploads/' . $subdir . '/' . $name;
}

require_once __DIR__ . '/services.php';
require_once __DIR__ . '/layout.php';
