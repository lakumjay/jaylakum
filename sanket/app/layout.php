<?php
// Layout: fixed navy sidebar (desktop), white top bar, mobile bottom nav + More drawer.
function navGroups(): array {
    if (function_exists('restrictedRole') && restrictedRole()) {
        return ['Daily Work' => [
            ['dashboard', 'Dashboard', '', 'dashboard.view'],
            ['my_student', 'My Student', '', 'dashboard.view'],
        ]];
    }
    $groups = [
        'Daily Work' => [
            ['dashboard', 'Dashboard', '', 'dashboard.view'],
            ['attendance', 'Mark Attendance', '', 'attendance.view'],
            ['fees', 'Collect Fees', '', 'fees.view'],
            ['students', 'Students', '', 'students.view'],
            ['inquiries', 'New Admissions', '', 'students.view'],
        ],
        'People and Payments' => [
            ['staff', 'Teachers and Staff', '', 'staff.view'],
            ['staff_attendance', 'Staff Attendance', '', 'attendance.view'],
            ['payments', 'Receipts', '', 'fees.view'],
            ['salary', 'Staff Salary', '', 'salary.view'],
            ['expenses', 'Expenses', '', 'fees.view'],
        ],
        'Academics' => [
            ['homework', 'Homework', '', 'homework.view'],
            ['exams', 'Exams and Marks', '', 'exams.view'],
            ['notices', 'Notices', '', 'notices.view'],
            ['reports', 'Reports', '', 'reports.view'],
        ],
        'More' => [
            ['batches', 'Batches and Timings', '', 'masters.view'],
            ['masters', 'Classes and Subjects', '', 'masters.view'],
            ['fee_plans', 'Fee Plans', '', 'fees.view'],
            ['planner', 'Monthly Planner', '', 'planner.view'],
            ['materials', 'Study Material', '', 'homework.view'],
            ['activities', 'Activities', '', 'activities.view'],
            ['tours', 'Tours and Visits', '', 'activities.view'],
            ['rooms', 'Rooms and Benches', '', 'bench.view'],
            ['seating', 'Seating Plan', '', 'bench.view'],
            ['maintenance', 'Maintenance', '', 'maintenance.view'],
            ['notifications', 'Notifications', '', 'notifications.view'],
        ],
        'Settings' => [
            ['settings', 'Class Settings', '', 'settings.view'],
            ['roles', 'Roles and Permissions', '', 'roles.view'],
            ['logs', 'Activity Log', '', 'logs.view'],
        ],
    ];
    if (function_exists('isClassAdmin') && isClassAdmin()) {
        $groups['Settings'][] = ['backup', 'Backup and Restore', '', 'settings.view'];
        $groups['Settings'][] = ['deleted', 'Deleted Records', '', 'settings.view'];
    }
    return $groups;
}
function platformGroups(): array {
    return [
        'Daily Work' => [
            ['dashboard', 'Home', '', 'dashboard.view'],
            ['tenants', 'Tuition Classes', '', 'tenants.view'],
            ['plans', 'Price Plans', '', 'plans.view'],
            ['subscriptions', 'Subscriptions', '', 'plans.view'],
        ],
        'More' => [
            ['logs', 'Activity Log', '', 'logs.view'],
        ],
    ];
}
function uiIcon(string $name): string {
    $p = [
      'dashboard'=>'<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7h-6v7H4a1 1 0 0 1-1-1z"/>',
      'attendance'=>'<rect x="3" y="4" width="18" height="18" rx="3"/><path d="M8 2v4M16 2v4M3 10h18M8 16l3 3 5-6"/>',
      'staff_attendance'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
      'fees'=>'<circle cx="12" cy="12" r="9"/><path d="M8 7h8M8 10h8M15 7c0 4-3 5-7 5l6 6"/>',
      'fee_plans'=>'<path d="M6 3h12v18H6zM9 8h6M9 12h6M9 16h4"/>',
      'payments'=>'<path d="M6 2h12v20l-3-2-3 2-3-2-3 2zM9 7h6M9 11h6"/>',
      'salary'=>'<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M6 12h.01M18 12h.01"/>',
      'expenses'=>'<rect x="5" y="2" width="14" height="20" rx="2"/><path d="M8 6h8M8 11h.01M12 11h.01M16 11h.01M8 15h.01M12 15h.01M16 15h.01"/>',
      'students'=>'<path d="M2 9l10-5 10 5-10 5zM6 11v5c0 2 3 4 6 4s6-2 6-4v-5M22 9v6"/>',
      'inquiries'=>'<circle cx="10" cy="8" r="4"/><path d="M2 21c0-4 4-6 8-6M18 15v6M15 18h6"/>',
      'staff'=>'<circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-6 7-6s7 2 7 6M16 4a4 4 0 0 1 0 8M18 15c2 1 4 3 4 6"/>',
      'homework'=>'<path d="M4 19V5a2 2 0 0 1 2-2h14v16H6a2 2 0 0 0-2 2zm0 0a2 2 0 0 0 2 2h14"/>',
      'exams'=>'<path d="M6 2h9l5 5v15H6zM15 2v5h5M9 15l2 2 4-5"/>',
      'notices'=>'<path d="m3 11 15-6v14L3 13zM3 11v2a2 2 0 0 0 2 2h2l2 6h3l-2-6"/>',
      'reports'=>'<path d="M4 20V10M10 20V4M16 20v-8M22 20H2"/>',
      'batches'=>'<rect x="3" y="4" width="18" height="18" rx="3"/><path d="M8 2v4M16 2v4M3 10h18"/>',
      'masters'=>'<path d="M4 19V5a2 2 0 0 1 2-2h14v16H6a2 2 0 0 0-2 2zM8 7h8"/>',
      'planner'=>'<rect x="3" y="4" width="18" height="18" rx="3"/><path d="M8 2v4M16 2v4M3 10h18M7 15h4"/>',
      'materials'=>'<path d="M3 7a2 2 0 0 1 2-2h5l2 3h7a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
      'activities'=>'<circle cx="12" cy="9" r="6"/><path d="m8 14-2 8 6-3 6 3-2-8"/>',
      'tours'=>'<path d="M4 16V6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v10M3 16h18v3h-3M3 19h3M7 19a2 2 0 1 0 4 0M13 19a2 2 0 1 0 4 0M4 10h16"/>',
      'rooms'=>'<path d="M3 21h18M5 21V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16M9 7h2M13 7h2M9 11h2M13 11h2M10 21v-5h4v5"/>',
      'seating'=>'<path d="M6 3v10M6 13h12v8M6 17h12M6 21v-8M18 3v10"/>',
      'maintenance'=>'<path d="M14 7a5 5 0 0 1 6-6l-3 3 2 2 3-3a5 5 0 0 1-7 6L6 18a2 2 0 0 1-3-3z"/>',
      'notifications'=>'<path d="M18 16H6c2-2 2-4 2-7a4 4 0 0 1 8 0c0 3 0 5 2 7zM10 20a2 2 0 0 0 4 0"/>',
      'settings'=>'<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.2 2.2M16.9 16.9l2.2 2.2M19.1 4.9l-2.2 2.2M7.1 16.9l-2.2 2.2"/>',
      'roles'=>'<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 15v2"/>',
      'logs'=>'<path d="M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5M12 7v5l3 2"/>',
      'tenants'=>'<path d="M3 21h18M5 21V8l7-5 7 5v13M10 21v-6h4v6"/>',
      'plans'=>'<path d="M6 3h12l4 6-10 12L2 9zM2 9h20M12 21 8 9l4-6 4 6z"/>',
      'subscriptions'=>'<path d="M20 12a8 8 0 1 1-2.3-5.6M20 3v5h-5"/>',
      'menu'=>'<path d="M4 7h16M4 12h16M4 17h16"/>',
      'plus'=>'<path d="M12 5v14M5 12h14"/>',
      'more'=>'<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>',
      'close'=>'<path d="m6 6 12 12M18 6 6 18"/>',
      'help'=>'<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.4 2.3c-.6.3-.9.8-.9 1.7M12 17h.01"/>',
      'logout'=>'<path d="M9 21H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h3M16 17l5-5-5-5M21 12H9"/>',
      'profile'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>',
      'my_student'=>'<path d="M2 9l10-5 10 5-10 5zM6 11v5c0 2 3 4 6 4s6-2 6-4v-5M22 9v6"/>',
      'backup'=>'<path d="M12 3v12M7 10l5 5 5-5M4 21h16"/>',
      'deleted'=>'<path d="M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5"/>',
      'empty'=>'<path d="M3 13h5l2 3h4l2-3h5v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM5 4h14l2 9H3z"/>',
    ];
    return '<svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? $p['dashboard']) . '</svg>';
}
function pageHelp(string $page): string {
    $help = [
        'masters' => 'This is a one-time setup. Add the year, then classes, then subjects.',
        'batches' => 'Enter the batch name and timing. Example: Std 8 Morning, 7 to 9 AM.',
        'rooms' => 'Add rooms and benches once. They will be used automatically in the seating plan.',
        'students' => 'Select Add Student to create a student. Open a student to view fees, attendance and marks.',
        'inquiries' => 'Save admission enquiries with the parent name and mobile number.',
        'staff' => 'Enter teacher and staff names, mobile numbers and salary details.',
        'roles' => 'Control what each role can view and change.',
        'users' => 'Logins are created automatically for students and staff. Suspend a login only when the person leaves.',
        'attendance' => 'Choose the batch and date, mark each student, then save attendance.',
        'staff_attendance' => 'Choose the date and mark staff attendance. This is used for salary.',
        'fees' => 'Find the student, collect the fee and enter the amount received. The receipt is created automatically.',
        'fee_plans' => 'Enter the total fee and number of instalments. Example: Rs 12,000 in 4 instalments.',
        'payments' => 'View and print all receipts here. Cancel a receipt only if it was created by mistake.',
        'salary' => 'Choose the month, review salary, then mark it paid after payment.',
        'expenses' => 'Record class expenses such as rent, electricity and printing.',
        'planner' => 'Plan what each batch will study this month.',
        'homework' => 'Assign homework and track submissions.',
        'materials' => 'Keep notes and files in one place for students.',
        'exams' => 'Create the exam, enter marks, then publish the result.',
        'notices' => 'Write a short notice for students or parents.',
        'activities' => 'Record functions, competitions and class activities.',
        'tours' => 'Create a tour, then add the students who will attend.',
        'seating' => 'Choose the room and batch to create the seating plan.',
        'maintenance' => 'Record repairs and pending work, then mark them done.',
        'reports' => 'Choose the report and date range.',
        'logs' => 'View who made each change. This page is read only.',
        'notifications' => 'Parent messages are stored here. SMS is not sent from this page yet.',
        'settings' => 'Manage the class name and basic settings.',
        'profile' => 'Your name and login details are here.',
        'search' => 'Enter a student name, mobile number or receipt number.',
        'custom_fields' => 'Add extra form fields only when they are needed.',
        'tenants' => 'All tuition classes using this software are listed here.',
        'plans' => 'Price plans for classes are listed here.',
        'subscriptions' => 'View class payments and pending subscriptions.',
        'my_student' => 'Your own fees, receipts, attendance and results.',
        'backup' => 'Download this class backup, or safely add back missing records.',
        'deleted' => 'Restore a deleted record exactly as it was.',
        'student_import' => 'Download the template, fill students, then upload it.',
    ];
    if (!isset($help[$page])) return '';
    return '<div class="pagehelp"><span class="helpicon">' . uiIcon('help') . '</span><div><strong>What to do here:</strong> ' . e($help[$page]) . '</div></div>';
}
function renderHead(string $title): void {
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#10243A">
<link rel="manifest" href="manifest.json">
<link rel="icon" href="assets/icon.png">
<title>' . e($title) . ' | Sanket Tuition Classes</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;500;600;700&family=Noto+Sans+Gujarati:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=20261211l">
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
        $advanced = str_starts_with($gname, 'More') || str_starts_with($gname, 'Settings'); $isActiveGroup = in_array($page, array_column($visible, 0), true); if ($advanced) echo '<details class="nav-more"' . ($isActiveGroup ? ' open' : '') . '><summary>' . e($gname) . '</summary>'; else echo '<div class="navgroup">' . e($gname) . '</div>';
        foreach ($visible as [$slug, $label, $icon]) {
            $active = ($page === $slug) ? ' active' : '';
            echo '<a class="navitem' . $active . '" href="?page=' . $slug . '"><span class="nav-icon">' . uiIcon($slug) . '</span><span class="nav-label">' . e($label) . '</span></a>';
        }
        if ($advanced) echo '</details>';
    }
    $profileSub = (($u['role_name'] ?? '') !== '' && ($u['role_name'] ?? '') !== ($u['name'] ?? '')) ? $u['role_name'] : 'My Profile';
    echo '</nav><div class="sidefoot"><a class="side-profile" href="?page=profile"><span class="side-avatar">' . e(substr($u['name'] ?? 'U', 0, 1)) . '</span><span class="side-user"><strong>' . e($u['name'] ?? '') . '</strong><small>' . e($profileSub) . '</small></span></a><a class="logout-btn" href="?page=logout">' . uiIcon('logout') . '<span>Logout</span></a></div></aside>';
    echo '<div class="main"><header class="topbar">
        <button class="iconbtn" onclick="document.getElementById(\'sidebar\').classList.toggle(\'open\')">' . uiIcon('menu') . '</button>
        <div class="crumb"><strong>' . e($title) . '</strong><span class="tenant-chip">' . e($u['tenant_name'] ?? 'Platform') . ' · ' . e($u['tenant_code'] ?? 'platform') . '</span></div>
        ' . ((function_exists('restrictedRole') && restrictedRole()) ? '' : '<form class="globalsearch" method="get" action="?page=search"><input type="hidden" name="page" value="search"><input name="q" placeholder="Search student, teacher or receipt" value="' . e($_GET['q'] ?? '') . '"></form>') . '
        <label class="lang-switch" title="Language"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></svg><select id="languageSelect" aria-label="Language"><option value="en">EN</option><option value="hi">हिन्दी</option><option value="gu">ગુજરાતી</option></select></label><div class="topactions">
            ' . ((function_exists('restrictedRole') && restrictedRole()) ? '' : '<div class="quickadd"><button class="addbtn" aria-label="Add new" title="Add new" onclick="toggleQuickAdd()">' . uiIcon('plus') . '<span>Add</span></button>
            <div class="quickmenu" id="quickmenu" hidden>
                <a href="?page=students&action=add">Add Student</a>
                <a href="?page=fees&action=collect">Collect Fees</a>
                <a href="?page=attendance">Mark Attendance</a>
                <a href="?page=notices&action=add">Add Notice</a>
            </div></div>
            <a class="iconbtn" href="?page=notifications" title="Messages" aria-label="Messages">' . uiIcon('notifications') . '</a>') . '
            <a class="avatar" href="?page=profile" title="My Profile" aria-label="My Profile">' . e(substr($u['name'] ?? 'U', 0, 1)) . '</a>
        </div></header>';
    echo '<main class="content">';
    $f = getFlash();
    if ($f) echo '<div class="alert alert-' . e($f['type']) . '">' . e($f['msg']) . '</div>';
    echo pageHelp($page);
    $body();
    echo '</main></div></div>';
    // Mobile bottom nav
    if (function_exists('restrictedRole') && restrictedRole()) {
        echo '<nav class="bottomnav">'
            . '<a href="?page=dashboard"' . ($page === 'dashboard' ? ' class="active"' : '') . '>' . uiIcon('dashboard') . '<span>Home</span></a>'
            . '<a href="?page=my_student"' . ($page === 'my_student' ? ' class="active"' : '') . '>' . uiIcon('my_student') . '<span>My Student</span></a>'
            . '<a href="?page=profile"' . ($page === 'profile' ? ' class="active"' : '') . '>' . uiIcon('profile') . '<span>Profile</span></a></nav>';
    } else {
        echo '<nav class="bottomnav">'
            . '<a href="?page=dashboard"' . ($page === 'dashboard' ? ' class="active"' : '') . '>' . uiIcon('dashboard') . '<span>Home</span></a>'
            . '<a href="?page=attendance"' . ($page === 'attendance' ? ' class="active"' : '') . '>' . uiIcon('attendance') . '<span>Attendance</span></a>'
            . '<a href="?page=fees"' . ($page === 'fees' ? ' class="active"' : '') . '>' . uiIcon('fees') . '<span>Fees</span></a>'
            . '<a href="?page=students"' . ($page === 'students' ? ' class="active"' : '') . '>' . uiIcon('students') . '<span>Students</span></a>'
            . '<a href="#" id="morebtn" onclick="openMore(event)">' . uiIcon('more') . '<span>More</span></a></nav>';
    }
    echo '<div class="drawer" id="moredrawer" hidden><div class="drawer-head"><strong>All Features</strong><button type="button" aria-label="Close menu" onclick="closeMore()">' . uiIcon('close') . '</button></div><div class="drawer-body">';
    foreach ($groups as $gname => $items) {
        $advanced = str_starts_with($gname, 'More') || str_starts_with($gname, 'Settings'); $visibleSlugs = array_column($items, 0); if ($advanced) echo '<details class="drawer-more"' . (in_array($page, $visibleSlugs, true) ? ' open' : '') . '><summary>' . e($gname) . '</summary>'; else echo '<h4>' . e($gname) . '</h4>';
        foreach ($items as [$slug, $label, $icon, $perm]) {
            if (can($perm) || $slug === 'dashboard') echo '<a href="?page=' . $slug . '"' . ($page === $slug ? ' class="active"' : '') . '><span class="drawer-icon">' . uiIcon($slug) . '</span><span class="nav-label">' . e($label) . '</span></a>';
        }
        if ($advanced) echo '</details>';
    }
    echo '</div><div class="drawer-foot"><a class="drawer-profile" href="?page=profile"><span class="drawer-icon">' . uiIcon('profile') . '</span><span class="nav-label">My Profile</span></a><a class="logout-btn" href="?page=logout">' . uiIcon('logout') . '<span>Logout</span></a></div></div>';
    echo '<div id="offlineBanner" class="offline" hidden>You are offline. You can view pages, but fees and marks will save only when the internet returns.</div>';
    echo '<div id="react-shell"></div><script src="assets/react.production.min.js?v=18.3.1"></script><script src="assets/react-dom.production.min.js?v=18.3.1"></script><script src="assets/i18n.js?v=20261211l"></script><script src="assets/app.js?v=20261211l"></script></body></html>';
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
    $words=['paid'=>'Paid','present'=>'Present','done'=>'Done','approved'=>'Approved','active'=>'Active','pending'=>'Pending','partial'=>'Partially Paid','late'=>'Late','inprogress'=>'In Progress','open'=>'Pending','absent'=>'Absent','overdue'=>'Overdue','cancelled'=>'Cancelled','closed'=>'Closed','draft'=>'Draft','leave'=>'Leave','halfday'=>'Half Day']; return badge($words[strtolower($status)] ?? ucfirst($status), $map[strtolower($status)] ?? 'info');
}
function emptyState(string $msg, string $cta = ''): string {
    return '<div class="empty"><div class="empty-icon">' . uiIcon('empty') . '</div><p>' . e($msg) . '</p>' . $cta . '</div>';
}
function backLink(string $page, string $label = 'Back to list'): string {
    return '<p><a href="?page=' . e($page) . '">← ' . e($label) . '</a></p>';
}
