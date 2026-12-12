<?php
declare(strict_types=1);

/**
 * Router. index.php?page=SLUG, POST actions are handled at the top of each
 * page function and end in a redirect. ?fragment=1 returns only the page
 * content for the live update re-fetch.
 */

require_once __DIR__ . '/app/bootstrap.php';

const ROUTES = [
    'login' => 'page_login',
    'profile' => 'page_profile',
    'dashboard' => 'page_dashboard',
    'search' => 'page_search',
    'customers' => 'page_customers',
    'stock' => 'page_stock',
    'capsules' => 'page_capsules',
    'orders' => 'page_orders',
    'recurring' => 'page_recurring',
    'delivery' => 'page_delivery',
    'retail' => 'page_retail',
    'bills' => 'page_bills',
    'payments' => 'page_payments',
    'udhar' => 'page_udhar',
    'expenses' => 'page_expenses',
    'vehicles' => 'page_vehicles',
    'profit' => 'page_profit',
    'reports' => 'page_reports',
    'staff' => 'page_staff',
    'reminders' => 'page_reminders',
    'settings' => 'page_settings',
];

function error_page(int $code, string $title, string $message, string $active = ''): never
{
    http_response_code($code);
    $body = '<div class="card"><h1>' . e($title) . '</h1><p class="muted">' . e($message) . '</p>'
        . '<p class="mt"><a class="btn btn-primary" href="' . e(url('dashboard')) . '">ડેશબોર્ડ પર જાઓ</a></p></div>';
    if (getp('fragment') === '1') {
        echo $body;
        exit;
    }
    try {
        layout_start($title, $active);
        echo $body;
        layout_end();
    } catch (Throwable) {
        echo '<!doctype html><html lang="gu"><head><meta charset="utf-8"><title>' . e($title) . '</title></head><body>'
            . $body . '</body></html>';
    }
    exit;
}

try {
    $page = getp('page', 'dashboard');
    if (!preg_match('/^[a-z_]+$/', $page)) {
        $page = '';
    }

    // Not installed yet: send them to the installer instead of a raw error.
    if (water_config() === null) {
        header('Location: install.php');
        exit;
    }
    if (!is_file(__DIR__ . '/install.lock')) {
        $installed = false;
        try {
            $installed = (int)(val('SELECT COUNT(*) FROM users') ?? 0) > 0;
        } catch (Throwable) {
            $installed = false;
        }
        if (!$installed) {
            header('Location: install.php');
            exit;
        }
    }

    if ($page === 'logout') {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            check_csrf();
        }
        if (current_user() !== null) {
            audit('auth', 'logout');
        }
        logout_user();
        header('Location: ' . url('login'));
        exit;
    }

    foreach (glob(__DIR__ . '/pages/*.php') ?: [] as $file) {
        require_once $file;
    }

    if (!isset(ROUTES[$page]) || !function_exists(ROUTES[$page])) {
        if (current_user() === null) {
            redirect('login');
        }
        error_page(404, 'પાનું મળ્યું નથી', 'આ પાનું છે જ નહીં, અથવા નામ ખોટું લખાયું છે.');
    }

    if ($page !== 'login' && current_user() === null) {
        redirect('login');
    }
    if ($page === 'login' && current_user() !== null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        redirect('dashboard');
    }

    // Capsules live under stock. Profile, search and login have no module.
    $module = match ($page) {
        'capsules' => 'stock',
        'login', 'profile', 'search' => null,
        default => $page,
    };
    if ($module !== null) {
        require_can($module . '.view');
    }

    // Regular orders appear on their own. At most once per request, and a
    // generation problem must never take the dashboard down with it.
    if (in_array($page, ['dashboard', 'delivery'], true)
        && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
        && empty($GLOBALS['_recurring_generated'])) {
        $GLOBALS['_recurring_generated'] = true;
        try {
            generate_recurring();
        } catch (Throwable $e) {
            error_log('water generate_recurring: ' . $e->getMessage());
        }
    }

    // Buffered so a page that throws halfway never shows half a page.
    // Redirects, CSV and print output inside a page still work: they exit,
    // and PHP flushes the buffer on exit.
    ob_start();
    ROUTES[$page]();
    $content = (string)ob_get_clean();

    if (getp('fragment') === '1') {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        echo $content;
        exit;
    }
    if ($page === 'login') {
        // auth.php renders a complete standalone document.
        echo $content;
        exit;
    }
    layout_start(page_title_for($page), $page);
    echo $content;
    layout_end();
} catch (RuntimeException $e) {
    // Our own messages are Gujarati and safe to show, for example low stock.
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    error_page(422, 'કામ થઈ શક્યું નથી', $e->getMessage());
} catch (Throwable $e) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    // Full detail to the server log only. Never to the screen, where a PDO
    // message could carry the database host, name or user.
    error_log('water error: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    error_page(500, 'કંઈક ખોટું થયું', 'આ કામ પૂરું થઈ શક્યું નથી. થોડી વાર પછી ફરી પ્રયત્ન કરો.');
}
