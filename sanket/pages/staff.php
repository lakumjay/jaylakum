<?php
// Staff / Teacher / Labour: add -> role assign -> subject/class assign -> salary structure.
function pageStaff(): void {
    $action = $_GET['action'] ?? 'list';
    $tid = tenantId();
    if (in_array($action, ['add', 'edit'], true)) {
        requirePerm($action === 'add' ? 'staff.create' : 'staff.edit');
        $id = (int)($_GET['id'] ?? 0);
        $row = $action === 'edit' && $id ? q1('SELECT * FROM staff WHERE id=? AND tenant_id=? AND deleted_at IS NULL', [$id, $tid]) : null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCsrf();
            $errors = [];
            $f = $_POST;
            if (trim((string)($f['name'] ?? '')) === '') $errors[] = 'Name is required.';
            if (!preg_match('/^[0-9]{10}$/', (string)($f['mobile'] ?? ''))) $errors[] = 'Mobile must be 10 digits.';
            $dup = q1('SELECT id FROM staff WHERE mobile=? AND tenant_id=? AND id<>? AND deleted_at IS NULL', [$f['mobile'], $tid, $id]);
            if ($dup) $errors[] = 'Mobile already exists for another staff member.';
            if (empty($f['joining_date'])) $errors[] = 'Joining date is required.';
            if (($f['type'] ?? '') === 'teacher' && empty($f['subjects'])) $errors[] = 'Teacher needs at least one subject/class assigned.';
            if (!empty($f['ifsc']) && !preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', (string)$f['ifsc'])) $errors[] = 'IFSC format looks wrong (e.g. SBIN0123456).';
            if ($errors) { foreach ($errors as $er) echo '<div class="alert alert-error">' . e($er) . '</div>'; $row = array_merge($row ?? [], $f); }
            else {
                $u = currentUser();
                $data = [trim((string)$f['name']), $f['mobile'], $f['email'] ?: null, $f['type'], $f['joining_date'], $f['salary_type'], (float)($f['rate'] ?? 0), $f['bank_name'] ?: null, $f['bank_account'] ?: null, $f['ifsc'] ?: null, $f['status'] ?? 'active'];
                if ($action === 'add') {
                    $code = nextStaffCode($tid);
                    $st = db()->prepare('INSERT INTO staff (tenant_id, staff_code, name, mobile, email, type, joining_date, salary_type, rate, bank_name, bank_account, ifsc, status, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                    $st->execute(array_merge([$tid, $code], $data, [$u['id']]));
                    $sid = (int)db()->lastInsertId();
                    // teacher login
                    $roleTeacher = (int)(q1("SELECT id FROM roles WHERE slug='teacher' AND (tenant_id=? OR tenant_id IS NULL) LIMIT 1", [$tid])['id'] ?? 0);
                    $login = 'teacher.' . $sid;
                    $st = db()->prepare('INSERT INTO users (tenant_id, role_id, name, login_id, mobile, email, password_hash, created_by) VALUES (?,?,?,?,?,?,?,?)');
                    $st->execute([$tid, $roleTeacher ?: null, $data[0], $login, $f['mobile'], $f['email'] ?: null, password_hash('teacher123', PASSWORD_DEFAULT), $u['id']]);
                    execSql('UPDATE staff SET user_id=? WHERE id=?', [(int)db()->lastInsertId(), $sid]);
                    execSql('INSERT INTO salary_structures (tenant_id, staff_id, salary_type, rate, created_by) VALUES (?,?,?,?,?)', [$tid, $sid, $f['salary_type'], (float)($f['rate'] ?? 0), $u['id']]);
                    foreach ((array)($f['subjects'] ?? []) as $subId) {
                        [$sid2, $bid] = explode(':', (string)$subId) + [null, null];
                        execSql('INSERT INTO staff_subjects (tenant_id, staff_id, subject_id, batch_id, created_by) VALUES (?,?,?,?,?)', [$tid, $sid, $sid2 ?: null, $bid ?: null, $u['id']]);
                    }
                    logActivity('create', 'staff', $sid, 'Staff code ' . $code);
                    flash('success', 'Staff added. Code: ' . $code . '. Teacher login: ' . $login . ' / teacher123 (change after first login).');
                } else {
                    $st = db()->prepare('UPDATE staff SET name=?, mobile=?, email=?, type=?, joining_date=?, salary_type=?, rate=?, bank_name=?, bank_account=?, ifsc=?, status=? WHERE id=? AND tenant_id=?');
                    $st->execute(array_merge($data, [$id, $tid]));
                    execSql('DELETE FROM staff_subjects WHERE staff_id=? AND tenant_id=?', [$id, $tid]);
                    foreach ((array)($f['subjects'] ?? []) as $subId) {
                        [$sid2, $bid] = explode(':', (string)$subId) + [null, null];
                        execSql('INSERT INTO staff_subjects (tenant_id, staff_id, subject_id, batch_id, created_by) VALUES (?,?,?,?,?)', [$tid, $id, $sid2 ?: null, $bid ?: null, $u['id']]);
                    }
                    execSql('INSERT INTO salary_structures (tenant_id, staff_id, salary_type, rate, created_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE salary_type=VALUES(salary_type), rate=VALUES(rate)', [$tid, $id, $f['salary_type'], (float)($f['rate'] ?? 0), $u['id']]);
                    logActivity('update', 'staff', $id);
                    flash('success', 'Staff updated.');
                }
                header('Location: ?page=staff'); exit;
            }
        }
        $assigned = $row ? array_column(q('SELECT CONCAT(subject_id, ":", batch_id) v FROM staff_subjects WHERE staff_id=? AND tenant_id=?', [$row['id'], $tid]), 'v') : [];
        $subOpts = [];
        foreach (q('SELECT s.id AS sid, s.name AS sname, b.id AS bid, b.name AS bname FROM subjects s LEFT JOIN batches b ON b.standard_id = s.standard_id WHERE s.tenant_id=? AND s.deleted_at IS NULL ORDER BY s.name, b.name', [$tid]) as $r) {
            $subOpts[] = ['id' => $r['sid'] . ':' . ($r['bid'] ?? ''), 'label' => $r['sname'] . ($r['bname'] ? ' — ' . $r['bname'] : '')];
        }
        echo backLink('staff');
        echo '<div class="card"><h2>' . ($action === 'add' ? 'Add Staff / Teacher' : 'Edit Staff') . '</h2>
        <form method="post" class="formgrid" style="margin-top:14px">' . csrfField();
        $fields = [
            ['name', 'Name *', 'text'], ['mobile', 'Mobile (10 digit) *', 'text'], ['email', 'Email', 'email'],
            ['type', 'Type *', 'select', [['id' => 'teacher', 'label' => 'Teacher'], ['id' => 'office', 'label' => 'Office'], ['id' => 'labour', 'label' => 'Labour']]],
            ['joining_date', 'Joining date *', 'date'], ['salary_type', 'Salary type', 'select', [['id' => 'monthly', 'label' => 'Monthly'], ['id' => 'hourly', 'label' => 'Hourly'], ['id' => 'lecture', 'label' => 'Per lecture'], ['id' => 'daily', 'label' => 'Daily']]],
            ['rate', 'Rate (Rs)', 'number'], ['bank_name', 'Bank name', 'text'], ['bank_account', 'Bank account', 'text'], ['ifsc', 'IFSC', 'text'],
        ];
        foreach ($fields as [$name, $label, $type, $opts]) {
            $v = $row[$name] ?? ($name === 'joining_date' ? date('Y-m-d') : '');
            echo '<div class="field"><label>' . e($label) . '</label>';
            if ($type === 'select') echo '<select name="' . $name . '">' . selectOptions($opts ?? [], $v) . '</select>';
            else echo '<input type="' . $type . '" name="' . $name . '" value="' . e((string)$v) . '">';
            echo '</div>';
        }
        echo '<div class="field"><label>Status</label><select name="status">' . selectOptions([['id' => 'active', 'label' => 'Active'], ['id' => 'inactive', 'label' => 'Inactive']], $row['status'] ?? 'active') . '</select></div>';
        echo '<div class="field full"><label>Subjects / classes (teacher: required, hold Ctrl to pick many)</label><select name="subjects[]" multiple size="6">';
        foreach ($subOpts as $o) echo '<option value="' . e($o['id']) . '"' . (in_array($o['id'], $assigned, true) ? ' selected' : '') . '>' . e($o['label']) . '</option>';
        echo '</select></div>';
        echo '<div class="field full"><button class="btn btn-primary">Save staff</button> <a class="btn" href="?page=staff">Cancel</a></div></form></div>';
        return;
    }
    requirePerm('staff.view');
    $search = trim((string)($_GET['q'] ?? ''));
    $rows = q('SELECT * FROM staff WHERE tenant_id=? AND deleted_at IS NULL ' . ($search ? 'AND (name LIKE ? OR mobile LIKE ? OR staff_code LIKE ?)' : '') . ' ORDER BY id DESC LIMIT 50', $search ? [$tid, '%' . $search . '%', '%' . $search . '%', '%' . $search . '%'] : [$tid]);
    echo '<div class="pagehead"><div><h1>Staff & Teachers</h1><p class="muted">Staff add, role assign, subject/class assign, salary structure.</p></div>';
    if (can('staff.create')) echo '<a class="btn btn-primary" href="?page=staff&action=add">+ Add Staff</a>';
    echo '</div>';
    echo '<form class="filters" method="get"><input type="hidden" name="page" value="staff"><input name="q" placeholder="Search name / mobile / code" value="' . e($search) . '"><button class="btn">Search</button></form>';
    if (!$rows) { echo emptyState('No staff yet.'); return; }
    echo '<div class="tablewrap"><table><thead><tr><th>Code</th><th>Name</th><th>Type</th><th>Mobile</th><th>Salary</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td>' . e($r['staff_code']) . '</td><td>' . e($r['name']) . '</td><td>' . e($r['type']) . '</td><td>' . e($r['mobile']) . '</td><td>' . e($r['salary_type']) . ' · ' . money((float)$r['rate']) . '</td><td>' . statusBadge($r['status']) . '</td><td class="no-print">';
        if (can('staff.edit')) echo '<a class="btn btn-sm" href="?page=staff&action=edit&id=' . (int)$r['id'] . '">Edit</a>';
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
}
