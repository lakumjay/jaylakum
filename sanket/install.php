<?php
// Sanket Tuition Classes SaaS - one-time installer.
// 1. Creates the database if it does not exist (MySQL only).
// 2. Runs schema.sql (creates all 52 tables).
// 3. Seeds plans, roles, permissions, tenant "sanket", demo users, masters,
//    subjects, batches, rooms, fee plan, grades, demo students, fees, attendance.
// 4. Writes install.lock so it cannot run again by accident.
//    To re-run: delete install.lock (and drop the database first for a clean slate).
// After install, DELETE this file from the server for safety.
require __DIR__ . '/config.php';

$lock = __DIR__ . '/install.lock';
$done = false; $messages = []; $error = '';

function msg(string $m): void { global $messages; $messages[] = $m; }

try {
    if (file_exists($lock)) {
        throw new RuntimeException('Already installed (install.lock exists). Delete install.lock to run the installer again.');
    }
    if (DB_DRIVER === 'sqlite') {
        $pdo = new PDO('sqlite:' . DB_SQLITE_PATH);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // SQLite schema: same file works except AUTO_INCREMENT / ENGINE / ENUM.
        // For local testing use MySQL (MariaDB) as the target; see README.
        throw new RuntimeException('SQLite install is not supported by schema.sql (MySQL syntax). Use local MySQL/MariaDB for testing, or run schema.sql on a MySQL server.');
    }
    // Step 1: create database if missing.
    $pdo = new PDO('mysql:host=' . DB_HOST . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', DB_NAME) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('USE `' . str_replace('`', '', DB_NAME) . '`');
    msg('Database "' . DB_NAME . '" ready.');

    // Step 2: run schema.sql. Strip full-line comments and SET lines first,
    // because a comment line can sit in the same chunk as a CREATE TABLE.
    $sql = file_get_contents(__DIR__ . '/schema.sql');
    if ($sql === false) throw new RuntimeException('schema.sql not found.');
    $clean = [];
    foreach (explode("\n", $sql) as $line) {
        $t = trim($line);
        if (str_starts_with($t, '--') || str_starts_with($t, 'SET ')) continue;
        $clean[] = $line;
    }
    $statements = array_filter(array_map('trim', explode(';', implode("\n", $clean))));
    $n = 0;
    foreach ($statements as $st) {
        if ($st === '') continue;
        $pdo->exec($st);
        $n++;
    }
    msg('Schema installed (' . $n . ' statements).');

    // Step 3: seed data. Helpers use the same PDO connection.
    require __DIR__ . '/app/bootstrap.php'; // db() now connects to the new DB
    require __DIR__ . '/pages/settings.php'; // permissionList(), seedPermissions(), defaultRolePerms()

    $now = date('Y-m-d');
    $year = date('Y');
    $ins = function (string $table, array $cols, array $vals) use ($pdo): int {
        $ph = implode(',', array_fill(0, count($cols), '?'));
        $st = $pdo->prepare('INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . $ph . ')');
        $st->execute($vals);
        return (int)$pdo->lastInsertId();
    };

    // Plans.
    $freeId = $ins('plans', ['name', 'price', 'student_limit', 'duration_days', 'features'], ['Free', 0, 50, 30, 'Up to 50 students, 30 days']);
    $trialId = $ins('plans', ['name', 'price', 'student_limit', 'duration_days', 'features'], ['Trial', 0, 100, 30, 'Full features, 30 days trial']);
    $ins('plans', ['name', 'price', 'student_limit', 'duration_days', 'features'], ['Standard', 4999, 300, 365, 'Up to 300 students, 1 year']);
    $ins('plans', ['name', 'price', 'student_limit', 'duration_days', 'features'], ['Premium', 9999, 1000, 365, 'Unlimited-ish, 1000 students, 1 year']);
    msg('Plans seeded: Free, Trial, Standard, Premium.');

    // Roles (platform level: tenant_id NULL, shared by all classes).
    $roleIds = [];
    foreach (['Super Admin' => 'super-admin', 'Class Admin' => 'class-admin', 'Teacher' => 'teacher', 'Accountant' => 'accountant', 'Student' => 'student', 'Parent' => 'parent'] as $name => $slug) {
        $roleIds[$slug] = $ins('roles', ['tenant_id', 'name', 'slug'], [null, $name, $slug]);
    }
    seedPermissions();
    foreach ($roleIds as $slug => $rid) {
        foreach (defaultRolePerms($slug) as $pname) {
            $p = q1('SELECT id FROM permissions WHERE name=?', [$pname]);
            if ($p) execSql('INSERT IGNORE INTO role_permissions (tenant_id, role_id, permission_id) VALUES (NULL,?,?)', [$rid, $p['id']]);
        }
    }
    msg('Roles and permissions seeded (matrix from Flow PDF section 3).');

    // Tenant: Sanket Tuition Classes, code "sanket".
    $tenantId = $ins('tenants', ['name', 'code', 'owner_name', 'mobile', 'email', 'plan_id', 'expiry_date', 'student_limit', 'status', 'address'],
        ['Sanket Tuition Classes', 'sanket', 'Sanket', '9876543210', 'sanket@jaylakum.com', $trialId, date('Y-m-d', strtotime('+30 days')), 100, 'active', 'Sanket Tuition Classes']);
    $ins('subscriptions', ['tenant_id', 'plan_id', 'start_date', 'end_date', 'amount', 'status'], [$tenantId, $trialId, $now, date('Y-m-d', strtotime('+30 days')), 0, 'active']);
    msg('Tenant "sanket" created (Trial plan, 30 days).');

    $mkUser = function (string $login, string $name, string $pass, string $roleSlug, ?int $tid, ?string $mobile = null) use ($ins, $roleIds): int {
        return $ins('users', ['tenant_id', 'role_id', 'name', 'login_id', 'mobile', 'password_hash'],
            [$tid, $roleIds[$roleSlug], $name, $login, $mobile, password_hash($pass, PASSWORD_DEFAULT)]);
    };
    // Super admin logs in with class code "platform".
    $superId = $mkUser('admin', 'Super Admin', 'admin1234', 'super-admin', null);
    // Class admin logs in with class code "sanket".
    $adminId = $mkUser('admin', 'Class Admin', 'admin1234', 'class-admin', $tenantId, '9876543210');
    msg('Super admin and class admin created (login: admin / admin1234).');

    // Masters.
    $yearId = $ins('academic_years', ['tenant_id', 'name', 'start_date', 'end_date', 'is_current'], [$tenantId, $year . '-' . ($year + 1), $year . '-04-01', ($year + 1) . '-03-31', 1]);
    $branchId = $ins('branches', ['tenant_id', 'name', 'address'], [$tenantId, 'Main Branch', 'Sanket Tuition Classes']);
    $medGuj = $ins('mediums', ['tenant_id', 'name'], [$tenantId, 'Gujarati']);
    $medEng = $ins('mediums', ['tenant_id', 'name'], [$tenantId, 'English']);
    $stdIds = [];
    for ($i = 1; $i <= 11; $i++) {
        $stdIds[$i] = $ins('standards', ['tenant_id', 'name', 'sort_order'], [$tenantId, 'Std ' . $i, $i]);
    }
    $streamIds = [];
    foreach (['Arts' => $stdIds[11], 'Commerce' => $stdIds[11], 'Science' => $stdIds[11]] as $sname => $sid) {
        $streamIds[$sname] = $ins('streams', ['tenant_id', 'standard_id', 'name'], [$tenantId, $sid, $sname]);
    }
    msg('Masters seeded: academic year, branch, mediums, Std 1-11, streams Arts/Commerce/Science.');

    // Subjects.
    $subjIds = [];
    $mkSubj = function (string $name, string $code, ?int $std, ?int $stream) use ($ins, $tenantId, &$subjIds): int {
        return $subjIds[$code] = $ins('subjects', ['tenant_id', 'standard_id', 'stream_id', 'name', 'code'], [$tenantId, $std, $stream, $name, $code]);
    };
    $mkSubj('Maths', 'MATH', $stdIds[10], null);
    $mkSubj('Science', 'SCI', $stdIds[10], null);
    $mkSubj('English', 'ENG', $stdIds[10], null);
    $mkSubj('Gujarati', 'GUJ', $stdIds[10], null);
    $mkSubj('Social Science', 'SS', $stdIds[10], null);
    $mkSubj('Physics', 'PHY', $stdIds[11], $streamIds['Science']);
    $mkSubj('Chemistry', 'CHEM', $stdIds[11], $streamIds['Science']);
    $mkSubj('Biology', 'BIO', $stdIds[11], $streamIds['Science']);
    $mkSubj('Accountancy', 'ACC', $stdIds[11], $streamIds['Commerce']);
    $mkSubj('Economics', 'ECO', $stdIds[11], $streamIds['Commerce']);
    $mkSubj('Business Studies', 'BUS', $stdIds[11], $streamIds['Commerce']);
    msg('Subjects seeded.');

    // Batches and rooms.
    $batch10 = $ins('batches', ['tenant_id', 'academic_year_id', 'branch_id', 'medium_id', 'standard_id', 'name', 'start_time', 'end_time', 'capacity'],
        [$tenantId, $yearId, $branchId, $medEng, $stdIds[10], 'Std 10 - A (Morning)', '07:00', '09:00', 30]);
    $batch11Sci = $ins('batches', ['tenant_id', 'academic_year_id', 'branch_id', 'medium_id', 'standard_id', 'stream_id', 'name', 'start_time', 'end_time', 'capacity'],
        [$tenantId, $yearId, $branchId, $medEng, $stdIds[11], $streamIds['Science'], 'Std 11 Science - A', '09:00', '11:00', 30]);
    $batch11Com = $ins('batches', ['tenant_id', 'academic_year_id', 'branch_id', 'medium_id', 'standard_id', 'stream_id', 'name', 'start_time', 'end_time', 'capacity'],
        [$tenantId, $yearId, $branchId, $medEng, $stdIds[11], $streamIds['Commerce'], 'Std 11 Commerce - A', '11:00', '13:00', 30]);
    $room1 = $ins('rooms', ['tenant_id', 'branch_id', 'name', 'rows_count', 'cols_count', 'seats_per_bench'], [$tenantId, $branchId, 'Room 1', 5, 4, 2]);
    $room2 = $ins('rooms', ['tenant_id', 'branch_id', 'name', 'rows_count', 'cols_count', 'seats_per_bench'], [$tenantId, $branchId, 'Room 2', 4, 4, 2]);
    foreach ([$room1, $room2] as $rid) {
        $room = q1('SELECT rows_count, cols_count, seats_per_bench FROM rooms WHERE id=?', [$rid]);
        for ($r = 1; $r <= (int)$room['rows_count']; $r++) {
            for ($c = 1; $c <= (int)$room['cols_count']; $c++) {
                $ins('benches', ['tenant_id', 'room_id', 'bench_no', 'row_no', 'col_no', 'seats'], [$tenantId, $rid, 'R' . $r . 'C' . $c, $r, $c, (int)$room['seats_per_bench']]);
            }
        }
    }
    msg('Batches and rooms seeded (benches generated).');

    // Fee heads, plan, installments, grades.
    $fhTuition = $ins('fee_heads', ['tenant_id', 'name'], [$tenantId, 'Tuition']);
    $ins('fee_heads', ['tenant_id', 'name'], [$tenantId, 'Admission']);
    $ins('fee_heads', ['tenant_id', 'name'], [$tenantId, 'Material']);
    $planId = $ins('fee_plans', ['tenant_id', 'fee_head_id', 'name', 'standard_id', 'total_amount', 'installments_count'], [$tenantId, $fhTuition, 'Std 10 Tuition 2026-27', $stdIds[10], 12000, 4]);
    for ($i = 1; $i <= 4; $i++) {
        $ins('fee_plan_installments', ['tenant_id', 'fee_plan_id', 'installment_no', 'amount', 'due_date'], [$tenantId, $planId, $i, 3000, date('Y-m-d', strtotime($year . '-04-01 +' . (($i - 1) * 3) . ' months'))]);
    }
    foreach ([['A+', 90, 100], ['A', 80, 89.99], ['B', 70, 79.99], ['C', 60, 69.99], ['D', 50, 59.99], ['F', 0, 49.99]] as [$g, $mn, $mx]) {
        $ins('grades', ['tenant_id', 'grade', 'min_marks', 'max_marks'], [$tenantId, $g, $mn, $mx]);
    }
    msg('Fee plan (Rs 12,000 in 4 installments) and grade master seeded.');

    // Demo teacher.
    $teacherStaffId = $ins('staff', ['tenant_id', 'staff_code', 'name', 'mobile', 'email', 'type', 'joining_date', 'salary_type', 'rate'],
        [$tenantId, 'STF-0001', 'Demo Teacher', '9876500001', 'teacher@sanket.demo', 'teacher', $now, 'monthly', 15000]);
    $teacherLoginId = 'teacher.' . $teacherStaffId;
    $teacherUserId = $mkUser($teacherLoginId, 'Demo Teacher', 'teacher123', 'teacher', $tenantId, '9876500001');
    execSql('UPDATE staff SET user_id=? WHERE id=?', [$teacherUserId, $teacherStaffId]);
    execSql('INSERT INTO staff_subjects (tenant_id, staff_id, subject_id, batch_id) VALUES (?,?,?,?)', [$tenantId, $teacherStaffId, $subjIds['MATH'], $batch10]);
    execSql('INSERT INTO salary_structures (tenant_id, staff_id, salary_type, rate) VALUES (?,?,?,?)', [$tenantId, $teacherStaffId, 'monthly', 15000]);
    msg('Demo teacher created: login ' . $teacherLoginId . ' / teacher123.');

    // Demo students (3, Std 10 A), with parent logins, enrollments, fees, one payment, attendance.
    $demoStudents = [
        ['Aarav Patel', 'Male', '2011-05-10', 'Ramesh Patel', '9876500002'],
        ['Meera Shah', 'Female', '2011-08-22', 'Kiran Shah', '9876500003'],
        ['Jay Desai', 'Male', '2011-02-14', 'Nilesh Desai', '9876500004'],
    ];
    $n = 0;
    foreach ($demoStudents as [$sname, $gender, $dob, $pname, $pmob]) {
        $n++;
        $adm = 'SCT-' . $year . '-' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
        $sid = $ins('students', ['tenant_id', 'admission_no', 'full_name', 'gender', 'dob', 'standard_id', 'batch_id', 'medium_id', 'branch_id', 'parent_name', 'parent_mobile', 'address', 'joining_date'],
            [$tenantId, $adm, $sname, $gender, $dob, $stdIds[10], $batch10, $medEng, $branchId, $pname, $pmob, 'Demo address, Botad', $now]);
        $ins('enrollments', ['tenant_id', 'student_id', 'batch_id', 'academic_year_id'], [$tenantId, $sid, $batch10, $yearId]);
        $sLogin = strtolower(str_replace(' ', '.', $sname)) . '.' . $sid;
        $sUser = $mkUser($sLogin, $sname, 'student123', 'student', $tenantId);
        $pLogin = 'parent.' . $sid;
        $pUser = $mkUser($pLogin, $pname, 'parent123', 'parent', $tenantId, $pmob);
        execSql('UPDATE students SET user_id=? WHERE id=?', [$sUser, $sid]);
        $ins('guardians', ['tenant_id', 'student_id', 'name', 'relation', 'mobile', 'user_id'], [$tenantId, $sid, $pname, 'Parent', $pmob, $pUser]);
        // Fee installments for this student.
        $feeIds = [];
        for ($i = 1; $i <= 4; $i++) {
            $feeIds[$i] = $ins('student_fees', ['tenant_id', 'student_id', 'fee_plan_id', 'installment_no', 'amount', 'due_date'], [$tenantId, $sid, $planId, $i, 3000, date('Y-m-d', strtotime($year . '-04-01 +' . (($i - 1) * 3) . ' months'))]);
        }
        // First student pays installment 1 in full (demo receipt).
        if ($n === 1) {
            $rcp = 'RCP-' . date('Ymd') . '-0001';
            execSql('INSERT INTO payments (tenant_id, student_fee_id, student_id, receipt_no, amount, mode, pay_date, created_by) VALUES (?,?,?,?,?,?,?,?)',
                [$tenantId, $feeIds[1], $sid, $rcp, 3000, 'cash', $now, $adminId]);
            execSql('UPDATE student_fees SET paid_amount=3000, status="paid" WHERE id=?', [$feeIds[1]]);
        }
        // Attendance: last 7 days, present except day 3 absent for student 2.
        for ($d = 6; $d >= 0; $d--) {
            $date = date('Y-m-d', strtotime('-' . $d . ' days'));
            $status = ($n === 2 && $d === 3) ? 'absent' : 'present';
            execSql('INSERT INTO student_attendance (tenant_id, student_id, batch_id, att_date, session, status, created_by) VALUES (?,?,?,?,?,?,?)',
                [$tenantId, $sid, $batch10, $date, 'morning', $status, $adminId]);
        }
        msg('Demo student ' . $n . ': ' . $sname . ' (' . $adm . ') — student login ' . $sLogin . ' / student123, parent login ' . $pLogin . ' / parent123.');
    }

    // Demo notice.
    $ins('notices', ['tenant_id', 'title', 'message', 'audience', 'publish_date'], [$tenantId, 'Welcome to Sanket Tuition Classes', 'DEMO notice: classes start on time. This is seed data, not a real notice.', 'all', $now]);

    // Lock the installer.
    file_put_contents($lock, 'Installed on ' . date('Y-m-d H:i:s') . ' by install.php' . PHP_EOL);
    $done = true;
    msg('Installer locked (install.lock created). Delete install.php from the server for safety.');
} catch (Throwable $e) {
    $error = $e->getMessage();
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Sanket Installer</title>
<style>body{font-family:system-ui,sans-serif;max-width:720px;margin:40px auto;padding:0 16px;color:#172033}h1{color:#172554}.ok{color:#16A34A}.err{color:#DC2626;background:#FEE2E2;padding:12px;border-radius:8px}li{margin:6px 0}.card{border:1px solid #E2E8F0;border-radius:16px;padding:20px;background:#F8FAFC}code{background:#E2E8F0;padding:2px 6px;border-radius:4px}</style>
</head><body>
<h1>Sanket Tuition Classes — Installer</h1>
<?php if ($error): ?>
    <p class="err">Install failed: <?= htmlspecialchars($error) ?></p>
    <p>Fix the problem and run install.php again. If tables were partly created, drop the database first.</p>
<?php else: ?>
    <p class="ok"><strong>Install complete.</strong></p>
    <ul><?php foreach ($messages as $m): ?><li><?= htmlspecialchars($m) ?></li><?php endforeach; ?></ul>
    <div class="card"><h2>Demo logins (change all passwords after first login)</h2>
    <p><strong>Super admin</strong> — class code <code>platform</code>, login <code>admin</code>, password <code>admin1234</code></p>
    <p><strong>Class admin</strong> — class code <code>sanket</code>, login <code>admin</code>, password <code>admin1234</code></p>
    <p><strong>Demo teacher</strong> — class code <code>sanket</code>, login <code>teacher.1</code>, password <code>teacher123</code></p>
    <p><strong>Demo student</strong> — class code <code>sanket</code>, login <code>aarav.patel.1</code>, password <code>student123</code></p>
    <p><strong>Demo parent</strong> — class code <code>sanket</code>, login <code>parent.1</code>, password <code>parent123</code></p>
    <p><a href="index.php?page=login">Go to login →</a></p></div>
<?php endif; ?>
</body></html>
