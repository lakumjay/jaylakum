<?php
declare(strict_types=1);

/**
 * Live update polling. Shared cPanel cannot run WebSockets, so the browser
 * asks every few seconds whether the activity version moved and re-fetches
 * only the page content when it did. The database stays the source of truth.
 */

require_once __DIR__ . '/app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function api_out(array $data, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    if (current_user() === null) {
        api_out(['error' => 'લોગિન જરૂરી છે'], 401);
    }
    $action = getp('action', 'version');
    if ($action === 'version') {
        api_out([
            'version' => live_version(),
            'notifications' => count(notifications_list()),
        ]);
    }
    if ($action === 'notifications') {
        $list = notifications_list();
        api_out([
            'version' => live_version(),
            'count' => count($list),
            'notifications' => $list,
        ]);
    }
    api_out(['error' => 'આ કામ ઓળખાયું નથી'], 404);
} catch (Throwable $e) {
    error_log('water api: ' . $e->getMessage());
    api_out(['error' => 'માહિતી મળી શકી નથી'], 500);
}
