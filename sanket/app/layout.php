<?php
// Layout: fixed navy sidebar (desktop), white top bar, mobile bottom nav + More drawer.
function navGroups(): array {
    return [
        'Roz ka kaam' => [
            ['dashboard', 'Home · Aaj ka kaam', '', 'dashboard.view'],
            ['attendance', 'Attendance lagao', '', 'attendance.view'],
            ['fees', 'Fees lo', '', 'fees.view'],
            ['students', 'Students', '', 'students.view'],
            ['inquiries', 'Naya admission', '', 'students.view'],
        ],
        'Log aur paisa' => [
            ['staff', 'Teachers aur staff', '', 'staff.view'],
            ['staff_attendance', 'Teacher attendance', '', 'attendance.view'],
            ['payments', 'Receipts · Rasid', '', 'fees.view'],
            ['salary', 'Staff ki salary', '', 'salary.view'],
            ['expenses', 'Class ka kharcha', '', 'fees.view'],
        ],
        'Padhai' => [
            ['homework', 'Homework', '', 'homework.view'],
            ['exams', 'Exam aur marks', '', 'exams.view'],
            ['notices', 'Notice · Suchna', '', 'notices.view'],
            ['reports', 'Report dekho', '', 'reports.view'],
        ],
        'More · Kabhi kabhi ka kaam' => [
            ['batches', 'Batch aur time', '', 'masters.view'],
            ['masters', 'Class aur subjects', '', 'masters.view'],
            ['fee_plans', 'Fees kitni hai', '', 'fees.view'],
            ['planner', 'Mahine me kya padhana hai', '', 'planner.view'],
            ['materials', 'Notes aur files', '', 'homework.view'],
            ['activities', 'Function aur activity', '', 'activities.view'],
            ['tours', 'Tour aur visit', '', 'activities.view'],
            ['rooms', 'Room aur bench', '', 'bench.view'],
            ['seating', 'Kaun kahan baithega', '', 'bench.view'],
            ['maintenance', 'Repair aur bacha kaam', '', 'maintenance.view'],
            ['notifications', 'Parents ke messages', '', 'notifications.view'],
        ],
        'Settings · Sirf jab zaroorat ho' => [
            ['settings', 'Class ki settings', '', 'settings.view'],
            ['roles', 'Kaun kya dekh sakta hai', '', 'roles.view'],
            ['logs', 'Kisne kya kiya', '', 'logs.view'],
        ],
    ];
}
function platformGroups(): array {
    return [
        'Roz ka kaam' => [
            ['dashboard', 'Home', '', 'dashboard.view'],
            ['tenants', 'Saari tuition classes', '', 'tenants.view'],
            ['plans', 'Price plans', '', 'plans.view'],
            ['subscriptions', 'Class ka payment', '', 'plans.view'],
        ],
        'More · Kabhi kabhi ka kaam' => [
            ['logs', 'Kisne kya kiya', '', 'logs.view'],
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
      'profile'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>',
      'empty'=>'<path d="M3 13h5l2 3h4l2-3h5v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM5 4h14l2 9H3z"/>',
    ];
    return '<svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? $p['dashboard']) . '</svg>';
}
function pageHelp(string $page): string {
    $help = [
        'dashboard' => 'Yahan sirf aaj ka kaam hai. Attendance, fees, student ya naya admission, jo karna hai usi bade button ko dabao.',
        'masters' => 'Ye ek baar ki setting hai. Pehle saal, phir class, phir subject banao. Roz yahan aana zaroori nahi hai.',
        'batches' => 'Batch ka naam aur time likho. Example: Std 8 Morning, 7 se 9 baje.',
        'rooms' => 'Room aur bench ek baar likho. Baithne ki list banate time ye apne aap kaam aayega.',
        'students' => 'Student jodna hai to Student jodo dabao. Kisi naam par dabane se uski fees, attendance aur marks dikhenge.',
        'inquiries' => 'Jo parent admission poochhne aaya, uska naam aur mobile yahan likh lo taaki bhool na jao.',
        'staff' => 'Teacher ya staff ka naam, mobile aur salary yahan likho.',
        'roles' => 'Yahan tay hota hai kaun kya dekh sakta hai. Samajh na aaye to kuch mat badlo.',
        'users' => 'Login student aur teacher jodne par apne aap banta hai. Jo chhod gaya, sirf uska login band karo.',
        'attendance' => 'Batch aur date chuno, har student ke aage Present ya Absent karo, phir Attendance save karo dabao.',
        'staff_attendance' => 'Date chuno aur teacher present hai ya absent, ye bhar do. Salary me ye kaam aayega.',
        'fees' => 'Student dhundho, Fees lo dabao, jitne paise mile wo likho. Rasid apne aap ban jayegi.',
        'fee_plans' => 'Poori fees kitni hai aur parents kitne hisso me denge, ye yahan likho. Example: Rs 12,000, 4 hisse.',
        'payments' => 'Saari rasidein yahan hain. Print karna ho to rasid kholo. Galti se bani ho tabhi cancel karo.',
        'salary' => 'Mahina chuno, salary dekho, phir paise dene ke baad Paid kar do.',
        'expenses' => 'Class ka kharcha likho, jaise kiraya, light bill ya copy kitab.',
        'planner' => 'Is mahine kis batch me kya padhana hai, ye likho.',
        'homework' => 'Homework do, phir kisne kiya aur kisne nahi, ye tick karo.',
        'materials' => 'Notes aur file yahan rakho taaki student ko ek jagah mil jaye.',
        'exams' => 'Pehle exam banao, phir marks bharo. Sab taiyaar ho tab result dikhao.',
        'notices' => 'Students ya parents ke liye chhoti si suchna likho.',
        'activities' => 'Function, competition ya class ki activity yahan likho.',
        'tours' => 'Tour banao, phir jaane wale students jodo.',
        'seating' => 'Room aur batch chuno. Kaun kahan baithega, list apne aap ban jayegi.',
        'maintenance' => 'Jo cheez kharab hai ya kaam bacha hai, yahan likho. Ho jaye to Done kar do.',
        'reports' => 'Kya dekhna hai aur kaun si date se kaun si date tak, ye chuno.',
        'logs' => 'Yahan sirf dekho kisne kya kiya. Kuch badalna nahi hai.',
        'notifications' => 'Parents ke liye rakhe messages yahan hain. Abhi yahan se SMS nahi jata.',
        'settings' => 'Class ka naam aur basic setting yahan hai. Ek baar me ek hi cheez badlo.',
        'profile' => 'Aapka naam aur login yahan hai.',
        'search' => 'Student ka naam, mobile number ya rasid number likho.',
        'custom_fields' => 'Form me extra sawal sirf tab jodo jab sach me zaroorat ho.',
        'tenants' => 'Ye software use karne wali saari tuition classes yahan hain.',
        'plans' => 'Classes ke price plans yahan hain.',
        'subscriptions' => 'Kis class ne paise diye aur kiske bache hain, yahan dekho.',
    ];
    if (!isset($help[$page])) return '';
    return '<div class="pagehelp"><span class="helpicon">' . uiIcon('help') . '</span><div><strong>Yahan kya karna hai:</strong> ' . e($help[$page]) . '</div></div>';
}
function renderHead(string $title): void {
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#10243A">
<link rel="manifest" href="manifest.json">
<link rel="icon" href="assets/icon.png">
<title>' . e($title) . ' | Sanket Tuition Classes</title>
<link rel="stylesheet" href="assets/style.css?v=20261211d">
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
    echo '</nav><div class="sidefoot"><a href="?page=profile">' . e($u['name'] ?? '') . ' · ' . e($u['role_name'] ?? '') . '</a><a href="?page=logout">Logout</a></div></aside>';
    echo '<div class="main"><header class="topbar">
        <button class="iconbtn" onclick="document.getElementById(\'sidebar\').classList.toggle(\'open\')">' . uiIcon('menu') . '</button>
        <div class="crumb"><strong>' . e($title) . '</strong><span class="tenant-chip">' . e($u['tenant_name'] ?? 'Platform') . ' · ' . e($u['tenant_code'] ?? 'platform') . '</span></div>
        <form class="globalsearch" method="get" action="?page=search"><input type="hidden" name="page" value="search"><input name="q" placeholder="Student, teacher ya rasid dhundho" value="' . e($_GET['q'] ?? '') . '"></form>
        <div class="topactions">
            <div class="quickadd"><button class="addbtn" aria-label="Naya kaam jodo" title="Naya kaam jodo" onclick="toggleQuickAdd()">' . uiIcon('plus') . '<span>Add</span></button>
            <div class="quickmenu" id="quickmenu" hidden>
                <a href="?page=students&action=add">Student jodo</a>
                <a href="?page=fees&action=collect">Fees lo</a>
                <a href="?page=attendance">Attendance lagao</a>
                <a href="?page=notices&action=add">Notice likho</a>
            </div></div>
            <a class="iconbtn" href="?page=notifications" title="Messages" aria-label="Messages">' . uiIcon('notifications') . '</a>
            <a class="avatar" href="?page=profile">' . e(substr($u['name'] ?? 'U', 0, 1)) . '</a>
        </div></header>';
    echo '<main class="content">';
    $f = getFlash();
    if ($f) echo '<div class="alert alert-' . e($f['type']) . '">' . e($f['msg']) . '</div>';
    echo pageHelp($page);
    $body();
    echo '</main></div></div>';
    // Mobile bottom nav
    echo '<nav class="bottomnav">'
        . '<a href="?page=dashboard"' . ($page === 'dashboard' ? ' class="active"' : '') . '>' . uiIcon('dashboard') . '<span>Home</span></a>'
        . '<a href="?page=attendance"' . ($page === 'attendance' ? ' class="active"' : '') . '>' . uiIcon('attendance') . '<span>Attendance</span></a>'
        . '<a href="?page=fees"' . ($page === 'fees' ? ' class="active"' : '') . '>' . uiIcon('fees') . '<span>Fees</span></a>'
        . '<a href="?page=students"' . ($page === 'students' ? ' class="active"' : '') . '>' . uiIcon('students') . '<span>Students</span></a>'
        . '<a href="#" id="morebtn" onclick="openMore(event)">' . uiIcon('more') . '<span>More</span></a></nav>';
    echo '<div class="drawer" id="moredrawer" hidden><div class="drawer-head"><strong>Saara kaam</strong><button type="button" aria-label="Menu band karo" onclick="closeMore()">' . uiIcon('close') . '</button></div><div class="drawer-body">';
    foreach ($groups as $gname => $items) {
        $advanced = str_starts_with($gname, 'More') || str_starts_with($gname, 'Settings'); $visibleSlugs = array_column($items, 0); if ($advanced) echo '<details class="drawer-more"' . (in_array($page, $visibleSlugs, true) ? ' open' : '') . '><summary>' . e($gname) . '</summary>'; else echo '<h4>' . e($gname) . '</h4>';
        foreach ($items as [$slug, $label, $icon, $perm]) {
            if (can($perm) || $slug === 'dashboard') echo '<a href="?page=' . $slug . '"' . ($page === $slug ? ' class="active"' : '') . '><span class="drawer-icon">' . uiIcon($slug) . '</span><span>' . e($label) . '</span></a>';
        }
        if ($advanced) echo '</details>';
    }
    echo '</div></div>';
    echo '<div id="offlineBanner" class="offline" hidden>Internet band hai. Dekh sakte ho, par fees aur marks internet aane par hi save honge.</div>';
    echo '<div id="react-shell"></div><script src="assets/react.production.min.js?v=18.3.1"></script><script src="assets/react-dom.production.min.js?v=18.3.1"></script><script src="assets/app.js?v=20261211d"></script></body></html>';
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
    $words=['paid'=>'Paise mil gaye','present'=>'Present','done'=>'Ho gaya','approved'=>'Manzoor','active'=>'Chalu','pending'=>'Bacha hai','partial'=>'Kuch bacha hai','late'=>'Late','inprogress'=>'Chal raha hai','open'=>'Bacha hai','absent'=>'Absent','overdue'=>'Date nikal gayi','cancelled'=>'Cancel','closed'=>'Band','draft'=>'Abhi taiyaar nahi','leave'=>'Chhutti','halfday'=>'Aadha din']; return badge($words[strtolower($status)] ?? ucfirst($status), $map[strtolower($status)] ?? 'info');
}
function emptyState(string $msg, string $cta = ''): string {
    return '<div class="empty"><div class="empty-icon">' . uiIcon('empty') . '</div><p>' . e($msg) . '</p>' . $cta . '</div>';
}
function backLink(string $page, string $label = 'Wapas list par'): string {
    return '<p><a href="?page=' . e($page) . '">← ' . e($label) . '</a></p>';
}
