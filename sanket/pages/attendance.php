<?php
// Student attendance: class + date + session, default all Present, mark exceptions, save, parent notification.
// Staff/labour attendance: check in/out, hours, admin approve, used in salary.
function pageAttendance(): void {
    $tid = tenantId();
    requirePerm('attendance.view');
    $batchId = (int)($_GET['batch_id'] ?? 0);
    $date = $_GET['date'] ?? date('Y-m-d');
    $session = $_GET['session'] ?? 'morning';
    if ($date > date('Y-m-d')) $date = date('Y-m-d');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf(); requirePerm('attendance.create');
        $batchId = (int)($_POST['batch_id'] ?? 0);
        $date = $_POST['date'] ?? date('Y-m-d');
        $session = $_POST['session'] ?? 'morning';
        $subjectId = (int)($_POST['subject_id'] ?? 0) ?: null;
        $statuses = $_POST['status'] ?? [];
        $remarks = $_POST['remark'] ?? [];
        $absent = 0;
        foreach ($statuses as $sid => $st) {
            if (!in_array($st, ['present', 'absent', 'late', 'leave'], true)) continue;
            execSql('INSERT INTO student_attendance (tenant_id, student_id, batch_id, subject_id, att_date, session, status, remark, created_by) VALUES (?,?,?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE status=VALUES(status), remark=VALUES(remark)',
                [$tid, (int)$sid, $batchId, $subjectId, $date, $session, $st, $remarks[$sid] ?? null, currentUser()['id']]);
            if ($st === 'absent') {
                $absent++;
                $stu = q1('SELECT full_name, parent_name, parent_mobile FROM students WHERE id=?', [(int)$sid]);
                if ($stu) notify($tid, null, (int)$sid, 'Attendance: Absent', 'Dear ' . $stu['parent_name'] . ', your child ' . $stu['full_name'] . ' was marked Absent on ' . ddmmyyyy($date) . ' (' . $session . ' session).', 'attendance_absent');
            }
        }
        logActivity('save', 'student_attendance', null, 'Batch ' . $batchId . ' ' . $date . ' ' . $session . ': ' . count($statuses) . ' marked, ' . $absent . ' absent');
        flash('success', 'Attendance saved for ' . count($statuses) . ' students. ' . $absent . ' absent parent notifications logged.');
        header('Location: ?page=attendance&batch_id=' . $batchId . '&date=' . $date . '&session=' . $session); exit;
    }
    renderLayout('Student Attendance', 'attendance', function () use ($tid, $batchId, $date, $session) {
        $batches = options('batches');
        echo '<div class="card"><form method="get" class="formgrid"><input type="hidden" name="page" value="attendance">
            <div class="field"><label>Batch / Class *</label><select name="batch_id" required>' . selectOptions($batches, $batchId) . '</select></div>
            <div class="field"><label>Date *</label><input type="date" name="date" value="' . e($date) . '" max="' . date('Y-m-d') . '" required></div>
            <div class="field"><label>Session *</label><select name="session">' . selectOptions([['id' => 'morning', 'label' => 'Morning'], ['id' => 'afternoon', 'label' => 'Afternoon'], ['id' => 'evening', 'label' => 'Evening'], ['id' => 'full', 'label' => 'Full day']], $session) . '</select></div>
            <div class="field"><label>Subject</label><select name="subject_id">' . selectOptions(options('subjects'), (int)($_GET['subject_id'] ?? 0)) . '</select></div>
            <div class="field full"><button class="btn btn-primary">Load students</button></div></form></div>';
        if (!$batchId) return;
        $students = q('SELECT id, full_name, admission_no FROM students WHERE batch_id=? AND tenant_id=? AND status="active" AND deleted_at IS NULL ORDER BY full_name', [$batchId, $tid]);
        if (!$students) { echo emptyState('No active students in this batch.'); return; }
        $existing = [];
        foreach (q('SELECT student_id, status, remark FROM student_attendance WHERE batch_id=? AND att_date=? AND session=? AND tenant_id=? AND deleted_at IS NULL', [$batchId, $date, $session, $tid]) as $r) $existing[$r['student_id']] = $r;
        echo '<div class="card" style="margin-top:16px"><h2>' . count($students) . ' students · ' . ddmmyyyy($date) . ' · ' . e(ucfirst($session)) . '</h2>
        <p><button class="btn btn-sm" type="button" onclick="attSetAll(\'present\')">All Present</button> <button class="btn btn-sm" type="button" onclick="attSetAll(\'absent\')">All Absent</button> <span id="attSummary" class="muted small"></span></p>
        <form method="post"><input type="hidden" name="csrf" value="' . csrf() . '">
        <input type="hidden" name="batch_id" value="' . $batchId . '"><input type="hidden" name="date" value="' . e($date) . '"><input type="hidden" name="session" value="' . e($session) . '">
        <input type="hidden" name="subject_id" value="' . (int)($_GET['subject_id'] ?? 0) . '">
        <div class="tablewrap"><table><thead><tr><th>Student</th><th>Status</th><th>Remark</th></tr></thead><tbody>';
        foreach ($students as $s) {
            $cur = $existing[$s['id']]['status'] ?? 'present';
            echo '<tr><td>' . e($s['full_name']) . '<br><span class="muted small">' . e($s['admission_no']) . '</span></td>
            <td><select class="att-status" name="status[' . (int)$s['id'] . ']">' . selectOptions([['id' => 'present', 'label' => 'Present'], ['id' => 'absent', 'label' => 'Absent'], ['id' => 'late', 'label' => 'Late'], ['id' => 'leave', 'label' => 'Leave']], $cur) . '</select></td>
            <td><input name="remark[' . (int)$s['id'] . ']" value="' . e($existing[$s['id']]['remark'] ?? '') . '" maxlength="200" placeholder="Remark (optional)"></td></tr>';
        }
        echo '</tbody></table></div><p style="margin-top:12px"><button class="btn btn-primary">Save attendance</button> <span class="muted small">Absent students trigger a parent notification in the notification log.</span></p></form></div>';
    });
}

function pageStaffAttendance(): void {
    $tid = tenantId();
    requirePerm('attendance.view');
    $date = $_GET['date'] ?? date('Y-m-d');
    if ($date > date('Y-m-d')) $date = date('Y-m-d');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf(); requirePerm('attendance.create');
        $date = $_POST['date'] ?? date('Y-m-d');
        foreach ((array)($_POST['staff'] ?? []) as $sid => $row) {
            $in = $row['check_in'] ?: null; $out = $row['check_out'] ?: null;
            $hours = null;
            if ($in && $out && $out > $in) {
                $hours = round((strtotime($out) - strtotime($in)) / 3600, 2);
                if (($row['status'] ?? '') === 'halfday') $hours = $hours / 2;
            }
            execSql('INSERT INTO staff_attendance (tenant_id, staff_id, att_date, shift, check_in, check_out, hours, status, work_detail, daily_wage, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE check_in=VALUES(check_in), check_out=VALUES(check_out), hours=VALUES(hours), status=VALUES(status), work_detail=VALUES(work_detail), daily_wage=VALUES(daily_wage)',
                [$tid, (int)$sid, $date, 'full', $in, $out, $hours, $row['status'] ?? 'present', $row['work_detail'] ?? null, $row['daily_wage'] !== '' ? (float)$row['daily_wage'] : null, currentUser()['id']]);
        }
        logActivity('save', 'staff_attendance', null, 'Staff attendance ' . $date);
        flash('success', 'Staff attendance saved for ' . $date . '.');
        header('Location: ?page=staff_attendance&date=' . $date); exit;
    }
    renderLayout('Staff Attendance', 'staff_attendance', function () use ($tid, $date) {
        echo '<div class="card"><form method="get" class="formgrid"><input type="hidden" name="page" value="staff_attendance">
            <div class="field"><label>Date *</label><input type="date" name="date" value="' . e($date) . '" max="' . date('Y-m-d') . '" required></div>
            <div class="field"><label>&nbsp;</label><button class="btn btn-primary">Load staff</button></div></form></div>';
        $staff = q('SELECT * FROM staff WHERE tenant_id=? AND status="active" AND deleted_at IS NULL ORDER BY name', [$tid]);
        if (!$staff) { echo emptyState('No active staff.'); return; }
        $existing = [];
        foreach (q('SELECT * FROM staff_attendance WHERE att_date=? AND tenant_id=? AND deleted_at IS NULL', [$date, $tid]) as $r) $existing[$r['staff_id']] = $r;
        echo '<form method="post"><input type="hidden" name="csrf" value="' . csrf() . '"><input type="hidden" name="date" value="' . e($date) . '">
        <div class="card" style="margin-top:16px"><div class="tablewrap"><table><thead><tr><th>Staff</th><th>Type</th><th>Status</th><th>Check in</th><th>Check out</th><th>Work detail (labour)</th><th>Daily wage</th></tr></thead><tbody>';
        foreach ($staff as $s) {
            $ex = $existing[$s['id']] ?? [];
            echo '<tr><td>' . e($s['name']) . '</td><td>' . e($s['type']) . '</td>
            <td><select name="staff[' . (int)$s['id'] . '][status]">' . selectOptions([['id' => 'present', 'label' => 'Present'], ['id' => 'absent', 'label' => 'Absent'], ['id' => 'halfday', 'label' => 'Half day'], ['id' => 'leave', 'label' => 'Leave']], $ex['status'] ?? 'present') . '</select></td>
            <td><input type="time" name="staff[' . (int)$s['id'] . '][check_in]" value="' . e($ex['check_in'] ?? '') . '"></td>
            <td><input type="time" name="staff[' . (int)$s['id'] . '][check_out]" value="' . e($ex['check_out'] ?? '') . '"></td>
            <td><input name="staff[' . (int)$s['id'] . '][work_detail]" value="' . e($ex['work_detail'] ?? '') . '" maxlength="300"></td>
            <td><input type="number" step="0.01" name="staff[' . (int)$s['id'] . '][daily_wage]" value="' . e((string)($ex['daily_wage'] ?? '')) . '"></td></tr>';
        }
        echo '</tbody></table></div><p style="margin-top:12px"><button class="btn btn-primary">Save staff attendance</button> <span class="muted small">Hours are calculated from check in/out and used in salary.</span></p></div></form>';
    });
}
