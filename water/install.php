<?php
declare(strict_types=1);

/**
 * One time installer. Creates the tables, seeds only the editable defaults
 * in CONTRACT.md, creates Partner 1 from the form, then writes install.lock
 * and refuses to run again. No dummy customers, orders or amounts, and no
 * password is ever hardcoded or printed.
 */

require_once __DIR__ . '/app/bootstrap.php';

$lock = __DIR__ . '/install.lock';

function install_page(string $body): never
{
    echo '<!doctype html><html lang="gu"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>પહેલી ગોઠવણી</title>'
        . '<link rel="preconnect" href="https://fonts.googleapis.com">'
        . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Gujarati:wght@400;500;600;700;800&display=swap" rel="stylesheet">'
        . '<link rel="stylesheet" href="assets/style.css"></head>'
        . '<body class="app-body"><main class="app-main auth-main" id="app-main">' . $body
        . '</main><script src="assets/app.js" defer></script></body></html>';
    exit;
}

if (is_file($lock)) {
    install_page('<div class="card"><h1>ગોઠવણી થઈ ગઈ છે</h1>'
        . '<p class="muted">આ સિસ્ટમ પહેલેથી ગોઠવાયેલી છે, એટલે ઇન્સ્ટોલર બીજી વાર ચાલશે નહીં.</p>'
        . '<p class="mt"><a class="btn btn-primary" href="index.php?page=login">લોગિન કરો</a></p></div>');
}

if (water_config() === null) {
    install_page('<div class="card"><h1>પહેલા ડેટાબેઝ જોડો</h1>'
        . '<p class="muted">સર્વર પર હજી ડેટાબેઝની માહિતી નથી, એટલે ગોઠવણી આગળ વધી શકતી નથી.</p>'
        . '<ol>'
        . '<li>cPanel માં MySQL ડેટાબેઝ અને યુઝર બનાવો અને યુઝરને બધી પરવાનગી આપો.</li>'
        . '<li>આ ફોલ્ડરમાં <code>config.example.php</code> ની નકલ <code>config.local.php</code> નામે બનાવો.</li>'
        . '<li>એમાં ડેટાબેઝનું નામ, યુઝર અને પાસવર્ડ લખો. આ ફાઈલ ફક્ત સર્વર પર રહેશે, Git માં જશે નહીં.</li>'
        . '<li>પછી આ પાનું ફરી ખોલો.</li>'
        . '</ol></div>');
}

try {
    db();
} catch (Throwable) {
    install_page('<div class="card"><h1>ડેટાબેઝ જોડાયો નથી</h1>'
        . '<p class="muted">config.local.php માં લખેલું ડેટાબેઝનું નામ, યુઝર અથવા પાસવર્ડ cPanel સાથે મળતું નથી. '
        . 'cPanel માં ચકાસીને ફરી પ્રયત્ન કરો.</p></div>');
}

/** Editable defaults only. Everything here can be changed in Settings. */
function seed_defaults(): array
{
    $roleIds = [];
    foreach ([
        ['partner', 'ભાગીદાર'],
        ['staff', 'સ્ટાફ'],
        ['driver', 'ડ્રાઈવર'],
        ['accountant', 'હિસાબનીશ'],
    ] as [$slug, $name]) {
        q('INSERT IGNORE INTO roles (slug, name_gu, is_system) VALUES (?, ?, 1)', [$slug, $name]);
        $roleIds[$slug] = (int)val('SELECT id FROM roles WHERE slug = ?', [$slug]);
    }

    $grant = static function (int $roleId, array $permissions): void {
        foreach (array_unique($permissions) as $permission) {
            q('INSERT IGNORE INTO role_permissions (role_id, permission) VALUES (?, ?)', [$roleId, $permission]);
        }
    };
    $modules = static function (array $map): array {
        $list = [];
        foreach ($map as $module => $actions) {
            foreach ($actions as $action) {
                $list[] = $module . '.' . $action;
            }
        }
        return $list;
    };

    $grant($roleIds['partner'], all_permissions());
    // Staff run the day: orders, delivery, stock and collecting money.
    // No discount, no reversal, no expense approval, no settings, no delete.
    $grant($roleIds['staff'], $modules([
        'dashboard' => ['view'],
        'orders' => ['view', 'add', 'edit'],
        'recurring' => ['view', 'add', 'edit'],
        'customers' => ['view', 'add', 'edit'],
        'delivery' => ['view', 'add', 'edit'],
        'stock' => ['view', 'add', 'edit'],
        'retail' => ['view', 'add', 'edit'],
        'bills' => ['view', 'add'],
        'payments' => ['view', 'add'],
        'udhar' => ['view'],
        'expenses' => ['view', 'add'],
        'vehicles' => ['view'],
        'reminders' => ['view', 'add', 'edit'],
        'reports' => ['view'],
    ]));
    // A driver sees his deliveries and the customers on them, nothing financial.
    $grant($roleIds['driver'], $modules([
        'dashboard' => ['view'],
        'delivery' => ['view', 'edit'],
        'orders' => ['view'],
        'customers' => ['view'],
        'stock' => ['view'],
        'reminders' => ['view'],
    ]));
    // Accountant keeps the books. Approving expenses and giving discounts
    // stay with the partners.
    $grant($roleIds['accountant'], array_merge($modules([
        'dashboard' => ['view'],
        'orders' => ['view'],
        'recurring' => ['view'],
        'customers' => ['view', 'add', 'edit'],
        'delivery' => ['view'],
        'stock' => ['view'],
        'retail' => ['view', 'add', 'edit'],
        'bills' => ['view', 'add', 'edit'],
        'payments' => ['view', 'add', 'edit'],
        'udhar' => ['view', 'add', 'edit'],
        'expenses' => ['view', 'add', 'edit'],
        'vehicles' => ['view', 'add', 'edit'],
        'profit' => ['view'],
        'reports' => ['view'],
        'reminders' => ['view', 'add', 'edit'],
    ]), ['payments.reverse']));

    foreach ([['normal', 'સામાન્ય', 1], ['cold', 'ઠંડું', 2], ['hot', 'ગરમ', 3]] as [$slug, $name, $sort]) {
        q('INSERT IGNORE INTO water_types (slug, name_gu, jar_price, litre_price, active, sort) VALUES (?, ?, 0, 0, 1, ?)',
            [$slug, $name, $sort]);
    }
    foreach ([
        ['cash', 'રોકડ', 1, 1], ['online', 'ઓનલાઇન', 0, 2],
        ['upi', 'UPI', 0, 3], ['bank', 'બેંક', 0, 4],
    ] as [$slug, $name, $isCash, $sort]) {
        q('INSERT IGNORE INTO payment_modes (slug, name_gu, is_cash, active, sort) VALUES (?, ?, ?, 1, ?)',
            [$slug, $name, $isCash, $sort]);
    }
    foreach ([
        ['regular', 'રોજના નિયમિત'], ['shopkeeper', 'દુકાનદાર'],
        ['business', 'હોટલ / ધંધો'], ['personal', 'અંગત'], ['bulk', 'જથ્થાબંધ'],
    ] as $i => [$slug, $name]) {
        q('INSERT IGNORE INTO customer_types (slug, name_gu, active, sort) VALUES (?, ?, 1, ?)', [$slug, $name, $i + 1]);
    }
    foreach ([
        ['petrol', 'પેટ્રોલ'], ['vehicle_maintenance', 'વાહન સમારકામ'],
        ['filter_maintenance', 'ફિલ્ટર સર્વિસ'], ['light_bill', 'લાઇટ બિલ'],
        ['rent', 'ભાડું'], ['salary', 'પગાર'], ['jar_purchase', 'જાર ખરીદી'],
        ['capsule_purchase', 'કેપ્સ્યુલ ખરીદી'], ['water', 'પાણી'], ['other', 'બીજો ખર્ચ'],
    ] as $i => [$slug, $name]) {
        q('INSERT IGNORE INTO expense_categories (slug, name_gu, active, sort) VALUES (?, ?, 1, ?)', [$slug, $name, $i + 1]);
    }
    foreach ([
        'business_name' => '', 'jar_litres' => '20', 'jars_per_capsule' => '1',
        'capsule_price' => '0', 'order_prefix' => 'ORD', 'bill_prefix' => 'BILL',
        'low_jar_stock' => '10', 'low_capsule_stock' => '20', 'sunday_closed' => '0',
        'allow_negative_stock' => '0', 'financial_year_start_month' => '4',
        'currency' => '₹', 'invoice_footer' => '', 'logo_path' => '',
    ] as $key => $value) {
        q('INSERT IGNORE INTO settings (skey, svalue) VALUES (?, ?)', [$key, $value]);
    }
    foreach (['order', 'bill'] as $counter) {
        q('INSERT IGNORE INTO counters (name, next_no) VALUES (?, 1)', [$counter]);
    }
    return $roleIds;
}

$errors = [];
$values = ['business_name' => '', 'name' => '', 'username' => '', 'phone' => ''];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    check_csrf();
    foreach (array_keys($values) as $key) {
        $values[$key] = post($key);
    }
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['password_confirm'] ?? '');
    if ($values['business_name'] === '') {
        $errors[] = 'ધંધાનું નામ લખો.';
    }
    if ($values['name'] === '') {
        $errors[] = 'ભાગીદાર 1 નું નામ લખો.';
    }
    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $values['username'])) {
        $errors[] = 'યુઝરનેમ અંગ્રેજી અક્ષરો અને આંકડામાં, ઓછામાં ઓછા 3 અક્ષરનું હોવું જોઈએ.';
    }
    if (mb_strlen($password) < 8) {
        $errors[] = 'પાસવર્ડ ઓછામાં ઓછા 8 અક્ષરનો રાખો.';
    }
    if ($password !== $confirm) {
        $errors[] = 'બે વાર લખેલો પાસવર્ડ સરખો નથી.';
    }

    if ($errors === []) {
        try {
            db()->exec((string)file_get_contents(__DIR__ . '/schema.sql'));
            if ((int)(val('SELECT COUNT(*) FROM users') ?? 0) > 0) {
                file_put_contents($lock, 'installed ' . date('Y-m-d H:i:s') . "\n");
                install_page('<div class="card"><h1>ગોઠવણી થઈ ગઈ છે</h1>'
                    . '<p class="muted">આ ડેટાબેઝમાં ખાતું પહેલેથી છે, એટલે નવું ખાતું બનાવ્યું નથી.</p>'
                    . '<p class="mt"><a class="btn btn-primary" href="index.php?page=login">લોગિન કરો</a></p></div>');
            }
            $roleIds = seed_defaults();
            with_transaction(static function () use ($values, $password, $roleIds): void {
                $userId = insert('users', [
                    'name' => $values['name'],
                    'username' => $values['username'],
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'role_id' => $roleIds['partner'],
                    'phone' => null_str($values['phone']),
                    'active' => 1,
                ]);
                insert('people', [
                    'name' => $values['name'],
                    'kind' => 'partner',
                    'phone' => null_str($values['phone']),
                    'user_id' => $userId,
                    'active' => 1,
                ]);
                set_setting('business_name', $values['business_name']);
            });
            foreach (['uploads', 'uploads/proofs', 'uploads/receipts', 'uploads/logo'] as $dir) {
                if (!is_dir(__DIR__ . '/' . $dir)) {
                    mkdir(__DIR__ . '/' . $dir, 0755, true);
                }
            }
            if (!is_file(__DIR__ . '/uploads/.htaccess')) {
                file_put_contents(__DIR__ . '/uploads/.htaccess',
                    "Options -Indexes -ExecCGI\n<FilesMatch \"\\.(php[0-9]?|phtml|phar|cgi|pl|py|sh)$\">\n    Require all denied\n</FilesMatch>\n");
            }
            audit('settings', 'install', '', null, ['business_name' => $values['business_name']]);
            file_put_contents($lock, 'installed ' . date('Y-m-d H:i:s') . "\n");
            install_page('<div class="card"><h1>ગોઠવણી પૂરી થઈ</h1>'
                . '<p class="muted">ભાગીદાર 1 નું ખાતું બની ગયું છે. હવે લોગિન કરીને સેટિંગ્સમાં જાર અને કેપ્સ્યુલના ભાવ લખો, '
                . 'પછી સ્ટોકમાં જાર અને કેપ્સ્યુલની શરૂઆતની ગણતરી નાખો.</p>'
                . '<p class="mt"><a class="btn btn-primary" href="index.php?page=login">લોગિન કરો</a></p></div>');
        } catch (Throwable $e) {
            error_log('water install failed: ' . $e->getMessage());
            $errors[] = 'ગોઠવણી પૂરી થઈ શકી નથી. ડેટાબેઝની પરવાનગી ચકાસીને ફરી પ્રયત્ન કરો.';
        }
    }
}

$body = '<div class="card"><h1>પહેલી ગોઠવણી</h1>'
    . '<p class="muted">આ ફક્ત એક વાર ચાલશે. ભાગીદાર 1 નું ખાતું અહીં બનશે, ભાગીદાર 2 પછી સ્ટાફ અને ભાગીદારમાંથી ઉમેરાશે.</p>';
foreach ($errors as $error) {
    $body .= '<div class="toast toast-err">' . e($error) . '</div>';
}
$field = static function (string $label, string $name, string $type, string $value, string $extra = ''): string {
    return '<div class="field"><label for="' . e($name) . '">' . e($label) . '</label>'
        . '<input class="input" id="' . e($name) . '" name="' . e($name) . '" type="' . e($type) . '" value="'
        . e($value) . '" ' . $extra . '></div>';
};
$body .= '<form class="form" method="post" autocomplete="off">' . csrf_field()
    . $field('ધંધાનું નામ', 'business_name', 'text', $values['business_name'], 'required')
    . $field('ભાગીદાર 1 નું નામ', 'name', 'text', $values['name'], 'required')
    . $field('યુઝરનેમ', 'username', 'text', $values['username'], 'required autocapitalize="none"')
    . $field('મોબાઈલ નંબર', 'phone', 'tel', $values['phone'])
    . $field('પાસવર્ડ', 'password', 'password', '', 'required minlength="8" autocomplete="new-password"')
    . $field('પાસવર્ડ ફરી લખો', 'password_confirm', 'password', '', 'required minlength="8" autocomplete="new-password"')
    . '<button class="btn btn-primary" type="submit">ગોઠવણી કરો</button></form></div>';
install_page($body);
