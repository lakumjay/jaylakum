<?php
// Sanket Tuition Classes SaaS - front controller / router.
// Plain PHP, no framework. Every request comes here as ?page=slug.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';
require __DIR__ . '/app/crud.php';
require __DIR__ . '/app/export.php';

require __DIR__ . '/pages/auth.php';
require __DIR__ . '/pages/dashboard.php';
require __DIR__ . '/pages/masters.php';
require __DIR__ . '/pages/students.php';
require __DIR__ . '/pages/staff.php';
require __DIR__ . '/pages/fees.php';
require __DIR__ . '/pages/attendance.php';
require __DIR__ . '/pages/exams.php';
require __DIR__ . '/pages/learning.php';
require __DIR__ . '/pages/activities.php';
require __DIR__ . '/pages/ops.php';
require __DIR__ . '/pages/reports.php';
require __DIR__ . '/pages/settings.php';
require __DIR__ . '/pages/data.php';

// Map every nav slug to its page function.
$routes = [
    'login' => 'pageLogin', 'forgot' => 'pageForgot', 'logout' => 'pageLogout', 'profile' => 'pageProfile',
    'dashboard' => 'pageDashboard',
    'masters' => 'pageMasters', 'batches' => 'pageBatches', 'rooms' => 'pageRooms',
    'students' => 'pageStudents', 'inquiries' => 'pageInquiries',
    'staff' => 'pageStaff',
    'fees' => 'pageFees', 'fee_plans' => 'pageFeePlans', 'payments' => 'pagePayments',
    'attendance' => 'pageAttendance', 'staff_attendance' => 'pageStaffAttendance',
    'exams' => 'pageExams',
    'planner' => 'pagePlanner', 'homework' => 'pageHomework', 'materials' => 'pageMaterials', 'notices' => 'pageNotices',
    'activities' => 'pageActivities', 'tours' => 'pageTours', 'seating' => 'pageSeating',
    'maintenance' => 'pageMaintenance', 'expenses' => 'pageExpenses',
    'salary' => 'pageSalary',
    'reports' => 'pageReports',
    'roles' => 'pageRoles', 'custom_fields' => 'pageCustomFields', 'users' => 'pageUsers',
    'tenants' => 'pageTenants', 'plans' => 'pagePlans', 'subscriptions' => 'pageSubscriptions',
    'notifications' => 'pageNotifications', 'logs' => 'pageLogs', 'search' => 'pageSearch', 'settings' => 'pageSettings',
    'my_student' => 'pageMyStudent', 'backup' => 'pageBackup', 'deleted' => 'pageDeleted', 'student_import' => 'pageStudentImport',
];

$page = $_GET['page'] ?? 'dashboard';
if (!isset($routes[$page])) { http_response_code(404); echo 'Page not found: ' . e($page); exit; }

// Auth pages are public; everything else needs a logged-in user.
if (!in_array($page, ['login', 'forgot'], true)) {
    requireLogin();
    $user = currentUser();
    if ($user && in_array($user['status'], ['locked', 'suspended'], true)) {
        session_destroy();
        header('Location: ?page=login&error=locked'); exit;
    }
    // Own-data guard: whatever permissions a student/parent role was given,
    // the server only ever lets them reach their dashboard, their own student
    // page and their profile. Lists, fees, attendance, results, search and
    // exports of the whole class are unreachable, not just hidden.
    if ($user && restrictedRole() && !in_array($page, ['dashboard', 'my_student', 'profile', 'logout'], true)) {
        header('Location: ?page=my_student'); exit;
    }
}

// Run the page. Output is buffered: pages that render their own layout pass
// through untouched; pages that echo a bare fragment (CRUD lists, simple list
// pages) are wrapped in the app layout here so every page gets the sidebar,
// top bar and mobile nav.
ob_start();
call_user_func($routes[$page]);
$html = (string)ob_get_clean();
if (trim($html) !== '' && stripos($html, '<!DOCTYPE html>') === false) {
    $title = ucwords(str_replace('_', ' ', $page));
    renderLayout($title, $page, function () use ($html) { echo $html; });
} else {
    echo $html;
}
