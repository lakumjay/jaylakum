<?php
// Layout: fixed navy sidebar (desktop), white top bar, mobile bottom nav + More drawer.
function navGroups(): array {
    return [
        'Overview' => [['dashboard', 'Dashboard', '🏠', 'dashboard.view']],
        'Class Setup' => [
            ['masters', 'Classes & Subjects', '📚', 'masters.view'],
            ['batches', 'Batches', '🗓️', 'masters.view'],
            ['rooms', 'Rooms & Benches', '🪑', 'bench.view'],
        ],
        'People' => [
            ['students', 'Students', '🎓', 'students.view'],
            ['inquiries', 'New Admissions', '📝', 'students.view'],
            ['staff', 'Staff & Teachers', '👩‍🏫', 'staff.view'],
            ['roles', 'Who Can Use What', '🔐', 'roles.view'],
        ],
        'Attendance' => [
            ['attendance', 'Student Attendance', '✅', 'attendance.view'],
            ['staff_attendance', 'Staff Attendance', '🕐', 'attendance.view'],
        ],
        'Finance' => [
            ['fees', 'Fees', '💰', 'fees.view'],
            ['fee_plans', 'Fee Amounts', '📋', 'fees.view'],
            ['payments', 'Payments & Receipts', '🧾', 'fees.view'],
            ['salary', 'Staff Salary', '💵', 'salary.view'],
            ['expenses', 'Expenses', '🧮', 'fees.view'],
        ],
        'Learning' => [
            ['planner', 'Monthly Plan', '📅', 'planner.view'],
            ['homework', 'Homework', '📖', 'homework.view'],
            ['materials', 'Notes & Files', '📁', 'homework.view'],
            ['exams', 'Exams & Results', '📝', 'exams.view'],
            ['notices', 'Notices', '📢', 'notices.view'],
        ],
        'Activities' => [
            ['activities', 'Activities', '🎉', 'activities.view'],
            ['tours', 'Tours & Visits', '🚌', 'activities.view'],
            ['seating', 'Bench Seating', '🪑', 'bench.view'],
        ],
        'Daily Work' => [
            ['maintenance', 'Repairs & Work', '🔧', 'maintenance.view'],
        ],
        'Reports & Messages' => [
            ['reports', 'Reports', '📊', 'reports.view'],
            ['logs', 'Recent Activity', '📜', 'logs.view'],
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
            ['dashboard', 'Home', '🏠', 'dashboard.view'],
            ['tenants', 'All Tuition Classes', '🏫', 'tenants.view'],
            ['plans', 'Price Plans', '💎', 'plans.view'],
            ['subscriptions', 'Subscriptions', '🔁', 'plans.view'],
            ['logs', 'Recent Activity', '📜', 'logs.view'],
        ],
    ];
}

function pageHelp(string $page): string {
    $help = [
        'dashboard' => 'This is your home page. See today in one look, then tap any name on the left to do that work.',
        'masters' => 'Set up things once, in this order: year, branch, medium, standard, stream, subject. After that, batches become easy.',
        'batches' => 'Make a batch, choose its standard and time, and save. Students are added to a batch from the Students page.',
        'rooms' => 'Add each room and its benches once. The Bench Seating page will then use them on its own.',
        'students' => 'Tap Add Student for a new student. Tap a student name to see fees, attendance and marks.',
        'inquiries' => 'Write down every new admission enquiry here, so no parent is forgotten. Admit the student when they say yes.',
        'staff' => 'Add teachers and other staff here. Their salary and attendance will use these names.',
        'roles' => 'Decide who can see and change what. If you are not sure, leave this page as it is.',
        'users' => 'Logins are made on their own from Students and Staff. Stop a login here only when that person has left.',
        'attendance' => 'Choose the batch and date, mark Present or Absent for each student, then tap Save.',
        'staff_attendance' => 'Choose the date, mark each teacher and staff member, then tap Save. Salary uses this.',
        'fees' => 'Find the student, tap collect, write the amount you received, and save. A receipt is made on its own.',
        'fee_plans' => 'Write the total fee and how many parts parents can pay in. Then give this fee to students.',
        'payments' => 'Every receipt is kept here. Open one to print it. Cancel only when money was entered by mistake.',
        'salary' => 'Choose the month, check each salary, approve it, then mark it paid when you give the money.',
        'expenses' => 'Write class spending here, like rent, light bill or stationery, so the month total stays clear.',
        'planner' => 'Write what will be taught this month, batch by batch.',
        'homework' => 'Add homework for a batch, then mark who finished it.',
        'materials' => 'Keep notes and files here so students can find them in one place.',
        'exams' => 'Make the exam first, then write each student marks, and publish when marks are ready to show.',
        'notices' => 'Write one short message for students or parents, and save.',
        'activities' => 'Add functions, competitions and other class activities here.',
        'tours' => 'Add the tour, then add the students who are going.',
        'seating' => 'Choose room and batch, and the benches are filled for you. Check once before you use it.',
        'maintenance' => 'Write any repair or pending work here, and mark it done when it is finished.',
        'reports' => 'Choose what you want to see and the dates. You can print the list or save it as a file.',
        'logs' => 'See who did what, and when. Nothing needs to be changed on this page.',
        'notifications' => 'Messages kept for parents are shown here. No SMS is sent from here yet.',
        'settings' => 'Class name and basic choices are here. Change one thing at a time, then save.',
        'profile' => 'Your own name and login details are here.',
        'search' => 'Type a student name, teacher name, mobile number or receipt number.',
        'custom_fields' => 'Add an extra question to a form only if you really need it.',
        'tenants' => 'Every tuition class using this software is listed here.',
        'plans' => 'Price plans for tuition classes are kept here.',
        'subscriptions' => 'See which class has paid and which payment is due.',
    ];
    if (!isset($help[$page])) return '';
    return '<div class="pagehelp"><span class="helpicon">💡</span><div><strong>What to do here:</strong> ' . e($help[$page]) . '</div></div>';
}
function renderHead(string $title): void {
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#10243A">
<link rel="manifest" href="manifest.json">
<link rel="icon" href="assets/icon.png">
<title>' . e($title) . ' | Sanket Tuition Classes</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=20261211b">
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
        <form class="globalsearch" method="get" action="?page=search"><input type="hidden" name="page" value="search"><input name="q" placeholder="Search a student, teacher or receipt" value="' . e($_GET['q'] ?? '') . '"></form>
        <div class="topactions">
            <div class="quickadd"><button class="btn btn-primary" onclick="toggleQuickAdd()">+ Add New</button>
            <div class="quickmenu" id="quickmenu" hidden>
                <a href="?page=students&action=add">Add Student</a>
                <a href="?page=fees&action=collect">Take Fees</a>
                <a href="?page=attendance">Mark Attendance</a>
                <a href="?page=notices&action=add">Add Notice</a>
            </div></div>
            <a class="iconbtn" href="?page=notifications" title="Notifications">🔔</a>
            <a class="avatar" href="?page=profile">' . e(substr($u['name'] ?? 'U', 0, 1)) . '</a>
        </div></header>';
    echo '<main class="content">';
    $f = getFlash();
    if ($f) echo '<div class="alert alert-' . e($f['type']) . '">' . e($f['msg']) . '</div>';
    echo pageHelp($page);
    $body();
    echo '</main></div></div>';
    // Mobile bottom nav
    echo '<nav class="bottomnav">
        <a href="?page=dashboard"' . ($page === 'dashboard' ? ' class="active"' : '') . '>🏠<span>Home</span></a>
        <a href="?page=students"' . ($page === 'students' ? ' class="active"' : '') . '>🎓<span>Students</span></a>
        <a href="?page=attendance"' . ($page === 'attendance' ? ' class="active"' : '') . '>✅<span>Attendance</span></a>
        <a href="?page=fees"' . ($page === 'fees' ? ' class="active"' : '') . '>💰<span>Fees</span></a>
        <a href="#" id="morebtn" onclick="openMore(event)">⋯<span>More</span></a>
    </nav>';
    echo '<div class="drawer" id="moredrawer" hidden><div class="drawer-head"><strong>Everything</strong><button type="button" aria-label="Close menu" onclick="closeMore()">✕</button></div><div class="drawer-body">';
    foreach ($groups as $gname => $items) {
        echo '<h4>' . e($gname) . '</h4>';
        foreach ($items as [$slug, $label, $icon, $perm]) {
            if (can($perm) || $slug === 'dashboard') echo '<a href="?page=' . $slug . '">' . $icon . ' ' . e($label) . '</a>';
        }
    }
    echo '</div></div>';
    echo '<div id="offlineBanner" class="offline" hidden>Internet is off. You can look, but fees and marks will save only when internet is back.</div>';
    echo '<script src="assets/app.js?v=20261211b"></script></body></html>';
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
