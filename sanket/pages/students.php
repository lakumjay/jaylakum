<?php
// Students: inquiry -> admission -> class assign -> fee plan assign -> login create.
function pageInquiries(): void {
    crudPage([
        'table' => 'inquiries', 'title' => 'Inquiry', 'perm' => 'students', 'search_cols' => ['student_name', 'parent_name', 'mobile'], 'list_cols' => ['student_name', 'parent_name', 'mobile', 'standard_id', 'status'],
        'fields' => [
            ['name' => 'student_name', 'label' => 'Student name', 'required' => true],
            ['name' => 'parent_name', 'label' => 'Parent name', 'required' => true],
            ['name' => 'mobile', 'label' => 'Mobile (10 digit)', 'required' => true, 'validate' => fn($v) => !preg_match('/^[0-9]{10}$/', $v) ? 'Mobile must be 10 digits.' : null],
            ['name' => 'standard_id', 'label' => 'Standard', 'type' => 'select', 'options' => options('standards')],
            ['name' => 'stream_id', 'label' => 'Stream', 'type' => 'select', 'options' => options('streams')],
            ['name' => 'source', 'label' => 'Source (walk-in, referral...)'],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => [['id' => 'new', 'label' => 'New'], ['id' => 'followup', 'label' => 'Follow-up'], ['id' => 'admitted', 'label' => 'Admitted'], ['id' => 'closed', 'label' => 'Closed']]],
            ['name' => 'remark', 'label' => 'Remark', 'type' => 'textarea', 'full' => true],
        ],
        'format' => ['standard_id' => fn($v) => e(q1('SELECT name FROM standards WHERE id=?', [$v])['name'] ?? '-')],
    ]);
}

function pageStudents(): void {
    $action = $_GET['action'] ?? 'list';
    $tid = tenantId();
    if ($action === 'view' && ($id = (int)($_GET['id'] ?? 0))) {
        requirePerm('students.view');
        $s = q1('SELECT s.*, st.name AS std_name, b.name AS batch_name FROM students s LEFT JOIN standards st ON st.id=s.standard_id LEFT JOIN batches b ON b.id=s.batch_id WHERE s.id=? AND s.tenant_id=? AND s.deleted_at IS NULL', [$id, $tid]);
        if (!$s) { flash('error', 'Student not found.'); header('Location: ?page=students'); exit; }
        $tab = $_GET['tab'] ?? 'overview';
        renderLayout($s['full_name'], 'students', function () use ($s, $tab, $tid, $id) {
            echo backLink('students');
            echo '<div class="card"><h2>' . e($s['full_name']) . ' <small class="muted">(' . e($s['admission_no']) . ')</small></h2>
            <p>' . e($s['std_name'] ?? '-') . ' · ' . e($s['batch_name'] ?? '-') . ' · ' . e($s['gender']) . ' · DOB ' . ddmmyyyy($s['dob']) . ' · Joined ' . ddmmyyyy($s['joining_date']) . ' · ' . statusBadge($s['status']) . '</p>
            <p>Parent: ' . e($s['parent_name']) . ' · ' . e($s['parent_mobile']) . '<br>Address: ' . e($s['address']) . '</p>
            <p><a class="btn btn-sm" href="?page=students&action=edit&id=' . $id . '">Edit</a> <a class="btn btn-sm" href="?page=students&action=idcard&id=' . $id . '">Print ID Card</a> <a class="btn btn-sm" href="?page=fees&student_id=' . $id . '">Fees</a></p></div>';
            echo '<p class="filters" style="margin-top:14px">';
            foreach (['overview' => 'Overview', 'fees' => 'Fees', 'attendance' => 'Attendance', 'results' => 'Results'] as $k => $v)
                echo '<a class="btn' . ($tab === $k ? ' btn-primary' : '') . '" href="?page=students&action=view&id=' . $id . '&tab=' . $k . '">' . $v . '</a>';
            echo '</p>';
            if ($tab === 'fees') {
                $fees = q('SELECT sf.*, fp.name AS plan_name FROM student_fees sf LEFT JOIN fee_plans fp ON fp.id=sf.fee_plan_id WHERE sf.student_id=? AND sf.tenant_id=? AND sf.deleted_at IS NULL ORDER BY sf.due_date', [$id, $tid]);
                echo '<div class="tablewrap"><table><thead><tr><th>Plan</th><th>Inst.</th><th>Amount</th><th>Paid</th><th>Due</th><th>Status</th></tr></thead><tbody>';
                foreach ($fees as $f) echo '<tr><td>' . e($f['plan_name'] ?? '-') . '</td><td>' . (int)$f['installment_no'] . '</td><td>' . money((float)$f['amount']) . '</td><td>' . money((float)$f['paid_amount']) . '</td><td>' . ddmmyyyy($f['due_date']) . '</td><td>' . statusBadge($f['status']) . '</td></tr>';
                echo '</tbody></table></div>';
            } elseif ($tab === 'attendance') {
                $att = q('SELECT att_date, session, status FROM student_attendance WHERE student_id=? AND tenant_id=? AND deleted_at IS NULL ORDER BY att_date DESC LIMIT 30', [$id, $tid]);
                $tot = q1('SELECT COUNT(*) c, SUM(status="present") p FROM student_attendance WHERE student_id=? AND tenant_id=? AND deleted_at IS NULL', [$id, $tid]);
                $pct = ($tot['c'] ?? 0) ? round(($tot['p'] / $tot['c']) * 100) : 0;
                echo '<p>Attendance: <strong>' . $pct . '%</strong> (' . ($tot['p'] ?? 0) . ' of ' . ($tot['c'] ?? 0) . ' days present)</p>';
                echo '<div class="tablewrap"><table><thead><tr><th>Date</th><th>Session</th><th>Status</th></tr></thead><tbody>';
                foreach ($att as $a) echo '<tr><td>' . ddmmyyyy($a['att_date']) . '</td><td>' . e($a['session']) . '</td><td>' . statusBadge($a['status']) . '</td></tr>';
                echo '</tbody></table></div>';
            } elseif ($tab === 'results') {
                $marks = q('SELECT e.name, e.exam_date, em.obtained_marks, e.total_marks, em.grade FROM exam_marks em JOIN exams e ON e.id=em.exam_id WHERE em.student_id=? AND em.tenant_id=? AND e.is_published=1 AND em.deleted_at IS NULL ORDER BY e.exam_date DESC', [$id, $tid]);
                echo '<div class="tablewrap"><table><thead><tr><th>Exam</th><th>Date</th><th>Marks</th><th>Grade</th></tr></thead><tbody>';
                foreach ($marks as $m) echo '<tr><td>' . e($m['name']) . '</td><td>' . ddmmyyyy($m['exam_date']) . '</td><td>' . e((string)($m['obtained_marks'] ?? 'Absent')) . ' / ' . e((string)$m['total_marks']) . '</td><td>' . e($m['grade'] ?? '-') . '</td></tr>';
                echo '</tbody></table></div>';
            } else {
                $cf = customValues('student', $id);
                echo '<div class="card"><h3>Custom fields</h3>';
                foreach (customFields('student') as $f) echo '<p><strong>' . e($f['label']) . ':</strong> ' . e($cf[$f['id']] ?? '-') . '</p>';
                echo '</div>';
            }
        });
        return;
    }

    if ($action === 'idcard' && ($id = (int)($_GET['id'] ?? 0))) {
        requirePerm('students.view');
        $s = q1('SELECT s.*, st.name AS std_name, b.name AS batch_name FROM students s LEFT JOIN standards st ON st.id=s.standard_id LEFT JOIN batches b ON b.id=s.batch_id WHERE s.id=? AND s.tenant_id=? AND s.deleted_at IS NULL', [$id, $tid]);
        if (!$s) { flash('error', 'Student not found.'); header('Location: ?page=students'); exit; }
        renderHead('ID Card - ' . $s['full_name']);
        echo '<div style="max-width:420px;margin:40px auto;border:2px solid #172554;border-radius:16px;overflow:hidden;font-family:Inter,sans-serif">
        <div style="background:#172554;color:#fff;padding:16px;text-align:center"><strong>' . e(APP_NAME) . '</strong><br><small>' . e($s['tenant_name'] ?? '') . '</small></div>
        <div style="padding:20px;text-align:center">
        <div style="width:90px;height:90px;border-radius:50%;background:#2563EB;color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:36px;font-weight:800">' . e(substr($s['full_name'], 0, 1)) . '</div>
        <h2 style="margin:12px 0 4px">' . e($s['full_name']) . '</h2><p>' . e($s['std_name'] ?? '') . ' · ' . e($s['batch_name'] ?? '') . '</p>
        <p>Admission No: <strong>' . e($s['admission_no']) . '</strong><br>Parent: ' . e($s['parent_name']) . ' · ' . e($s['parent_mobile']) . '<br>DOB: ' . ddmmyyyy($s['dob']) . '</p>
        <button class="btn btn-primary no-print" onclick="window.print()">Print ID Card</button></div></div></body></html>';
        return;
    }

    if (in_array($action, ['add', 'edit'], true)) {
        requirePerm($action === 'add' ? 'students.create' : 'students.edit');
        $id = (int)($_GET['id'] ?? 0);
        $row = $action === 'edit' && $id ? q1('SELECT * FROM students WHERE id=? AND tenant_id=? AND deleted_at IS NULL', [$id, $tid]) : null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCsrf();
            $errors = [];
            $f = $_POST;
            $name = trim((string)($f['full_name'] ?? ''));
            if ($name === '' || strlen($name) > 100) $errors[] = 'Full name is required (max 100 characters).';
            if (!in_array($f['gender'] ?? '', ['Male', 'Female', 'Other'], true)) $errors[] = 'Gender is required.';
            if (empty($f['dob']) || strtotime($f['dob']) >= time()) $errors[] = 'Date of birth must be a past date.';
            if (empty($f['standard_id']) || empty($f['batch_id'])) $errors[] = 'Standard and batch are required.';
            if (!preg_match('/^[0-9]{10}$/', (string)($f['parent_mobile'] ?? ''))) $errors[] = 'Parent mobile must be 10 digits.';
            if (trim((string)($f['address'] ?? '')) === '') $errors[] = 'Address is required.';
            if (empty($f['joining_date'])) $errors[] = 'Joining date is required.';
            $batch = !empty($f['batch_id']) ? q1('SELECT * FROM batches WHERE id=? AND tenant_id=?', [$f['batch_id'], $tid]) : null;
            if ($batch) {
                $count = (int)(q1('SELECT COUNT(*) c FROM students WHERE batch_id=? AND tenant_id=? AND status="active" AND deleted_at IS NULL AND id<>?', [$batch['id'], $tid, $id])['c'] ?? 0);
                if ($count >= (int)$batch['capacity']) $errors[] = 'Batch "' . $batch['name'] . '" is full (capacity ' . $batch['capacity'] . '). Choose another batch.';
            }
            if ($errors) { foreach ($errors as $er) echo '<div class="alert alert-error">' . e($er) . '</div>'; $row = array_merge($row ?? [], $f); }
            else {
                $photo = null;
                if (!empty($_FILES['photo']['name'])) {
                    $photo = validateUpload($_FILES['photo'], ['jpg', 'jpeg', 'png'], 2);
                    if ($photo && str_starts_with($photo, 'File')) { $errors[] = $photo; $photo = null; }
                }
                if (!$errors) {
                    $u = currentUser();
                    $data = [$name, $f['gender'], $f['dob'], $f['standard_id'] ?: null, $f['stream_id'] ?: null, $f['batch_id'] ?: null, $f['medium_id'] ?: null, $f['branch_id'] ?: null, trim((string)$f['parent_name']), $f['parent_mobile'], trim((string)$f['address']), $f['joining_date'], $f['status'] ?? 'active'];
                    if ($action === 'add') {
                        $adm = nextAdmissionNo($tid);
                        $st = db()->prepare('INSERT INTO students (tenant_id, admission_no, full_name, gender, dob, standard_id, stream_id, batch_id, medium_id, branch_id, parent_name, parent_mobile, address, joining_date, status, photo, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                        $st->execute(array_merge([$tid, $adm], $data, [$photo, $u['id']]));
                        $sid = (int)db()->lastInsertId();
                        // guardian + login accounts for student and parent
                        $loginStudent = strtolower(str_replace(' ', '.', $name)) . '.' . $sid;
                        $pw = password_hash('student123', PASSWORD_DEFAULT);
                        $st = db()->prepare('INSERT INTO users (tenant_id, role_id, name, login_id, mobile, password_hash, created_by) VALUES (?,?,?,?,?,?,?)');
                        $roleStudent = (int)(q1("SELECT id FROM roles WHERE slug='student' AND (tenant_id=? OR tenant_id IS NULL) LIMIT 1", [$tid])['id'] ?? 0);
                        $st->execute([$tid, $roleStudent ?: null, $name, $loginStudent, $f['parent_mobile'], $pw, $u['id']]);
                        $stuUser = (int)db()->lastInsertId();
                        execSql('UPDATE students SET user_id=? WHERE id=?', [$stuUser, $sid]);
                        $roleParent = (int)(q1("SELECT id FROM roles WHERE slug='parent' AND (tenant_id=? OR tenant_id IS NULL) LIMIT 1", [$tid])['id'] ?? 0);
                        $st->execute([$tid, $roleParent ?: null, trim((string)$f['parent_name']), 'parent.' . $sid, $f['parent_mobile'], password_hash('parent123', PASSWORD_DEFAULT), $u['id']]);
                        $parUser = (int)db()->lastInsertId();
                        execSql('INSERT INTO guardians (tenant_id, student_id, name, relation, mobile, user_id, created_by) VALUES (?,?,?,?,?,?,?)', [$tid, $sid, trim((string)$f['parent_name']), 'Parent', $f['parent_mobile'], $parUser, $u['id']]);
                        execSql('INSERT INTO enrollments (tenant_id, student_id, batch_id, created_by) VALUES (?,?,?,?)', [$tid, $sid, $f['batch_id'], $u['id']]);
                        // fee plan assign if chosen
                        if (!empty($f['fee_plan_id'])) {
                            $plan = q1('SELECT * FROM fee_plans WHERE id=? AND tenant_id=?', [$f['fee_plan_id'], $tid]);
                            if ($plan) {
                                $insts = q('SELECT * FROM fee_plan_installments WHERE fee_plan_id=? ORDER BY installment_no', [$plan['id']]);
                                if (!$insts) $insts = [['installment_no' => 1, 'amount' => $plan['total_amount'], 'due_date' => date('Y-m-d')]];
                                foreach ($insts as $ins) {
                                    execSql('INSERT INTO student_fees (tenant_id, student_id, fee_plan_id, installment_no, amount, due_date, created_by) VALUES (?,?,?,?,?,?,?)', [$tid, $sid, $plan['id'], $ins['installment_no'], $ins['amount'], $ins['due_date'], $u['id']]);
                                }
                            }
                        }
                        saveCustomValues('student', $sid, 'student');
                        logActivity('create', 'students', $sid, 'Admission ' . $adm);
                        flash('success', 'Student admitted. Admission No: ' . $adm . '. Student login: ' . $loginStudent . ' / student123. Parent login: parent.' . $sid . ' / parent123 (change passwords after first login).');
                    } else {
                        $st = db()->prepare('UPDATE students SET full_name=?, gender=?, dob=?, standard_id=?, stream_id=?, batch_id=?, medium_id=?, branch_id=?, parent_name=?, parent_mobile=?, address=?, joining_date=?, status=? WHERE id=? AND tenant_id=?');
                        $st->execute(array_merge($data, [$id, $tid]));
                        if ($photo) execSql('UPDATE students SET photo=? WHERE id=?', [$photo, $id]);
                        saveCustomValues('student', $id, 'student');
                        logActivity('update', 'students', $id);
                        flash('success', 'Student updated.');
                    }
                    header('Location: ?page=students'); exit;
                }
            }
        }
        $cfVals = $row ? customValues('student', (int)$row['id']) : [];
        echo backLink('students');
        echo '<div class="card"><h2>' . ($action === 'add' ? 'New Admission' : 'Edit Student') . '</h2>
        <form method="post" enctype="multipart/form-data" class="formgrid" style="margin-top:14px">' . csrfField();
        $fields = [
            ['full_name', 'Full name *', 'text'], ['gender', 'Gender *', 'select', [['id' => 'Male', 'label' => 'Male'], ['id' => 'Female', 'label' => 'Female'], ['id' => 'Other', 'label' => 'Other']]],
            ['dob', 'Date of birth *', 'date'], ['joining_date', 'Joining date *', 'date'],
            ['standard_id', 'Standard *', 'select', options('standards')], ['stream_id', 'Stream', 'select', options('streams')],
            ['batch_id', 'Batch / Class *', 'select', options('batches')], ['medium_id', 'Medium', 'select', options('mediums')],
            ['branch_id', 'Branch', 'select', options('branches')], ['fee_plan_id', 'Fee plan (assign on admission)', 'select', options('fee_plans')],
            ['parent_name', 'Parent name *', 'text'], ['parent_mobile', 'Parent mobile (10 digit) *', 'text'],
        ];
        foreach ($fields as [$name, $label, $type, $opts]) {
            $v = $row[$name] ?? ($name === 'joining_date' ? date('Y-m-d') : '');
            echo '<div class="field"><label>' . e($label) . '</label>';
            if ($type === 'select') echo '<select name="' . $name . '">' . selectOptions($opts ?? [], $v) . '</select>';
            else echo '<input type="' . $type . '" name="' . $name . '" value="' . e((string)$v) . '">';
            echo '</div>';
        }
        echo '<div class="field full"><label>Address *</label><textarea name="address">' . e((string)($row['address'] ?? '')) . '</textarea></div>';
        echo '<div class="field"><label>Photo (jpg/png, max 2 MB)</label><input type="file" name="photo" accept=".jpg,.jpeg,.png"></div>';
        echo '<div class="field"><label>Status</label><select name="status">' . selectOptions([['id' => 'active', 'label' => 'Active'], ['id' => 'inactive', 'label' => 'Inactive'], ['id' => 'left', 'label' => 'Left']], $row['status'] ?? 'active') . '</select></div>';
        echo renderCustomFields('student', $cfVals);
        echo '<div class="field full"><button class="btn btn-primary">Save student</button> <a class="btn" href="?page=students">Cancel</a></div></form></div>';
        return;
    }

    requirePerm('students.view');
    $search = trim((string)($_GET['q'] ?? ''));
    $std = (int)($_GET['std'] ?? 0); $batch = (int)($_GET['batch'] ?? 0);
    $where = 's.deleted_at IS NULL AND s.tenant_id=?'; $params = [$tid];
    if ($search) { $where .= ' AND (s.full_name LIKE ? OR s.admission_no LIKE ? OR s.parent_mobile LIKE ?)'; $params = array_merge($params, ['%' . $search . '%', '%' . $search . '%', '%' . $search . '%']); }
    if ($std) { $where .= ' AND s.standard_id=?'; $params[] = $std; }
    if ($batch) { $where .= ' AND s.batch_id=?'; $params[] = $batch; }
    $total = (int)(q1('SELECT COUNT(*) c FROM students s WHERE ' . $where, $params)['c'] ?? 0);
    $pages = max(1, (int)ceil($total / 20)); $p = min($pages, max(1, (int)($_GET['p'] ?? 1)));
    $rows = q('SELECT s.*, st.name AS std_name, b.name AS batch_name FROM students s LEFT JOIN standards st ON st.id=s.standard_id LEFT JOIN batches b ON b.id=s.batch_id WHERE ' . $where . ' ORDER BY s.id DESC LIMIT 20 OFFSET ' . (($p - 1) * 20), $params);
    echo '<div class="pagehead"><div><h1>Students</h1><p class="muted">Inquiry to admission, class assign, fee plan assign, login create.</p></div>';
    if (can('students.create')) echo '<div><a class="btn" href="?page=student_import">Import from Excel</a> <a class="btn btn-primary" href="?page=students&action=add">+ New Admission</a></div>';
    echo '</div>';
    echo '<form class="filters" method="get"><input type="hidden" name="page" value="students">
        <input name="q" placeholder="Search name / admission no / mobile" value="' . e($search) . '">
        <select name="std"><option value="">All standards</option>' . selectOptions(options('standards'), $std) . '</select>
        <select name="batch"><option value="">All batches</option>' . selectOptions(options('batches'), $batch) . '</select>
        <button class="btn">Filter</button> <a class="btn" href="?page=inquiries">Inquiries →</a></form>';
    if (!$rows) { echo emptyState('No students found.'); return; }
    echo '<div class="tablewrap"><table><thead><tr><th>Admission No</th><th>Name</th><th>Std / Batch</th><th>Parent</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td>' . e($r['admission_no']) . '</td><td>' . e($r['full_name']) . '</td><td>' . e($r['std_name'] ?? '-') . ' · ' . e($r['batch_name'] ?? '-') . '</td><td>' . e($r['parent_name']) . '<br><span class="muted small">' . e($r['parent_mobile']) . '</span></td><td>' . statusBadge($r['status']) . '</td><td class="no-print"><a class="btn btn-sm" href="?page=students&action=view&id=' . (int)$r['id'] . '">View</a> ';
        if (can('students.edit')) echo '<a class="btn btn-sm" href="?page=students&action=edit&id=' . (int)$r['id'] . '">Edit</a>';
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
    echo paginationLinks('students', ['q' => $search, 'std' => $std ?: '', 'batch' => $batch ?: ''], $p, $pages, $total);
}
