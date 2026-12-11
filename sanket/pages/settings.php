<?php
// Settings: roles & permissions, custom fields, users, class profile, notifications, logs, search.
// Platform (super admin): tenants, plans, subscriptions.
function permissionList(): array {
    $mods = [
        'dashboard' => ['view'], 'masters' => ['view', 'create', 'edit', 'delete'],
        'students' => ['view', 'create', 'edit', 'delete'], 'staff' => ['view', 'create', 'edit', 'delete'],
        'fees' => ['view', 'create', 'edit', 'delete'], 'attendance' => ['view', 'create', 'edit'],
        'salary' => ['view', 'create', 'edit'], 'exams' => ['view', 'create', 'edit', 'delete'],
        'homework' => ['view', 'create', 'edit', 'delete'], 'planner' => ['view', 'create', 'edit', 'delete'],
        'notices' => ['view', 'create', 'edit', 'delete'], 'activities' => ['view', 'create', 'edit', 'delete'],
        'bench' => ['view', 'create', 'edit'], 'maintenance' => ['view', 'create', 'edit', 'delete'],
        'reports' => ['view'], 'logs' => ['view'], 'roles' => ['view', 'create', 'edit', 'delete'],
        'settings' => ['view', 'edit'], 'tenants' => ['view', 'create', 'edit'], 'plans' => ['view', 'create', 'edit'],
        'notifications' => ['view'],
    ];
    $out = [];
    foreach ($mods as $m => $acts) foreach ($acts as $a) $out[] = $m . '.' . $a;
    return $out;
}
function seedPermissions(): void {
    foreach (permissionList() as $p) {
        [$m, $a] = explode('.', $p, 2);
        execSql('INSERT IGNORE INTO permissions (name, module, action) VALUES (?,?,?)', [$p, $m, $a]);
    }
}
// Default role -> permissions matrix from Flow PDF section 3.
function defaultRolePerms(string $slug): array {
    $all = permissionList();
    $matrix = [
        'super-admin' => $all,
        'class-admin' => $all,
        'teacher' => ['dashboard.view', 'students.view', 'attendance.view', 'attendance.create', 'attendance.edit', 'salary.view', 'exams.view', 'exams.create', 'exams.edit', 'homework.view', 'homework.create', 'homework.edit', 'planner.view', 'planner.create', 'planner.edit', 'notices.view', 'notices.create', 'bench.view', 'reports.view', 'notifications.view'],
        'accountant' => ['dashboard.view', 'students.view', 'fees.view', 'fees.create', 'fees.edit', 'attendance.view', 'salary.view', 'salary.create', 'salary.edit', 'planner.view', 'notices.view', 'reports.view', 'notifications.view'],
        'student' => ['dashboard.view', 'students.view', 'fees.view', 'attendance.view', 'exams.view', 'homework.view', 'planner.view', 'notices.view', 'activities.view', 'bench.view', 'reports.view', 'notifications.view'],
        'parent' => ['dashboard.view', 'students.view', 'fees.view', 'attendance.view', 'exams.view', 'homework.view', 'planner.view', 'notices.view', 'activities.view', 'bench.view', 'reports.view', 'notifications.view'],
    ];
    return $matrix[$slug] ?? ['dashboard.view'];
}

function pageRoles(): void {
    $action = $_GET['action'] ?? 'list';
    $tid = tenantId();
    seedPermissions();
    if ($action === 'edit' && ($rid = (int)($_GET['id'] ?? 0))) {
        requirePerm('roles.edit');
        $role = q1('SELECT * FROM roles WHERE id=? AND (tenant_id=? OR tenant_id IS NULL) AND deleted_at IS NULL', [$rid, $tid]);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCsrf();
            $chosen = (array)($_POST['perms'] ?? []);
            if (!$chosen) flash('error', 'Choose at least one permission for this role.');
            else {
                execSql('DELETE FROM role_permissions WHERE role_id=?', [$rid]);
                foreach ($chosen as $pname) {
                    $p = q1('SELECT id FROM permissions WHERE name=? AND deleted_at IS NULL', [$pname]);
                    if ($p) execSql('INSERT INTO role_permissions (tenant_id, role_id, permission_id, created_by) VALUES (?,?,?,?)', [$tid, $rid, $p['id'], currentUser()['id']]);
                }
                logActivity('update', 'roles', $rid, 'Permissions updated for role ' . $role['name']);
                flash('success', 'Role permissions saved.');
                header('Location: ?page=roles'); exit;
            }
        }
        $have = array_column(q('SELECT p.name FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=? AND rp.deleted_at IS NULL', [$rid]), 'name');
        renderLayout('Edit Role', 'roles', function () use ($role, $have) {
            echo backLink('roles');
            echo '<div class="card"><h2>Permissions — ' . e($role['name']) . '</h2><p class="muted">Permission format: module.action (e.g. fees.create). API and UI both check these.</p>
            <form method="post">' . csrfField() . '<div class="formgrid">';
            $byMod = [];
            foreach (permissionList() as $p) { [$m] = explode('.', $p, 2); $byMod[$m][] = $p; }
            foreach ($byMod as $m => $ps) {
                echo '<div class="field"><label>' . e(ucfirst($m)) . '</label>';
                foreach ($ps as $p) echo '<label style="display:block;font-weight:400"><input type="checkbox" name="perms[]" value="' . e($p) . '"' . (in_array($p, $have, true) ? ' checked' : '') . '> ' . e($p) . '</label>';
                echo '</div>';
            }
            echo '</div><button class="btn btn-primary">Save permissions</button></form></div>';
        });
        return;
    }
    if ($action === 'add') {
        requirePerm('roles.create');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCsrf();
            $name = trim((string)($_POST['name'] ?? ''));
            $slug = strtolower(preg_replace('/[^a-z0-9]+/', '-', $name));
            if ($name === '') flash('error', 'Enter a name. Example: Teacher.');
            else {
                execSql('INSERT INTO roles (tenant_id, name, slug, created_by) VALUES (?,?,?,?)', [$tid, $name, $slug, currentUser()['id']]);
                flash('success', 'Role created. Now set its permissions.');
                header('Location: ?page=roles'); exit;
            }
        }
        renderLayout('Add Role', 'roles', function () {
            echo '<div class="card"><h2>New role</h2><form method="post">' . csrfField() . '<div class="field"><label>Role name *</label><input name="name" required></div><button class="btn btn-primary">Create role</button></form></div>';
        });
        return;
    }
    requirePerm('roles.view');
    $roles = q('SELECT r.*, (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id=r.id AND rp.deleted_at IS NULL) pc FROM roles r WHERE (r.tenant_id=? OR r.tenant_id IS NULL) AND r.deleted_at IS NULL ORDER BY r.name', [$tid]);
    renderLayout('Roles & Permissions', 'roles', function () use ($roles) {
        echo '<div class="pagehead"><div><h1>Roles and Permissions</h1><p class="muted">Class admin can create roles and change every permission. Server-side checks apply on every request.</p></div>';
        if (can('roles.create')) echo '<a class="btn btn-primary" href="?page=roles&action=add">+ New Role</a>';
        echo '</div><div class="tablewrap"><table><thead><tr><th>Role</th><th>Permissions</th><th>Actions</th></tr></thead><tbody>';
        foreach ($roles as $r) echo '<tr><td>' . e($r['name']) . '</td><td>' . (int)$r['pc'] . '</td><td>' . (can('roles.edit') ? '<a class="btn btn-sm" href="?page=roles&action=edit&id=' . (int)$r['id'] . '">Edit permissions</a>' : '') . '</td></tr>';
        echo '</tbody></table></div>';
    });
}

function pageCustomFields(): void {
    $action = $_GET['action'] ?? 'list';
    $tid = tenantId();
    if (in_array($action, ['add', 'edit'], true)) {
        requirePerm('settings.edit');
        $id = (int)($_GET['id'] ?? 0);
        $row = $action === 'edit' && $id ? q1('SELECT * FROM custom_fields WHERE id=? AND tenant_id=? AND deleted_at IS NULL', [$id, $tid]) : null;
        $formErrors = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCsrf();
            $label = trim((string)($_POST['label'] ?? ''));
            $module = $_POST['module'] ?? 'student';
            $key = strtolower(preg_replace('/[^a-z0-9]+/', '_', $label));
            $errors = [];
            if ($label === '' || strlen($label) > 60) $errors[] = 'Label is required (max 60).';
            $type = $_POST['field_type'] ?? 'text';
            $opts = trim((string)($_POST['options'] ?? ''));
            if (in_array($type, ['select', 'radio'], true)) {
                $parts = array_filter(array_map('trim', explode(',', $opts)));
                if (count($parts) < 2) $errors[] = 'Select/radio needs at least 2 options.';
                if (count($parts) !== count(array_unique($parts))) $errors[] = 'Options must not repeat.';
            }
            if ($errors) { $formErrors = $errors; $row = array_merge($row ?? [], $_POST); }
            else {
                $u = currentUser();
                $data = [$module, $label, $key, $type, $opts ?: null, !empty($_POST['is_required']) ? 1 : 0, !empty($_POST['is_unique']) ? 1 : 0, $_POST['min_value'] ?: null, $_POST['max_value'] ?: null, $_POST['default_value'] ?: null, $_POST['section'] ?: null, (int)($_POST['sort_order'] ?? 0)];
                if ($action === 'add') {
                    $st = db()->prepare('INSERT INTO custom_fields (tenant_id, module, label, field_key, field_type, options, is_required, is_unique, min_value, max_value, default_value, section, sort_order, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                    $st->execute(array_merge([$tid], $data, [$u['id']]));
                    flash('success', 'Custom field added. Field key "' . $key . '" is locked after save.');
                } else {
                    $st = db()->prepare('UPDATE custom_fields SET module=?, label=?, field_type=?, options=?, is_required=?, is_unique=?, min_value=?, max_value=?, default_value=?, section=?, sort_order=? WHERE id=? AND tenant_id=?');
                    $st->execute(array_merge(array_slice($data, 0, 11), [$id, $tid]));
                    flash('success', 'Custom field updated. Field key stays locked.');
                }
                header('Location: ?page=custom_fields'); exit;
            }
        }
        renderLayout('Custom Field', 'custom_fields', function () use ($row, $formErrors) {
            echo backLink('custom_fields');
            echo '<div class="card"><h2>' . ($row ? 'Edit' : 'Add') . ' custom field</h2>';
            foreach ($formErrors as $er) echo '<div class="alert alert-error">' . e($er) . '</div>';
            echo '<form method="post" class="formgrid">' . csrfField() . '
            <div class="field"><label>Module *</label><select name="module">' . selectOptions([['id' => 'student', 'label' => 'Student'], ['id' => 'staff', 'label' => 'Staff'], ['id' => 'fees', 'label' => 'Fees']], $row['module'] ?? 'student') . '</select></div>
            <div class="field"><label>Label * (max 60)</label><input name="label" value="' . e((string)($row['label'] ?? '')) . '" required></div>
            <div class="field"><label>Type *</label><select name="field_type">' . selectOptions([['id' => 'text', 'label' => 'Text'], ['id' => 'textarea', 'label' => 'Textarea'], ['id' => 'number', 'label' => 'Number'], ['id' => 'date', 'label' => 'Date'], ['id' => 'time', 'label' => 'Time'], ['id' => 'email', 'label' => 'Email'], ['id' => 'mobile', 'label' => 'Mobile'], ['id' => 'select', 'label' => 'Select'], ['id' => 'multiselect', 'label' => 'Multi-select'], ['id' => 'radio', 'label' => 'Radio'], ['id' => 'checkbox', 'label' => 'Checkbox'], ['id' => 'file', 'label' => 'File']], $row['field_type'] ?? 'text') . '</select></div>
            <div class="field"><label>Options (comma separated, for select/radio, min 2)</label><input name="options" value="' . e((string)($row['options'] ?? '')) . '"></div>
            <div class="field"><label>Section</label><input name="section" value="' . e((string)($row['section'] ?? '')) . '"></div>
            <div class="field"><label>Sort order</label><input type="number" name="sort_order" value="' . e((string)($row['sort_order'] ?? 0)) . '"></div>
            <div class="field"><label>Min value</label><input name="min_value" value="' . e((string)($row['min_value'] ?? '')) . '"></div>
            <div class="field"><label>Max value</label><input name="max_value" value="' . e((string)($row['max_value'] ?? '')) . '"></div>
            <div class="field"><label>Default value</label><input name="default_value" value="' . e((string)($row['default_value'] ?? '')) . '"></div>
            <div class="field"><label><input type="checkbox" name="is_required" value="1"' . (!empty($row['is_required']) ? ' checked' : '') . '> Required</label></div>
            <div class="field"><label><input type="checkbox" name="is_unique" value="1"' . (!empty($row['is_unique']) ? ' checked' : '') . '> Unique</label></div>
            <div class="field full"><button class="btn btn-primary">Save field</button></div></form></div>';
        });
        return;
    }
    crudPage([
        'table' => 'custom_fields', 'title' => 'Custom Field', 'perm' => 'settings', 'search_cols' => ['label', 'module'], 'list_cols' => ['module', 'label', 'field_key', 'field_type', 'is_required', 'is_active'],
        'fields' => [],
    ]);
}

function pageUsers(): void {
    $tid = tenantId();
    requirePerm('settings.view');
    if (($_GET['action'] ?? '') === 'toggle' && ($uid = (int)($_GET['id'] ?? 0))) {
        requirePerm('settings.edit'); checkCsrf();
        $u = q1('SELECT * FROM users WHERE id=? AND tenant_id=? AND deleted_at IS NULL', [$uid, $tid]);
        if ($u) execSql('UPDATE users SET status=? WHERE id=?', [$u['status'] === 'active' ? 'suspended' : 'active', $uid]);
        header('Location: ?page=users'); exit;
    }
    $rows = q('SELECT u.*, r.name AS role_name FROM users u LEFT JOIN roles r ON r.id=u.role_id WHERE u.tenant_id=? AND u.deleted_at IS NULL ORDER BY u.name', [$tid]);
    renderLayout('Users', 'users', function () use ($rows) {
        echo '<div class="pagehead"><div><h1>Logins</h1><p class="muted">Logins are created automatically from Students and Staff. Suspend a login here.</p></div></div>';
        echo '<div class="tablewrap"><table><thead><tr><th>Name</th><th>Login ID</th><th>Role</th><th>Mobile</th><th>Status</th><th>Last login</th><th>Actions</th></tr></thead><tbody>';
        foreach ($rows as $r) echo '<tr><td>' . e($r['name']) . '</td><td>' . e($r['login_id']) . '</td><td>' . e($r['role_name'] ?? '-') . '</td><td>' . e($r['mobile'] ?? '-') . '</td><td>' . statusBadge($r['status']) . '</td><td>' . e($r['last_login_at'] ?? '-') . '</td><td class="no-print"><form method="post" style="display:inline"><input type="hidden" name="csrf" value="' . csrf() . '"><button class="btn btn-sm" formaction="?page=users&action=toggle&id=' . (int)$r['id'] . '">' . ($r['status'] === 'active' ? 'Suspend' : 'Activate') . '</button></form></td></tr>';
        echo '</tbody></table></div>';
    });
}

function pageTenants(): void {
    crudPage([
        'table' => 'tenants', 'title' => 'Tuition Class', 'perm' => 'tenants', 'search_cols' => ['name', 'code', 'email'], 'list_cols' => ['name', 'code', 'owner_name', 'mobile', 'expiry_date', 'status'],
        'fields' => [
            ['name' => 'name', 'label' => 'Class name', 'required' => true, 'validate' => fn($v) => (strlen($v) < 3 || strlen($v) > 100) ? 'Class name must be 3-100 characters.' : null],
            ['name' => 'code', 'label' => 'Class code / subdomain (a-z, 0-9, hyphen)', 'required' => true, 'unique' => true, 'validate' => fn($v) => !preg_match('/^[a-z0-9-]+$/', $v) ? 'Code can only use a-z, 0-9 and hyphen.' : null],
            ['name' => 'owner_name', 'label' => 'Owner name', 'required' => true],
            ['name' => 'mobile', 'label' => 'Mobile (10 digit)', 'required' => true, 'validate' => fn($v) => !preg_match('/^[0-9]{10}$/', $v) ? 'Mobile must be 10 digits.' : null],
            ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true],
            ['name' => 'plan_id', 'label' => 'Plan', 'type' => 'select', 'options' => options('plans'), 'required' => true],
            ['name' => 'expiry_date', 'label' => 'Expiry date', 'type' => 'date', 'required' => true],
            ['name' => 'student_limit', 'label' => 'Student limit', 'type' => 'number', 'required' => true, 'default' => '50', 'validate' => fn($v) => ((int)$v < 1) ? 'Student limit must be at least 1.' : null],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => [['id' => 'active', 'label' => 'Active'], ['id' => 'suspended', 'label' => 'Suspended']]],
            ['name' => 'address', 'label' => 'Address', 'type' => 'textarea', 'full' => true],
        ],
    ]);
}

function pagePlans(): void {
    crudPage([
        'table' => 'plans', 'title' => 'Plan', 'perm' => 'plans', 'search_cols' => ['name'], 'list_cols' => ['name', 'price', 'student_limit', 'duration_days', 'is_active'],
        'fields' => [
            ['name' => 'name', 'label' => 'Plan name', 'required' => true],
            ['name' => 'price', 'label' => 'Price (Rs)', 'type' => 'number', 'required' => true],
            ['name' => 'student_limit', 'label' => 'Student limit', 'type' => 'number', 'required' => true],
            ['name' => 'duration_days', 'label' => 'Duration (days)', 'type' => 'number', 'required' => true, 'default' => '365'],
            ['name' => 'features', 'label' => 'Features', 'type' => 'textarea', 'full' => true],
            ['name' => 'is_active', 'label' => 'Active (1 = yes)', 'type' => 'number', 'default' => '1'],
        ],
        'format' => ['price' => fn($v) => money((float)$v), 'is_active' => fn($v) => $v ? 'Yes' : 'No'],
    ]);
}

function pageSubscriptions(): void {
    crudPage([
        'table' => 'subscriptions', 'title' => 'Subscription', 'perm' => 'plans', 'search_cols' => ['status'], 'list_cols' => ['tenant_id', 'plan_id', 'start_date', 'end_date', 'amount', 'status'],
        'fields' => [
            ['name' => 'tenant_id', 'label' => 'Class ka number', 'type' => 'number', 'required' => true],
            ['name' => 'plan_id', 'label' => 'Plan', 'type' => 'select', 'options' => options('plans'), 'required' => true],
            ['name' => 'start_date', 'label' => 'Start date', 'type' => 'date', 'required' => true],
            ['name' => 'end_date', 'label' => 'End date', 'type' => 'date', 'required' => true, 'validate' => fn($v, $d) => ($d['start_date'] ?? '') && $v <= $d['start_date'] ? 'End date must be after start date.' : null],
            ['name' => 'amount', 'label' => 'Amount (Rs)', 'type' => 'number', 'required' => true],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => [['id' => 'active', 'label' => 'Active'], ['id' => 'expired', 'label' => 'Expired'], ['id' => 'cancelled', 'label' => 'Cancelled']]],
        ],
        'format' => [
            'tenant_id' => fn($v) => e(q1('SELECT name FROM tenants WHERE id=?', [$v])['name'] ?? $v),
            'plan_id' => fn($v) => e(q1('SELECT name FROM plans WHERE id=?', [$v])['name'] ?? '-'),
            'amount' => fn($v) => money((float)$v),
        ],
    ]);
}

function pageNotifications(): void {
    $tid = tenantId();
    requirePerm('notifications.view');
    if (($_GET['action'] ?? '') === 'read') {
        execSql('UPDATE notifications SET is_read=1 WHERE tenant_id=? AND deleted_at IS NULL', [$tid]);
        header('Location: ?page=notifications'); exit;
    }
    $rows = q('SELECT n.*, s.full_name FROM notifications n LEFT JOIN students s ON s.id=n.student_id WHERE n.tenant_id=? AND n.deleted_at IS NULL ORDER BY n.created_at DESC LIMIT 60', [$tid]);
    renderLayout('Notifications', 'notifications', function () use ($rows) {
        echo '<div class="pagehead"><div><h1>Notifications</h1><p class="muted">WhatsApp-style parent notification log. No real SMS is sent yet; each message is stored here so parents can be messaged from it.</p></div><a class="btn" href="?page=notifications&action=read">Mark all read</a></div>';
        if (!$rows) { echo emptyState('No notifications yet.'); return; }
        foreach ($rows as $n) {
            echo '<div class="card" style="margin-bottom:10px"><p><strong>' . e($n['title']) . '</strong> ' . ($n['is_read'] ? '' : badge('New', 'info')) . ' <span class="muted small">' . e($n['created_at']) . ' · ' . e($n['channel']) . ' · ' . e($n['event_type'] ?? '') . '</span></p><p>' . e($n['message']) . '</p>' . ($n['full_name'] ? '<p class="muted small">Student: ' . e($n['full_name']) . '</p>' : '') . '</div>';
        }
    });
}

function pageLogs(): void {
    $tid = tenantId();
    requirePerm('logs.view');
    [$tw, $tp] = isSuperAdmin() ? ['1=1', []] : tenantWhere('l');
    $rows = q('SELECT l.*, u.name AS user_name FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id WHERE l.deleted_at IS NULL AND ' . $tw . ' ORDER BY l.created_at DESC LIMIT 100', $tp);
    renderLayout('Activity Logs', 'logs', function () use ($rows) {
        echo '<div class="pagehead"><div><h1>Recent Activity</h1><p class="muted">Every important action is recorded with user and time.</p></div></div>';
        if (!$rows) { echo emptyState('No activity yet.'); return; }
        echo '<div class="tablewrap"><table><thead><tr><th>Time</th><th>User</th><th>Action</th><th>Module</th><th>Details</th></tr></thead><tbody>';
        foreach ($rows as $r) echo '<tr><td>' . e($r['created_at']) . '</td><td>' . e($r['user_name'] ?? '-') . '</td><td>' . e($r['action']) . '</td><td>' . e($r['module'] ?? '-') . '</td><td>' . e($r['details'] ?? '-') . '</td></tr>';
        echo '</tbody></table></div>';
    });
}

function pageSearch(): void {
    $tid = tenantId();
    $qstr = trim((string)($_GET['q'] ?? ''));
    renderLayout('Search', 'search', function () use ($tid, $qstr) {
        echo '<h1>Search results for "' . e($qstr) . '"</h1>';
        if ($qstr === '') { echo emptyState('Type a search in the top bar.'); return; }
        $like = '%' . $qstr . '%';
        $students = can('students.view') ? q('SELECT id, full_name, admission_no FROM students WHERE tenant_id=? AND deleted_at IS NULL AND (full_name LIKE ? OR admission_no LIKE ? OR parent_mobile LIKE ?) LIMIT 10', [$tid, $like, $like, $like]) : [];
        $staff = can('staff.view') ? q('SELECT id, name, staff_code FROM staff WHERE tenant_id=? AND deleted_at IS NULL AND (name LIKE ? OR mobile LIKE ? OR staff_code LIKE ?) LIMIT 10', [$tid, $like, $like, $like]) : [];
        $receipts = can('fees.view') ? q('SELECT id, receipt_no, amount FROM payments WHERE tenant_id=? AND deleted_at IS NULL AND receipt_no LIKE ? LIMIT 10', [$tid, $like]) : [];
        echo '<div class="grid cards"><div class="card"><h2>Students</h2>';
        foreach ($students as $s) echo '<p><a href="?page=students&action=view&id=' . (int)$s['id'] . '">' . e($s['full_name']) . '</a> <span class="muted small">' . e($s['admission_no']) . '</span></p>';
        if (!$students) echo '<p class="muted">No students found.</p>';
        echo '</div><div class="card"><h2>Staff</h2>';
        foreach ($staff as $s) echo '<p><a href="?page=staff&action=edit&id=' . (int)$s['id'] . '">' . e($s['name']) . '</a> <span class="muted small">' . e($s['staff_code']) . '</span></p>';
        if (!$staff) echo '<p class="muted">No staff found.</p>';
        echo '</div><div class="card"><h2>Receipts</h2>';
        foreach ($receipts as $r) echo '<p><a href="?page=payments&action=receipt&id=' . (int)$r['id'] . '">' . e($r['receipt_no']) . '</a> · ' . money((float)$r['amount']) . '</p>';
        if (!$receipts) echo '<p class="muted">No receipts found.</p>';
        echo '</div></div>';
    });
}

function pageSettings(): void {
    renderLayout('Settings', 'settings', function () {
        $tiles = [
            ['Class Profile', 'Name, code, owner, limits', '?page=tenants'],
            ['Roles & Permissions', 'Roles and module.action permissions', '?page=roles'],
            ['Custom Fields', 'Dynamic fields for students, staff, fees', '?page=custom_fields'],
            ['Users', 'Logins, suspend / activate', '?page=users'],
            ['Notifications', 'WhatsApp-style parent notification log', '?page=notifications'],
            ['Activity Logs', 'Audit trail of actions', '?page=logs'],
            ['Subscription', 'Plan and expiry', '?page=subscriptions'],
        ];
        if (isSuperAdmin()) $tiles[] = ['Plans', 'SaaS plans', '?page=plans'];
        if (isClassAdmin()) {
            $tiles[] = ['Backup and Restore', 'Class data file, safe restore of missing records', '?page=backup'];
            $tiles[] = ['Deleted Records', 'Bring back a deleted student, expense or batch', '?page=deleted'];
            $tiles[] = ['Import Students', 'Many admissions from one Excel file', '?page=student_import'];
        }
        echo '<div class="pagehead"><div><h1>Settings</h1><p class="muted">Grouped settings. Danger zone actions are separate and need confirmation.</p></div></div><div class="grid cards">';
        foreach ($tiles as [$t, $d, $link]) echo '<div class="card"><h2>' . e($t) . '</h2><p class="muted">' . e($d) . '</p><a class="btn" href="' . e($link) . '">Open →</a></div>';
        echo '</div><div class="card" style="margin-top:16px;border-color:var(--color-danger)"><h2>Danger zone</h2><p class="muted">Deleting a tenant or a class removes its data (soft delete: records are hidden, not wiped). Use the tenant list to suspend a class instead of deleting it.</p></div>';
    });
}
