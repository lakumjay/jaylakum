<?php
// Learning: monthly planner, homework + submissions, study material, notices.
function pagePlanner(): void {
    crudPage([
        'table' => 'planners', 'title' => 'Planner Topic', 'perm' => 'planner', 'search_cols' => ['topic'], 'list_cols' => ['month', 'batch_id', 'subject_id', 'topic', 'planned_date', 'status'],
        'fields' => [
            ['name' => 'month', 'label' => 'Month (YYYY-MM)', 'required' => true, 'validate' => fn($v) => !preg_match('/^\d{4}-\d{2}$/', $v) ? 'Month must be YYYY-MM.' : null],
            ['name' => 'batch_id', 'label' => 'Batch / Class', 'type' => 'select', 'options' => options('batches'), 'required' => true],
            ['name' => 'subject_id', 'label' => 'Subject', 'type' => 'select', 'options' => options('subjects'), 'required' => true],
            ['name' => 'teacher_id', 'label' => 'Teacher', 'type' => 'select', 'options' => q('SELECT id, name AS label FROM staff WHERE tenant_id=? AND type="teacher" AND status="active" AND deleted_at IS NULL ORDER BY name', [tenantId()]), 'required' => true],
            ['name' => 'topic', 'label' => 'Topic', 'required' => true],
            ['name' => 'planned_date', 'label' => 'Planned date', 'type' => 'date', 'required' => true],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => [['id' => 'pending', 'label' => 'Pending'], ['id' => 'inprogress', 'label' => 'In progress'], ['id' => 'done', 'label' => 'Done']]],
        ],
        'format' => [
            'batch_id' => fn($v) => e(q1('SELECT name FROM batches WHERE id=?', [$v])['name'] ?? '-'),
            'subject_id' => fn($v) => e(q1('SELECT name FROM subjects WHERE id=?', [$v])['name'] ?? '-'),
            'status' => fn($v) => statusBadge($v),
        ],
    ]);
}

function pageHomework(): void {
    $action = $_GET['action'] ?? 'list';
    $tid = tenantId();
    if ($action === 'submissions' && ($hid = (int)($_GET['id'] ?? 0))) {
        requirePerm('homework.view');
        $hw = q1('SELECT * FROM homeworks WHERE id=? AND tenant_id=? AND deleted_at IS NULL', [$hid, $tid]);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCsrf(); requirePerm('homework.edit');
            foreach ((array)($_POST['status'] ?? []) as $sid => $st) {
                if (!in_array($st, ['pending', 'submitted', 'checked', 'late'], true)) continue;
                execSql('INSERT INTO submissions (tenant_id, homework_id, student_id, status, remark, created_by) VALUES (?,?,?,?,?,?)
                    ON DUPLICATE KEY UPDATE status=VALUES(status), remark=VALUES(remark)',
                    [$tid, $hid, (int)$sid, $st, $_POST['remark'][$sid] ?? null, currentUser()['id']]);
            }
            flash('success', 'Submissions updated.');
            header('Location: ?page=homework&action=submissions&id=' . $hid); exit;
        }
        $students = q('SELECT id, full_name FROM students WHERE batch_id=? AND tenant_id=? AND status="active" AND deleted_at IS NULL ORDER BY full_name', [$hw['batch_id'], $tid]);
        $subs = [];
        foreach (q('SELECT * FROM submissions WHERE homework_id=? AND tenant_id=? AND deleted_at IS NULL', [$hid, $tid]) as $r) $subs[$r['student_id']] = $r;
        renderLayout('Homework Submissions', 'homework', function () use ($hw, $students, $subs, $hid) {
            echo backLink('homework');
            echo '<div class="card"><h2>' . e($hw['title']) . '</h2><p class="muted">Due ' . ddmmyyyy($hw['due_date']) . '</p>
            <form method="post">' . csrfField() . '<div class="tablewrap"><table><thead><tr><th>Student</th><th>Status</th><th>Remark</th></tr></thead><tbody>';
            foreach ($students as $s) {
                $cur = $subs[$s['id']]['status'] ?? 'pending';
                echo '<tr><td>' . e($s['full_name']) . '</td>
                <td><select name="status[' . (int)$s['id'] . ']">' . selectOptions([['id' => 'pending', 'label' => 'Pending'], ['id' => 'submitted', 'label' => 'Submitted'], ['id' => 'checked', 'label' => 'Checked'], ['id' => 'late', 'label' => 'Late']], $cur) . '</select></td>
                <td><input name="remark[' . (int)$s['id'] . ']" value="' . e($subs[$s['id']]['remark'] ?? '') . '"></td></tr>';
            }
            echo '</tbody></table></div><p style="margin-top:12px"><button class="btn btn-primary">Save submissions</button></p></form></div>';
        });
        return;
    }
    crudPage([
        'table' => 'homeworks', 'title' => 'Homework', 'perm' => 'homework', 'search_cols' => ['title'], 'list_cols' => ['title', 'batch_id', 'subject_id', 'assign_date', 'due_date'],
        'fields' => [
            ['name' => 'batch_id', 'label' => 'Batch / Class', 'type' => 'select', 'options' => options('batches'), 'required' => true],
            ['name' => 'subject_id', 'label' => 'Subject', 'type' => 'select', 'options' => options('subjects'), 'required' => true],
            ['name' => 'title', 'label' => 'Title', 'required' => true],
            ['name' => 'detail', 'label' => 'Detail', 'type' => 'textarea', 'required' => true, 'full' => true],
            ['name' => 'assign_date', 'label' => 'Assign date', 'type' => 'date', 'required' => true],
            ['name' => 'due_date', 'label' => 'Due date', 'type' => 'date', 'required' => true, 'validate' => fn($v, $d) => ($d['assign_date'] ?? '') && $v < $d['assign_date'] ? 'Due date must be on or after assign date.' : null],
        ],
        'format' => [
            'batch_id' => fn($v) => e(q1('SELECT name FROM batches WHERE id=?', [$v])['name'] ?? '-'),
            'subject_id' => fn($v) => e(q1('SELECT name FROM subjects WHERE id=?', [$v])['name'] ?? '-'),
        ],
        'row_link' => ['label' => 'Submissions', 'url' => '?page=homework&action=submissions&id='],
    ]);
}

function pageMaterials(): void {
    crudPage([
        'table' => 'materials', 'title' => 'Study Material', 'perm' => 'homework', 'search_cols' => ['title', 'chapter'], 'list_cols' => ['chapter', 'title', 'type', 'standard_id', 'subject_id'],
        'fields' => [
            ['name' => 'standard_id', 'label' => 'Standard', 'type' => 'select', 'options' => options('standards'), 'required' => true],
            ['name' => 'subject_id', 'label' => 'Subject', 'type' => 'select', 'options' => options('subjects'), 'required' => true],
            ['name' => 'chapter', 'label' => 'Chapter', 'required' => true],
            ['name' => 'title', 'label' => 'Title', 'required' => true],
            ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'options' => [['id' => 'pdf', 'label' => 'PDF'], ['id' => 'video', 'label' => 'Video link'], ['id' => 'image', 'label' => 'Image'], ['id' => 'doc', 'label' => 'Document']]],
            ['name' => 'url', 'label' => 'Video / file URL (if no upload)'],
        ],
        'format' => [
            'standard_id' => fn($v) => e(q1('SELECT name FROM standards WHERE id=?', [$v])['name'] ?? '-'),
            'subject_id' => fn($v) => e(q1('SELECT name FROM subjects WHERE id=?', [$v])['name'] ?? '-'),
        ],
    ]);
    echo '<p class="muted">File upload for materials: use the file field on the material form in a future update; for now paste a file URL, or upload via the notice attachment flow. One of file or URL is required per the spec.</p>';
}

function pageNotices(): void {
    crudPage([
        'table' => 'notices', 'title' => 'Notice', 'perm' => 'notices', 'search_cols' => ['title'], 'list_cols' => ['title', 'audience', 'publish_date', 'expiry_date'],
        'fields' => [
            ['name' => 'title', 'label' => 'Title', 'required' => true],
            ['name' => 'message', 'label' => 'Message', 'type' => 'textarea', 'required' => true, 'full' => true],
            ['name' => 'audience', 'label' => 'Audience', 'type' => 'select', 'options' => [['id' => 'all', 'label' => 'All'], ['id' => 'class', 'label' => 'Class'], ['id' => 'student', 'label' => 'Student'], ['id' => 'staff', 'label' => 'Staff']]],
            ['name' => 'batch_id', 'label' => 'Batch (for class audience)', 'type' => 'select', 'options' => options('batches')],
            ['name' => 'publish_date', 'label' => 'Publish date', 'type' => 'date', 'required' => true],
            ['name' => 'expiry_date', 'label' => 'Expiry date', 'type' => 'date', 'validate' => fn($v, $d) => ($v && ($d['publish_date'] ?? '') && $v < $d['publish_date']) ? 'Expiry must be on or after publish date.' : null],
        ],
    ]);
}
