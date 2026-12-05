<?php
// Layout: fixed navy sidebar (desktop), white top bar, mobile bottom nav + More drawer.
function navGroups(): array {
    return [
        'Overview' => [['dashboard', 'Dashboard', '🏠', 'dashboard.view']],
        'Academic Setup' => [
            ['masters', 'Masters', '📚', 'masters.view'],
            ['batches', 'Batch / Class', '🗓️', 'masters.view'],
            ['rooms', 'Rooms & Benches', '🪑', 'bench.view'],
        ],
        'People' => [
            ['students', 'Students', '🎓', 'students.view'],
            ['inquiries', 'Admission / Inquiry', '📝', 'students.view'],
            ['staff', 'Staff & Teachers', '👩‍🏫', 'staff.view'],
            ['roles', 'Roles & Permissions', '🔐', 'roles.view'],
        ],
        'Attendance' => [
            ['attendance', 'Student Attendance', '✅', 'attendance.view'],
            ['staff_attendance', 'Staff Attendance', '🕐', 'attendance.view'],
        ],
        'Finance' => [
            ['fees', 'Fees', '💰', 'fees.view'],
            ['fee_plans', 'Fee Plans', '📋', 'fees.view'],
            ['payments', 'Payments & Receipts', '🧾', 'fees.view'],
            ['salary', 'Salary / Payroll', '💵', 'salary.view'],
            ['expenses', 'Expenses', '🧮', 'fees.view'],
        ],
        'Learning' => [
            ['planner', 'Monthly Planner', '📅', 'planner.view'],
            ['homework', 'Homework', '📖', 'homework.view'],
            ['materials', 'Study Material', '📁', 'homework.view'],
            ['exams', 'Exams & Results', '📝', 'exams.view'],
            ['notices', 'Notices', '📢', 'notices.view'],
        ],
        'Activities' => [
            ['activities', 'Activities', '🎉', 'activities.view'],
            ['tours', 'Tours & Visits', '🚌', 'activities.view'],
            ['seating', 'Seating / Bench Plan', '🪑', 'bench.view'],
        ],
        'Operations' => [
            ['maintenance', 'Class Maintenance', '🔧', 'maintenance.view'],
        ],
        'Insights' => [
            ['reports', 'Reports', '📊', 'reports.view'],
            ['logs', 'Activity Logs', '📜', 'logs.view'],
            ['notifications', 'Notifications', '🔔', 'notifications.view'],
        ],
        'Settings' => [
            ['settings', 'Settings', '⚙️', 'settings.view'],
        ],
    ];
}
function platformGroups(): array {
    return [
        'Platform' => [
            ['dashboard', 'Platform Dashboard', '🏠', 'dashboard.view'],
            ['tenants', 'Tuition Classes', '🏫', 'tenants.view'],
            ['plans', 'Plans', '💎', 'plans.view'],
            ['subscriptions', 'Subscriptions', '🔁', 'plans.view'],
            ['logs', 'Activity Logs', '📜', 'logs.view'],
        ],
    ];
}
function renderHead(string $title): void {
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#172554">
<link rel="manifest" href="manifest.json">
<link rel="icon" href="assets/icon.png">
<title>' . e($title) . ' | Sanket Tuition Classes</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
</head><body>';
}
function renderLayout(string $title, string $page, callable $body): void {
    $u = currentUser();
    renderHead($title);
    $groups = isSuperAdmin() ? platformGroups() : navGroups();
    echo '<div class="shell">';
    echo '<aside class="sidebar" id="sidebar"><div class="brand"><span class="logo">S</span><div><strong>' . e(APP_NAME) . '</strong><small>' . e($u['tenant_name'] ?? 'Platform Admin') . ' · ' . e($u['tenant_code'] ?? 'platform') . '</small></div></div>';
    echo '<nav class="sidenav">';
    foreach ($groups as $gname => $items) {
        $visible = [];
        foreach ($items as [$slug, $label, $icon, $perm]) {
            if (can($perm) || $slug === 'dashboard') $visible[] = [$slug, $label, $icon];
        }
        if (!$visible) continue;
        echo '<div class="navgroup">' . e($gname) . '</div>';
        foreach ($visible as [$slug, $label, $icon]) {
            $active = ($page === $slug) ? ' active' : '';
            echo '<a class="navitem' . $active . '" href="?page=' . $slug . '"><span>' . $icon . '</span>' . e($label) . '</a>';
        }
    }
    echo '</nav><div class="sidefoot"><a href="?page=profile">👤 ' . e($u['name'] ?? '') . ' · ' . e($u['role_name'] ?? '') . '</a><a href="?page=logout">Logout</a></div></aside>';
    echo '<div class="main"><header class="topbar">
        <button class="iconbtn" onclick="document.getElementById(\'sidebar\').classList.toggle(\'open\')">☰</button>
        <div class="crumb"><strong>' . e($title) . '</strong><span class="tenant-chip">' . e($u['tenant_name'] ?? 'Platform') . ' · ' . e($u['tenant_code'] ?? 'platform') . '</span></div>
        <form class="globalsearch" method="get" action="?page=search"><input type="hidden" name="page" value="search"><input name="q" placeholder="Search students, staff, receipts..." value="' . e($_GET['q'] ?? '') . '"></form>
        <div class="topactions">
            <div class="quickadd"><button class="btn btn-primary" onclick="toggleQuickAdd()">+ Quick Add</button>
            <div class="quickmenu" id="quickmenu" hidden>
                <a href="?page=students&action=add">Add Student</a>
                <a href="?page=fees&action=collect">Collect Fee</a>
                <a href="?page=attendance">Mark Attendance</a>
                <a href="?page=notices&action=add">Add Notice</a>
            </div></div>
            <a class="iconbtn" href="?page=notifications" title="Notifications">🔔</a>
            <a class="avatar" href="?page=profile">' . e(substr($u['name'] ?? 'U', 0, 1)) . '</a>
        </div></header>';
    echo '<main class="content">';
    $f = getFlash();
    if ($f) echo '<div class="alert alert-' . e($f['type']) . '">' . e($f['msg']) . '</div>';
    $body();
    echo '</main></div></div>';
    // Mobile bottom nav
    echo '<nav class="bottomnav">
        <a href="?page=dashboard"' . ($page === 'dashboard' ? ' class="active"' : '') . '>🏠<span>Home</span></a>
        <a href="?page=students"' . ($page === 'students' ? ' class="active"' : '') . '>🎓<span>Students</span></a>
        <a href="?page=attendance"' . ($page === 'attendance' ? ' class="active"' : '') . '>✅<span>Attendance</span></a>
        <a href="?page=fees"' . ($page === 'fees' ? ' class="active"' : '') . '>💰<span>Fees</span></a>
        <a href="#" onclick="openMore(event)">⋯<span>More</span></a>
    </nav>';
    echo '<div class="drawer" id="moredrawer" hidden><div class="drawer-head"><strong>All modules</strong><button onclick="closeMore()">✕</button></div><div class="drawer-body">';
    foreach ($groups as $gname => $items) {
        echo '<h4>' . e($gname) . '</h4>';
        foreach ($items as [$slug, $label, $icon, $perm]) {
            if (can($perm) || $slug === 'dashboard') echo '<a href="?page=' . $slug . '">' . $icon . ' ' . e($label) . '</a>';
        }
    }
    echo '</div></div>';
    echo '<div id="offlineBanner" class="offline" hidden>You are offline. Showing cached read-only content. Payments and marks need internet.</div>';
    echo '<script src="assets/app.js"></script></body></html>';
}
function kpi(string $label, string $value, string $sub = ''): string {
    return '<div class="kpi"><span class="kpi-label">' . e($label) . '</span><strong>' . e($value) . '</strong><small>' . e($sub) . '</small></div>';
}
function badge(string $text, string $kind = 'info'): string {
    return '<span class="badge badge-' . e($kind) . '">' . e($text) . '</span>';
}
function statusBadge(string $status): string {
    $map = ['paid' => 'success', 'present' => 'success', 'done' => 'success', 'approved' => 'success',
        'active' => 'success', 'pending' => 'warning', 'partial' => 'warning', 'late' => 'warning',
        'inprogress' => 'warning', 'open' => 'warning', 'absent' => 'danger', 'overdue' => 'danger',
        'cancelled' => 'danger', 'closed' => 'muted', 'draft' => 'muted', 'leave' => 'info', 'halfday' => 'warning'];
    return badge(ucfirst($status), $map[strtolower($status)] ?? 'info');
}
function emptyState(string $msg, string $cta = ''): string {
    return '<div class="empty"><div class="empty-icon">📭</div><p>' . e($msg) . '</p>' . $cta . '</div>';
}
function backLink(string $page, string $label = 'Back to list'): string {
    return '<p><a href="?page=' . e($page) . '">← ' . e($label) . '</a></p>';
}
