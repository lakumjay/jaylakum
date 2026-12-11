<?php
// Exams: create -> schedule -> marks entry -> verify -> publish -> student/parent view -> marksheet print.
function pageExams(): void {
    $action = $_GET['action'] ?? 'list';
    $tid = tenantId();
    if ($action === 'marks' && ($eid = (int)($_GET['id'] ?? 0))) {
        requirePerm('exams.edit');
        $exam = q1('SELECT e.*, b.name AS batch_name, s.name AS subject_name FROM exams e LEFT JOIN batches b ON b.id=e.batch_id LEFT JOIN subjects s ON s.id=e.subject_id WHERE e.id=? AND e.tenant_id=? AND e.deleted_at IS NULL', [$eid, $tid]);
        if (!$exam) { flash('error', 'Exam nahi mila.'); header('Location: ?page=exams'); exit; }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCsrf();
            if ($exam['is_published']) { flash('error', 'Result dikh chuka hai. Marks badalne se pehle result chhupao.'); }
            else {
                foreach ((array)($_POST['marks'] ?? []) as $sid => $m) {
                    $absent = !empty($_POST['absent'][$sid]);
                    $obt = $absent ? null : (trim((string)$m) === '' ? null : (float)$m);
                    if ($obt !== null && ($obt < 0 || $obt > (float)$exam['total_marks'])) continue; // invalid marks skipped, never saved
                    $grade = $absent || $obt === null ? null : gradeFor($obt, (float)$exam['total_marks'], $tid);
                    execSql('INSERT INTO exam_marks (tenant_id, exam_id, student_id, obtained_marks, is_absent, grade, created_by) VALUES (?,?,?,?,?,?,?)
                        ON DUPLICATE KEY UPDATE obtained_marks=VALUES(obtained_marks), is_absent=VALUES(is_absent), grade=VALUES(grade)',
                        [$tid, $eid, (int)$sid, $obt, $absent ? 1 : 0, $grade, currentUser()['id']]);
                }
                logActivity('marks', 'exams', $eid, 'Marks entered for exam ' . $exam['name']);
                flash('success', 'Marks saved.');
            }
            header('Location: ?page=exams&action=marks&id=' . $eid); exit;
        }
        $students = q('SELECT id, full_name, admission_no FROM students WHERE batch_id=? AND tenant_id=? AND status="active" AND deleted_at IS NULL ORDER BY full_name', [$exam['batch_id'], $tid]);
        $marks = [];
        foreach (q('SELECT * FROM exam_marks WHERE exam_id=? AND tenant_id=? AND deleted_at IS NULL', [$eid, $tid]) as $r) $marks[$r['student_id']] = $r;
        renderLayout('Marks Entry', 'exams', function () use ($exam, $students, $marks, $eid) {
            echo backLink('exams');
            echo '<div class="card"><h2>' . e($exam['name']) . ' — ' . e($exam['batch_name'] ?? '') . ' · ' . e($exam['subject_name'] ?? '') . '</h2>
            <p>Date ' . ddmmyyyy($exam['exam_date']) . ' · Total ' . e((string)$exam['total_marks']) . ' · Passing ' . e((string)$exam['passing_marks']) . ' · ' . ($exam['is_published'] ? statusBadge('published') : badge('Draft', 'muted')) . '</p>
            <form method="post">' . csrfField() . '<div class="tablewrap"><table><thead><tr><th>Student</th><th>Obtained marks</th><th>Absent</th><th>Grade</th></tr></thead><tbody>';
            foreach ($students as $s) {
                $mk = $marks[$s['id']] ?? [];
                echo '<tr><td>' . e($s['full_name']) . '<br><span class="muted small">' . e($s['admission_no']) . '</span></td>
                <td><input type="number" step="0.01" min="0" max="' . e((string)$exam['total_marks']) . '" name="marks[' . (int)$s['id'] . ']" value="' . e((string)($mk['obtained_marks'] ?? '')) . '"' . ($exam['is_published'] ? ' disabled' : '') . '></td>
                <td><input type="checkbox" name="absent[' . (int)$s['id'] . ']" value="1"' . (!empty($mk['is_absent']) ? ' checked' : '') . ($exam['is_published'] ? ' disabled' : '') . '></td>
                <td>' . e($mk['grade'] ?? '-') . '</td></tr>';
            }
            echo '</tbody></table></div>';
            if (!$exam['is_published']) echo '<p style="margin-top:12px"><button class="btn btn-primary">Save marks</button></p>';
            echo '</form>';
            echo '<p><a class="btn" href="?page=exams&action=publish&id=' . $eid . '" onclick="return confirm(\'Publish result? Students and parents will see it.\')">Publish result</a> <a class="btn" href="?page=exams&action=marksheet&id=' . $eid . '">Print marksheet</a></p></div>';
        });
        return;
    }
    if ($action === 'publish' && ($eid = (int)($_GET['id'] ?? 0))) {
        requirePerm('exams.edit');
        $exam = q1('SELECT * FROM exams WHERE id=? AND tenant_id=? AND deleted_at IS NULL', [$eid, $tid]);
        $students = q('SELECT id FROM students WHERE batch_id=? AND tenant_id=? AND status="active" AND deleted_at IS NULL', [$exam['batch_id'], $tid]);
        $entered = (int)(q1('SELECT COUNT(*) c FROM exam_marks WHERE exam_id=? AND tenant_id=? AND deleted_at IS NULL', [$eid, $tid])['c'] ?? 0);
        if ($entered < count($students)) flash('error', 'Cannot publish: marks entered for ' . $entered . ' of ' . count($students) . ' students. Enter all marks first.');
        else {
            execSql('UPDATE exams SET is_published=1 WHERE id=?', [$eid]);
            logActivity('publish', 'exams', $eid, 'Result published: ' . $exam['name']);
            flash('success', 'Result published. Students and parents can now view it.');
        }
        header('Location: ?page=exams&action=marks&id=' . $eid); exit;
    }
    if ($action === 'marksheet' && ($eid = (int)($_GET['id'] ?? 0))) {
        requirePerm('exams.view');
        $exam = q1('SELECT e.*, b.name AS batch_name, s.name AS subject_name FROM exams e LEFT JOIN batches b ON b.id=e.batch_id LEFT JOIN subjects s ON s.id=e.subject_id WHERE e.id=? AND e.tenant_id=? AND e.deleted_at IS NULL', [$eid, $tid]);
        $marks = q('SELECT st.full_name, st.admission_no, em.obtained_marks, em.is_absent, em.grade FROM exam_marks em JOIN students st ON st.id=em.student_id WHERE em.exam_id=? AND em.tenant_id=? AND em.deleted_at IS NULL ORDER BY st.full_name', [$eid, $tid]);
        renderHead('Marksheet - ' . $exam['name']);
        echo '<div style="max-width:700px;margin:30px auto;font-family:Inter,sans-serif">
        <div style="text-align:center;border-bottom:2px solid #172554;padding-bottom:10px"><h1>' . e(APP_NAME) . '</h1><h2>Marksheet</h2><p>' . e($exam['name']) . ' · ' . e($exam['batch_name'] ?? '') . ' · ' . e($exam['subject_name'] ?? '') . ' · ' . ddmmyyyy($exam['exam_date']) . '</p></div>
        <table style="width:100%;border-collapse:collapse;margin-top:16px"><thead><tr><th style="border-bottom:1px solid #ccc;text-align:left">Student</th><th style="border-bottom:1px solid #ccc">Marks / ' . e((string)$exam['total_marks']) . '</th><th style="border-bottom:1px solid #ccc">Grade</th><th style="border-bottom:1px solid #ccc">Result</th></tr></thead><tbody>';
        foreach ($marks as $m) {
            $res = $m['is_absent'] ? 'Absent' : (((float)$m['obtained_marks'] >= (float)$exam['passing_marks']) ? 'Pass' : 'Fail');
            echo '<tr><td style="padding:8px 0">' . e($m['full_name']) . ' (' . e($m['admission_no']) . ')</td><td style="text-align:center">' . ($m['is_absent'] ? 'Absent' : e((string)$m['obtained_marks'])) . '</td><td style="text-align:center">' . e($m['grade'] ?? '-') . '</td><td style="text-align:center">' . $res . '</td></tr>';
        }
        echo '</tbody></table><p style="margin-top:20px"><button class="btn btn-primary no-print" onclick="window.print()">Print marksheet</button></p></div></body></html>';
        return;
    }
    crudPage([
        'table' => 'exams', 'title' => 'Exam', 'perm' => 'exams', 'search_cols' => ['name'], 'list_cols' => ['name', 'exam_type', 'batch_id', 'exam_date', 'total_marks', 'is_published'],
        'fields' => [
            ['name' => 'name', 'label' => 'Exam name', 'required' => true],
            ['name' => 'exam_type', 'label' => 'Type', 'type' => 'select', 'options' => [['id' => 'weekly', 'label' => 'Weekly'], ['id' => 'monthly', 'label' => 'Monthly'], ['id' => 'final', 'label' => 'Final']]],
            ['name' => 'batch_id', 'label' => 'Batch / Class', 'type' => 'select', 'options' => options('batches'), 'required' => true],
            ['name' => 'subject_id', 'label' => 'Subject', 'type' => 'select', 'options' => options('subjects'), 'required' => true],
            ['name' => 'exam_date', 'label' => 'Date', 'type' => 'date', 'required' => true],
            ['name' => 'start_time', 'label' => 'Start time', 'type' => 'time'],
            ['name' => 'end_time', 'label' => 'End time', 'type' => 'time', 'validate' => fn($v, $d) => ($v && ($d['start_time'] ?? '') && $v <= $d['start_time']) ? 'End time must be after start time.' : null],
            ['name' => 'total_marks', 'label' => 'Total marks', 'type' => 'number', 'required' => true, 'validate' => fn($v) => ((float)$v <= 0) ? 'Total marks must be more than 0.' : null],
            ['name' => 'passing_marks', 'label' => 'Passing marks', 'type' => 'number', 'required' => true, 'validate' => fn($v, $d) => ((float)$v > (float)($d['total_marks'] ?? 0)) ? 'Passing marks cannot be more than total marks.' : null],
        ],
        'format' => [
            'batch_id' => fn($v) => e(q1('SELECT name FROM batches WHERE id=?', [$v])['name'] ?? '-'),
            'is_published' => fn($v) => $v ? statusBadge('published') : badge('Draft', 'muted'),
        ],
        'row_link' => ['label' => 'Marks', 'url' => '?page=exams&action=marks&id='],
    ]);
}
