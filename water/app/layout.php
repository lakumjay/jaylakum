<?php
declare(strict_types=1);

/**
 * Page shell: sidebar in SRS menu order, topbar with global search, bell and
 * profile, mobile bottom navigation, flash toasts.
 *
 * Structural classes used here, for the UI lane to style:
 * app-body, app-shell, sidebar, sidebar-open, brand, brand-logo, brand-mark,
 * brand-text, brand-name, brand-sub, sidebar-nav, nav-item, nav-icon,
 * nav-label, is-active, sidebar-foot, sidebar-user, avatar, sidebar-user-text,
 * sidebar-user-name, sidebar-user-role, logout-form, sidebar-overlay,
 * main-wrap, topbar, icon-btn, menu-toggle, topbar-title, global-search,
 * search-input, topbar-actions, dark-toggle, notification-bell, bell-count,
 * profile-menu, profile-link, profile-name, app-main, toast-wrap, toast,
 * toast-ok, toast-err, toast-warn, toast-info, mobile-nav, mobile-nav-item,
 * mobile-nav-icon, mobile-nav-label, live-pill
 *
 * JS hooks: #sidebar #sidebar-overlay #menu-toggle (data-menu-toggle)
 * #dark-toggle (data-dark-toggle) #notification-bell #bell-count
 * #app-main[data-page][data-version] #mobile-more (data-menu-toggle)
 * body gets .sidebar-open and html gets data-theme from app.js.
 */

/** SRS section 20 menu order. Slug, Gujarati label, module for permission. */
function app_menu(): array
{
    return [
        ['dashboard', 'ડેશબોર્ડ', 'dashboard'],
        ['orders', 'ઓર્ડર', 'orders'],
        ['recurring', 'નિયમિત ઓર્ડર', 'recurring'],
        ['customers', 'ગ્રાહકો', 'customers'],
        ['delivery', 'ડિલિવરી', 'delivery'],
        ['stock', 'પાણી અને જાર સ્ટોક', 'stock'],
        ['capsules', 'કેપ્સ્યુલ સ્ટોક', 'stock'],
        ['retail', 'છૂટક બોટલ વેચાણ', 'retail'],
        ['bills', 'બિલ', 'bills'],
        ['payments', 'ચુકવણી', 'payments'],
        ['udhar', 'ઉધાર', 'udhar'],
        ['expenses', 'ખર્ચ', 'expenses'],
        ['vehicles', 'રિક્ષા / વાહન', 'vehicles'],
        ['profit', 'નફો અને નુકસાન', 'profit'],
        ['reports', 'અહેવાલ', 'reports'],
        ['staff', 'સ્ટાફ અને ભાગીદાર', 'staff'],
        ['reminders', 'રિમાઇન્ડર', 'reminders'],
        ['settings', 'સેટિંગ્સ', 'settings'],
    ];
}

function page_title_for(string $slug): string
{
    foreach (app_menu() as [$s, $label]) {
        if ($s === $slug) {
            return $label;
        }
    }
    return ['login' => 'લોગિન', 'profile' => 'મારી માહિતી', 'search' => 'શોધ'][$slug] ?? 'ડેશબોર્ડ';
}

/** Small inline stroke icons, no icon font and no external request. */
function nav_icon(string $slug): string
{
    $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
        'orders' => '<path d="M6 2h12v20l-3-2-3 2-3-2-3 2z"/><path d="M9 7h6M9 11h6"/>',
        'recurring' => '<path d="M21 12a9 9 0 1 1-2.6-6.4"/><path d="M21 3v5h-5"/>',
        'customers' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.4 3.4-5 6.5-5s5.7 1.6 6.5 5"/><path d="M16 5.2a3.5 3.5 0 0 1 0 5.6M18.5 15.3c1.7.7 2.7 2.2 3 4.7"/>',
        'delivery' => '<path d="M2 6h12v10H2zM14 10h4l3 3v3h-7z"/><circle cx="6.5" cy="18.5" r="1.8"/><circle cx="17" cy="18.5" r="1.8"/>',
        'stock' => '<path d="M12 3s6 6.6 6 11a6 6 0 0 1-12 0c0-4.4 6-11 6-11z"/>',
        'capsules' => '<rect x="3" y="8" width="18" height="8" rx="4" transform="rotate(-30 12 12)"/><path d="M9.5 6.5l5 11"/>',
        'retail' => '<path d="M10 2h4M10 2v4l-1.5 3v12a1 1 0 0 0 1 1h5a1 1 0 0 0 1-1V9L14 6V2"/><path d="M8.5 14h7"/>',
        'bills' => '<path d="M6 2h9l4 4v16H6z"/><path d="M14 2v5h5M9 12h6M9 16h6"/>',
        'payments' => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.6"/><path d="M5.5 9.5h.01M18.5 14.5h.01"/>',
        'udhar' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>',
        'expenses' => '<path d="M3 7a2 2 0 0 1 2-2h13a1 1 0 0 1 1 1v2"/><path d="M3 7v10a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-7a1 1 0 0 0-1-1H5a2 2 0 0 1-2-3z"/><path d="M16.5 14.5h.01"/>',
        'vehicles' => '<path d="M4 16l1.6-6A2 2 0 0 1 7.5 8.5h9A2 2 0 0 1 18.4 10L20 16"/><path d="M3 16h18v3h-2.5M3 19h2.5"/><circle cx="7" cy="19" r="1.6"/><circle cx="17" cy="19" r="1.6"/>',
        'profit' => '<path d="M3 20h18"/><path d="M5 16l4.5-5 3.5 3L18.5 7"/><path d="M15 7h3.5v3.5"/>',
        'reports' => '<path d="M4 20V10M10 20V4M16 20v-8M22 20H2"/>',
        'staff' => '<circle cx="12" cy="8" r="4"/><path d="M4.5 21c1-4 4-6 7.5-6s6.5 2 7.5 6"/>',
        'reminders' => '<path d="M18 16v-5a6 6 0 1 0-12 0v5l-2 3h16z"/><path d="M10 21a2.2 2.2 0 0 0 4 0"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3M5 5l2.1 2.1M16.9 16.9L19 19M19 5l-2.1 2.1M7.1 16.9L5 19"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.8-3.8"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'moon' => '<path d="M20 14.5A8.5 8.5 0 0 1 9.5 4 8.5 8.5 0 1 0 20 14.5z"/>',
        'bell' => '<path d="M18 16v-5a6 6 0 1 0-12 0v5l-2 3h16z"/><path d="M10 21a2.2 2.2 0 0 0 4 0"/>',
        'more' => '<circle cx="5" cy="12" r="1.4"/><circle cx="12" cy="12" r="1.4"/><circle cx="19" cy="12" r="1.4"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5M21 12H9"/>',
    ];
    $path = $paths[$slug] ?? $paths['dashboard'];
    return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" '
        . 'stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}

function layout_start(string $title, string $active): void
{
    $user = current_user();
    $business = '';
    $logo = '';
    $version = 0;
    $bell = 0;
    try {
        $business = trim(setting('business_name', ''));
        $logo = trim(setting('logo_path', ''));
        if ($user !== null) {
            $version = live_version();
            $bell = count(notifications_list());
        }
    } catch (Throwable) {
        // Shell still renders if the database is briefly unreachable.
    }
    if ($business === '') {
        $business = 'પાણી વ્યવસાય';
    }
    $GLOBALS['_layout_active'] = $active;
    $initial = $user !== null ? mb_substr(trim((string)$user['name']), 0, 1, 'UTF-8') : '';

    echo '<!doctype html><html lang="gu"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
        . '<meta name="theme-color" content="#0b3b7a">'
        . '<title>' . e($title) . ' · ' . e($business) . '</title>'
        . '<link rel="preconnect" href="https://fonts.googleapis.com">'
        . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Gujarati:wght@400;500;600;700;800&display=swap" rel="stylesheet">'
        . '<link rel="stylesheet" href="assets/style.css">'
        . '</head><body class="app-body">';

    if ($user === null) {
        echo '<main id="app-main" class="app-main auth-main" data-page="' . e($active) . '" data-version="0">';
        _render_flashes();
        return;
    }

    echo '<div class="app-shell">';
    echo '<aside class="sidebar no-print" id="sidebar">';
    echo '<a class="brand" href="' . e(url('dashboard')) . '">';
    if ($logo !== '') {
        echo '<img class="brand-logo" src="' . e($logo) . '" alt="">';
    } else {
        echo '<span class="brand-mark">' . nav_icon('stock') . '</span>';
    }
    echo '<span class="brand-text"><span class="brand-name">' . e($business) . '</span>'
        . '<span class="brand-sub">જાર અને ફિલ્ટર પાણી</span></span></a>';

    echo '<nav class="sidebar-nav" aria-label="મુખ્ય મેનુ">';
    foreach (app_menu() as [$slug, $label, $module]) {
        if (!can($module . '.view')) {
            continue;
        }
        echo '<a class="nav-item' . ($slug === $active ? ' is-active active' : '') . '" href="' . e(url($slug)) . '"'
            . ($slug === $active ? ' aria-current="page"' : '') . '>'
            . '<span class="nav-icon">' . nav_icon($slug) . '</span>'
            . '<span class="nav-label">' . e($label) . '</span></a>';
    }
    echo '</nav>';

    echo '<div class="sidebar-foot"><div class="sidebar-user">'
        . '<span class="avatar">' . e($initial) . '</span>'
        . '<span class="sidebar-user-text"><span class="sidebar-user-name">' . e($user['name']) . '</span>'
        . '<span class="sidebar-user-role">' . e($user['role_name'] ?? '') . '</span></span></div>'
        . '<form class="logout-form" method="post" action="' . e(url('logout')) . '">' . csrf_field()
        . '<button class="btn btn-ghost btn-sm" type="submit">' . nav_icon('logout') . ' બહાર નીકળો</button></form>'
        . '</div></aside>';
    echo '<div class="sidebar-overlay" id="sidebar-overlay" data-menu-close></div>';

    echo '<div class="main-wrap"><header class="topbar no-print">'
        . '<button class="icon-btn menu-toggle" id="menu-toggle" type="button" data-menu-toggle aria-label="મેનુ">'
        . nav_icon('menu') . '</button>'
        . '<div class="topbar-title">' . e($title) . '</div>'
        . '<form class="global-search" method="get" action="index.php" role="search">'
        . '<input type="hidden" name="page" value="search">'
        . '<span class="search-icon">' . nav_icon('search') . '</span>'
        . '<input class="input search-input" type="search" name="q" value="' . e(getp('q')) . '" '
        . 'placeholder="ગ્રાહક, મોબાઈલ, ઓર્ડર કે બિલ શોધો" aria-label="શોધ"></form>'
        . '<div class="topbar-actions">'
        . '<button class="icon-btn dark-toggle" id="dark-toggle" type="button" data-dark-toggle aria-label="રાતનો દેખાવ">'
        . nav_icon('moon') . '</button>'
        . '<a class="icon-btn notification-bell" id="notification-bell" href="' . e(url('reminders')) . '" aria-label="સૂચનાઓ">'
        . nav_icon('bell')
        . '<span class="bell-count" id="bell-count" data-bell-count' . ($bell === 0 ? ' hidden' : '') . '>' . e($bell) . '</span></a>'
        . '<div class="profile-menu"><a class="profile-link" href="' . e(url('profile')) . '">'
        . '<span class="avatar">' . e($initial) . '</span>'
        . '<span class="profile-name">' . e($user['name']) . '</span></a></div>'
        . '</div></header>';

    echo '<main id="app-main" class="app-main" data-page="' . e($active) . '" data-version="' . e($version) . '">';
    _render_flashes();
}

function _render_flashes(): void
{
    $flashes = take_flashes();
    if ($flashes === []) {
        return;
    }
    echo '<div class="toast-wrap no-print" aria-live="polite">';
    foreach ($flashes as $f) {
        $type = in_array($f['type'] ?? '', ['ok', 'err', 'warn', 'info', 'error', 'success'], true) ? (string)$f['type'] : 'ok';
        $type = ['error' => 'err', 'success' => 'ok'][$type] ?? $type;
        echo '<div class="toast toast-' . e($type) . '" data-toast>' . e($f['msg'] ?? '') . '</div>';
    }
    echo '</div>';
}

function layout_end(): void
{
    $user = null;
    try {
        $user = current_user();
    } catch (Throwable) {
        $user = null;
    }
    echo '</main>';
    if ($user !== null) {
        $active = (string)($GLOBALS['_layout_active'] ?? '');
        echo '</div>'; // main-wrap
        echo '<nav class="mobile-nav bottom-nav no-print" aria-label="મોબાઈલ મેનુ">';
        foreach (['dashboard', 'orders', 'delivery', 'customers'] as $slug) {
            $module = $slug;
            if (!can($module . '.view')) {
                continue;
            }
            echo '<a class="mobile-nav-item' . ($slug === $active ? ' is-active active' : '') . '" href="' . e(url($slug)) . '">'
                . '<span class="mobile-nav-icon">' . nav_icon($slug) . '</span>'
                . '<span class="mobile-nav-label">' . e(page_title_for($slug)) . '</span></a>';
        }
        echo '<button class="mobile-nav-item" id="mobile-more" type="button" data-menu-toggle>'
            . '<span class="mobile-nav-icon">' . nav_icon('more') . '</span>'
            . '<span class="mobile-nav-label">વધુ</span></button>';
        echo '</nav></div>'; // app-shell
    }
    echo '<script src="assets/app.js" defer></script></body></html>';
}
