<?php
// Staff / Teacher / Labour: add -> role assign -> subject/class assign -> salary structure.
function salaryTypeLabel(?string $type): string {
    return ['hourly' => 'Per Hour', 'daily' => 'Per Day', 'monthly' => 'Monthly', 'lecture' => 'Per Lecture'][$type] ?? 'Monthly';
}
function salaryRateText(?string $type, float $rate): string {
    return match ($type) {
        'hourly' => money($rate) . ' / hour',
        'daily' => money($rate) . ' / day (half day ' . money($rate / 2) . ')',
        'lecture' => money($rate) . ' / lecture',
        default => money($rate) . ' / month',
    };
}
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
            if (!in_array($f['salary_type'] ?? '', ['hourly', 'daily', 'monthly', 'lecture'], true)) $errors[] = 'Please confirm the salary type: Per Hour, Per Day or Monthly.';
            if (!is_numeric($f['rate'] ?? null) || (float)$f['rate'] <= 0) $errors[] = 'Please enter the salary amount or rate. It must be more than 0.';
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
        $assigned = !empty($row['id']) ? array_column(q('SELECT CONCAT(subject_id, ":", batch_id) v FROM staff_subjects WHERE staff_id=? AND tenant_id=?', [$row['id'], $tid]), 'v') : [];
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
            ['joining_date', 'Joining date *', 'date'],
            ['bank_name', 'Bank name', 'text'], ['bank_account', 'Bank account', 'text'], ['ifsc', 'IFSC', 'text'],
        ];
        foreach ($fields as $field) { [$name, $label, $type] = $field; $opts = $field[3] ?? [];
            $v = $row[$name] ?? ($name === 'joining_date' ? date('Y-m-d') : '');
            echo '<div class="field"><label>' . e($label) . '</label>';
            if ($type === 'select') echo '<select name="' . $name . '">' . selectOptions($opts ?? [], $v) . '</select>';
            else echo '<input type="' . $type . '" name="' . $name . '" value="' . e((string)$v) . '">';
            echo '</div>';
        }
        // Salary type must be confirmed on every add/edit. One rate column in
        // the DB already holds all types, so no migration and no data change.
        $salaryType = $row['salary_type'] ?? '';
        echo '<div class="field full salary-box"><label>Confirm salary type *</label><div class="salary-options">';
        $salaryOptions = [
            'hourly' => ['Per Hour', 'Check in/out hours x hourly rate'],
            'daily' => ['Per Day', 'Present days x day rate, half day is half'],
            'monthly' => ['Monthly', 'Fixed salary every month'],
        ];
        if ($salaryType === 'lecture') $salaryOptions['lecture'] = ['Per Lecture', 'Old setting, kept as it is'];
        foreach ($salaryOptions as $value => [$label, $hint]) {
            echo '<label class="salary-option"><input type="radio" name="salary_type" value="' . $value . '" required' . ($salaryType === $value ? ' checked' : '') . '><span><strong>' . e($label) . '</strong><small>' . e($hint) . '</small></span></label>';
        }
        echo '</div><div class="salary-rate"><label data-salary-rate-label>Salary amount / rate (Rs) *</label>'
            . '<input type="number" step="0.01" min="0.01" name="rate" required inputmode="decimal" placeholder="Example: 500" value="' . e((string)($row['rate'] ?? '')) . '">'
            . '<p class="muted small" data-salary-summary>' . ($salaryType && (float)($row['rate'] ?? 0) > 0 ? e(salaryTypeLabel($salaryType) . ': ' . salaryRateText($salaryType, (float)$row['rate'])) : 'Select Per Hour, Per Day or Monthly, then enter the amount.') . '</p></div></div>';
        echo '<div class="field"><label>Status</label><select name="status">' . selectOptions([['id' => 'active', 'label' => 'Active'], ['id' => 'inactive', 'label' => 'Inactive']], $row['status'] ?? 'active') . '</select></div>';
        echo '<div class="field full"><label>Subjects / classes (teacher: required, hold Ctrl to pick many)</label><select name="subjects[]" multiple size="6">';
        foreach ($subOpts as $o) echo '<option value="' . e($o['id']) . '"' . (in_array($o['id'], $assigned, true) ? ' selected' : '') . '>' . e($o['label']) . '</option>';
        echo '</select></div>';
        echo '<div class="field full"><button class="btn btn-primary">Save staff</button> <a class="btn" href="?page=staff">Cancel</a></div></form></div>';
        return;
    }
    requirePerm('staff.view');
    $search = trim((string)($_GET['q'] ?? ''));
    $sw = 'tenant_id=? AND deleted_at IS NULL' . ($search ? ' AND (name LIKE ? OR mobile LIKE ? OR staff_code LIKE ?)' : '');
    $sp = $search ? [$tid, '%' . $search . '%', '%' . $search . '%', '%' . $search . '%'] : [$tid];
    $total = (int)(q1('SELECT COUNT(*) c FROM staff WHERE ' . $sw, $sp)['c'] ?? 0);
    $pages = max(1, (int)ceil($total / 20)); $p = min($pages, max(1, (int)($_GET['p'] ?? 1)));
    $rows = q('SELECT * FROM staff WHERE ' . $sw . ' ORDER BY id DESC LIMIT 20 OFFSET ' . (($p - 1) * 20), $sp);
    echo '<div class="pagehead"><div><h1>Staff & Teachers</h1><p class="muted">Staff add, role assign, subject/class assign, salary structure.</p></div>';
    if (can('staff.create')) echo '<a class="btn btn-primary" href="?page=staff&action=add">+ Add Staff</a>';
    echo '</div>';
    echo '<form class="filters" method="get"><input type="hidden" name="page" value="staff"><input name="q" placeholder="Search name / mobile / code" value="' . e($search) . '"><button class="btn">Search</button></form>';
    if (!$rows) { echo emptyState('No staff yet.'); return; }
    echo '<div class="tablewrap"><table><thead><tr><th>Code</th><th>Name</th><th>Type</th><th>Mobile</th><th>Salary</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td>' . e($r['staff_code']) . '</td><td>' . e($r['name']) . '</td><td>' . e($r['type']) . '</td><td>' . e($r['mobile']) . '</td><td>' . e(salaryTypeLabel($r['salary_type'])) . '<br><span class="muted small">' . e(salaryRateText($r['salary_type'], (float)$r['rate'])) . '</span>' . '</td><td>' . statusBadge($r['status']) . '</td><td class="no-print">';
        if (can('staff.edit')) echo '<a class="btn btn-sm" href="?page=staff&action=edit&id=' . (int)$r['id'] . '">Edit</a>';
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
    echo paginationLinks('staff', ['q' => $search], $p, $pages, $total);
}
