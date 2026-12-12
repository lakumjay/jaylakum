<?php
declare(strict_types=1);

/**
 * Staff and partners: separate logins, roles with a permission matrix,
 * people (partners, staff, drivers, collectors) for every dropdown, and
 * the activity log with old and new values.
 *
 * A user is deactivated, never erased, so old entries keep their name.
 * The last active partner cannot be deactivated or moved to another role,
 * and the partner role keeps every permission.
 */

/** @return array<string,string> */
function st_kinds(): array
{
    return [
        'partner' => 'ભાગીદાર', 'staff' => 'સ્ટાફ',
        'driver' => 'ડ્રાઇવર', 'collector' => 'ઉઘરાણી કરનાર',
    ];
}

function st_valid_date(string $d): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $t = strtotime($d);
    return $t !== false && date('Y-m-d', $t) === $d;
}

function st_permission_label(string $perm): string
{
    $special = [
        'discount.give' => 'વળતર આપવું',
        'entries.old_edit' => 'જૂની એન્ટ્રી સુધારવી',
        'payments.reverse' => 'ચુકવણી ઉલટાવવી',
        'expenses.approve' => 'ખર્ચ મંજૂર કરવો',
        'settings.edit' => 'સેટિંગ બદલવું',
        'backup.manage' => 'બેકઅપ અને રિસ્ટોર',
    ];
    if (isset($special[$perm])) {
        return $special[$perm];
    }
    $actions = [
        'view' => 'જોવું', 'add' => 'ઉમેરવું', 'edit' => 'સુધારવું',
        'delete' => 'કાઢવું', 'approve' => 'મંજૂર કરવું', 'reverse' => 'ઉલટાવવું',
        'give' => 'આપવું', 'manage' => 'સંભાળવું',
    ];
    $parts = explode('.', $perm, 2);
    $module = $parts[0];
    $action = $parts[1] ?? '';
    $modules = defined('MODULES') && is_array(MODULES) ? MODULES : [];
    $moduleLabel = (string)($modules[$module] ?? $module);
    return $moduleLabel . ' - ' . ($actions[$action] ?? $action);
}

function st_active_partners(): int
{
    return (int)val(
        "SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id
          WHERE r.slug = 'partner' AND u.active = 1 AND u.deleted_at IS NULL"
    );
}

function st_user_with_role(int $id): ?array
{
    return row(
        'SELECT u.*, r.slug AS role_slug, r.name_gu AS role_name FROM users u
           JOIN roles r ON r.id = u.role_id
          WHERE u.id = ? AND u.deleted_at IS NULL',
        [$id]
    );
}

/** True when this change would leave the business with no partner login. */
function st_would_orphan(array $user, bool $stillActivePartner): bool
{
    return (string)$user['role_slug'] === 'partner'
        && (int)$user['active'] === 1
        && !$stillActivePartner
        && st_active_partners() <= 1;
}

function st_password_from_post(string $field, string $confirmField): ?string
{
    $password = (string)($_POST[$field] ?? ''); // raw: post() trims
    if (strlen($password) < 8) {
        return null;
    }
    if ($password !== (string)($_POST[$confirmField] ?? '')) {
        return null;
    }
    return $password;
}

function page_staff(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        $action = post('action');
        $id = (int)post('id');
        $me = current_user();
        $myId = $me === null ? 0 : (int)$me['id'];

        if ($action === 'create_user') {
            require_can('staff.add');
            $name = trim(post('name'));
            $username = trim(post('username'));
            $phone = trim(post('phone'));
            $roleId = (int)post('role_id');
            $role = row('SELECT * FROM roles WHERE id = ?', [$roleId]);
            if ($name === '' || $username === '') {
                flash('નામ અને વપરાશકર્તા નામ બંને લખો.', 'error');
                redirect('staff');
            }
            if (!preg_match('/^[A-Za-z0-9._\-]{3,40}$/', $username)) {
                flash('વપરાશકર્તા નામ અંગ્રેજી અક્ષર, આંકડા કે ટપકામાં 3 થી 40 અક્ષરનું રાખો.', 'error');
                redirect('staff');
            }
            if ($role === null) {
                flash('ભૂમિકા પસંદ કરો.', 'error');
                redirect('staff');
            }
            if (row('SELECT id FROM users WHERE username = ?', [$username]) !== null) {
                flash('આ વપરાશકર્તા નામ પહેલેથી વપરાય છે.', 'error');
                redirect('staff');
            }
            $password = st_password_from_post('password', 'confirm_password');
            if ($password === null) {
                flash('પાસવર્ડ ઓછામાં ઓછા 8 અક્ષરનો રાખો અને બંને વાર સરખો લખો.', 'error');
                redirect('staff');
            }
            $newId = insert('users', [
                'name' => $name,
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role_id' => $roleId,
                'phone' => $phone !== '' ? $phone : null,
                'active' => 1,
                'failed_attempts' => 0,
                'created_by' => $myId > 0 ? $myId : null,
                'updated_by' => $myId > 0 ? $myId : null,
            ]);
            // A linked people row, so the new partner or driver shows up in
            // collector, driver and spent by dropdowns at once.
            $kind = in_array((string)$role['slug'], ['partner', 'driver', 'staff'], true)
                ? (string)$role['slug'] : 'staff';
            insert('people', [
                'name' => $name, 'kind' => $kind,
                'phone' => $phone !== '' ? $phone : null,
                'user_id' => $newId, 'active' => 1,
            ]);
            audit('staff', 'user_add', 'user:' . $newId, null, [
                'name' => $name, 'username' => $username, 'role' => (string)$role['slug'],
            ]);
            flash('લોગિન બની ગયું. પાસવર્ડ એ વ્યક્તિને જાતે આપો.');
            redirect('staff');
        }

        if ($action === 'edit_user') {
            require_can('staff.edit');
            $user = st_user_with_role($id);
            if ($user === null) {
                flash('વપરાશકર્તા મળ્યો નથી.', 'error');
                redirect('staff');
            }
            $name = trim(post('name'));
            $username = trim(post('username'));
            $phone = trim(post('phone'));
            $roleId = (int)post('role_id');
            $role = row('SELECT * FROM roles WHERE id = ?', [$roleId]);
            $active = post('active', '1') === '1' ? 1 : 0;
            if ($name === '' || $username === '' || $role === null) {
                flash('નામ, વપરાશકર્તા નામ અને ભૂમિકા જરૂરી છે.', 'error');
                redirect('staff', ['edit' => $id]);
            }
            if (!preg_match('/^[A-Za-z0-9._\-]{3,40}$/', $username)) {
                flash('વપરાશકર્તા નામ અંગ્રેજી અક્ષર, આંકડા કે ટપકામાં 3 થી 40 અક્ષરનું રાખો.', 'error');
                redirect('staff', ['edit' => $id]);
            }
            if (row('SELECT id FROM users WHERE username = ? AND id <> ?', [$username, $id]) !== null) {
                flash('આ વપરાશકર્તા નામ બીજું કોઈ વાપરે છે.', 'error');
                redirect('staff', ['edit' => $id]);
            }
            if ($id === $myId && $active === 0) {
                flash('તમે તમારું પોતાનું ખાતું બંધ કરી શકો નહીં.', 'error');
                redirect('staff', ['edit' => $id]);
            }
            if (st_would_orphan($user, $active === 1 && (string)$role['slug'] === 'partner')) {
                flash('આ છેલ્લો ચાલુ ભાગીદાર છે. પહેલા બીજો ભાગીદાર બનાવો.', 'error');
                redirect('staff', ['edit' => $id]);
            }
            $old = [
                'name' => (string)$user['name'], 'username' => (string)$user['username'],
                'phone' => $user['phone'], 'role' => (string)$user['role_slug'],
                'active' => (int)$user['active'],
            ];
            update_row('users', $id, [
                'name' => $name, 'username' => $username,
                'phone' => $phone !== '' ? $phone : null,
                'role_id' => $roleId, 'active' => $active,
                'updated_by' => $myId > 0 ? $myId : null,
            ]);
            q('UPDATE people SET name = ?, phone = ?, active = ? WHERE user_id = ? AND deleted_at IS NULL',
                [$name, $phone !== '' ? $phone : null, $active, $id]);
            audit('staff', 'user_edit', 'user:' . $id, $old, [
                'name' => $name, 'username' => $username, 'phone' => $phone,
                'role' => (string)$role['slug'], 'active' => $active,
            ]);
            flash('માહિતી સાચવી.');
            redirect('staff');
        }

        if ($action === 'toggle_user') {
            require_can('staff.edit');
            $user = st_user_with_role($id);
            if ($user === null) {
                flash('વપરાશકર્તા મળ્યો નથી.', 'error');
                redirect('staff');
            }
            $active = (int)$user['active'] === 1 ? 0 : 1;
            if ($id === $myId && $active === 0) {
                flash('તમે તમારું પોતાનું ખાતું બંધ કરી શકો નહીં.', 'error');
                redirect('staff');
            }
            if (st_would_orphan($user, $active === 1 && (string)$user['role_slug'] === 'partner')) {
                flash('આ છેલ્લો ચાલુ ભાગીદાર છે, એને બંધ કરી શકાય નહીં.', 'error');
                redirect('staff');
            }
            update_row('users', $id, [
                'active' => $active, 'failed_attempts' => 0, 'locked_until' => null,
                'updated_by' => $myId > 0 ? $myId : null,
            ]);
            audit('staff', $active === 1 ? 'user_activate' : 'user_deactivate', 'user:' . $id,
                ['active' => (int)$user['active']], ['active' => $active]);
            flash($active === 1 ? 'ખાતું ફરી ચાલુ કર્યું.' : 'ખાતું બંધ કર્યું. જૂની એન્ટ્રીમાં નામ રહેશે.');
            redirect('staff');
        }

        if ($action === 'reset_password') {
            require_can('staff.edit');
            $user = st_user_with_role($id);
            if ($user === null) {
                flash('વપરાશકર્તા મળ્યો નથી.', 'error');
                redirect('staff');
            }
            $password = st_password_from_post('password', 'confirm_password');
            if ($password === null) {
                flash('પાસવર્ડ ઓછામાં ઓછા 8 અક્ષરનો રાખો અને બંને વાર સરખો લખો.', 'error');
                redirect('staff');
            }
            update_row('users', $id, [
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'failed_attempts' => 0, 'locked_until' => null,
                'updated_by' => $myId > 0 ? $myId : null,
            ]);
            audit('staff', 'password_reset', 'user:' . $id);
            flash('પાસવર્ડ બદલી આપ્યો. નવો પાસવર્ડ એ વ્યક્તિને જાતે આપો.');
            redirect('staff');
        }

        if ($action === 'save_role') {
            require_can($id > 0 ? 'staff.edit' : 'staff.add');
            $name = trim(post('name_gu'));
            if ($name === '') {
                flash('ભૂમિકાનું નામ લખો.', 'error');
                redirect('staff', ['tab' => 'roles']);
            }
            if ($id > 0) {
                $role = row('SELECT * FROM roles WHERE id = ?', [$id]);
                if ($role === null) {
                    flash('ભૂમિકા મળી નથી.', 'error');
                    redirect('staff', ['tab' => 'roles']);
                }
                update_row('roles', $id, ['name_gu' => $name]);
                audit('staff', 'role_edit', 'role:' . $id,
                    ['name_gu' => (string)$role['name_gu']], ['name_gu' => $name]);
                flash('ભૂમિકાનું નામ સાચવ્યું.');
                redirect('staff', ['tab' => 'roles', 'role' => $id]);
            }
            $slug = strtolower(trim(post('slug')));
            if ($slug === '') {
                $slug = 'role_' . date('ymdHis');
            }
            if (!preg_match('/^[a-z0-9_]{2,40}$/', $slug)) {
                flash('ભૂમિકાનો કોડ નાના અંગ્રેજી અક્ષર, આંકડા કે અન્ડરસ્કોરમાં રાખો.', 'error');
                redirect('staff', ['tab' => 'roles']);
            }
            if (row('SELECT id FROM roles WHERE slug = ?', [$slug]) !== null) {
                flash('આ કોડની ભૂમિકા પહેલેથી છે.', 'error');
                redirect('staff', ['tab' => 'roles']);
            }
            $newId = insert('roles', ['slug' => $slug, 'name_gu' => $name, 'is_system' => 0]);
            audit('staff', 'role_add', 'role:' . $newId, null, ['slug' => $slug, 'name_gu' => $name]);
            flash('ભૂમિકા બની. હવે એની પરવાનગીઓ નક્કી કરો.');
            redirect('staff', ['tab' => 'roles', 'role' => $newId]);
        }

        if ($action === 'delete_role') {
            require_can('staff.delete');
            $role = row('SELECT * FROM roles WHERE id = ?', [$id]);
            if ($role === null) {
                flash('ભૂમિકા મળી નથી.', 'error');
                redirect('staff', ['tab' => 'roles']);
            }
            if ((int)$role['is_system'] === 1) {
                flash('સિસ્ટમની ભૂમિકા કાઢી શકાય નહીં.', 'error');
                redirect('staff', ['tab' => 'roles']);
            }
            $inUse = (int)val('SELECT COUNT(*) FROM users WHERE role_id = ? AND deleted_at IS NULL', [$id]);
            if ($inUse > 0) {
                flash('આ ભૂમિકામાં ' . num($inUse) . ' વપરાશકર્તા છે. પહેલા એમની ભૂમિકા બદલો.', 'error');
                redirect('staff', ['tab' => 'roles']);
            }
            q('DELETE FROM role_permissions WHERE role_id = ?', [$id]);
            q('DELETE FROM roles WHERE id = ?', [$id]);
            audit('staff', 'role_delete', 'role:' . $id, $role, null);
            flash('ભૂમિકા કાઢી.');
            redirect('staff', ['tab' => 'roles']);
        }

        if ($action === 'save_permissions') {
            require_can('staff.edit');
            $roleId = (int)post('role_id');
            $role = row('SELECT * FROM roles WHERE id = ?', [$roleId]);
            if ($role === null) {
                flash('ભૂમિકા મળી નથી.', 'error');
                redirect('staff', ['tab' => 'roles']);
            }
            if ((string)$role['slug'] === 'partner') {
                flash('ભાગીદાર પાસે બધી પરવાનગી રહે છે, એ ઓછી કરી શકાય નહીં.', 'error');
                redirect('staff', ['tab' => 'roles', 'role' => $roleId]);
            }
            $all = all_permissions();
            $sent = $_POST['permissions'] ?? [];
            $sent = is_array($sent) ? $sent : [];
            $wanted = [];
            foreach ($sent as $perm) {
                if (is_string($perm) && in_array($perm, $all, true)) {
                    $wanted[] = $perm;
                }
            }
            $wanted = array_values(array_unique($wanted));
            $old = array_column(
                rows('SELECT permission FROM role_permissions WHERE role_id = ? ORDER BY permission', [$roleId]),
                'permission'
            );
            $pdo = db();
            $pdo->beginTransaction();
            try {
                q('DELETE FROM role_permissions WHERE role_id = ?', [$roleId]);
                foreach ($wanted as $perm) {
                    q('INSERT INTO role_permissions (role_id, permission) VALUES (?, ?)', [$roleId, $perm]);
                }
                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                flash('પરવાનગીઓ સાચવાઈ નહીં: ' . $ex->getMessage(), 'error');
                redirect('staff', ['tab' => 'roles', 'role' => $roleId]);
            }
            audit('staff', 'permissions', 'role:' . $roleId . ' ' . (string)$role['slug'], $old, $wanted);
            flash('પરવાનગીઓ સાચવી.');
            redirect('staff', ['tab' => 'roles', 'role' => $roleId]);
        }

        if ($action === 'save_person') {
            require_can($id > 0 ? 'staff.edit' : 'staff.add');
            $name = trim(post('name'));
            $kind = post('kind');
            $phone = trim(post('phone'));
            $userId = (int)post('user_id') > 0 ? (int)post('user_id') : null;
            if ($name === '' || !isset(st_kinds()[$kind])) {
                flash('નામ અને પ્રકાર જરૂરી છે.', 'error');
                redirect('staff', ['tab' => 'people']);
            }
            if ($userId !== null
                && row('SELECT id FROM users WHERE id = ? AND deleted_at IS NULL', [$userId]) === null) {
                $userId = null;
            }
            $data = [
                'name' => $name, 'kind' => $kind,
                'phone' => $phone !== '' ? $phone : null,
                'user_id' => $userId,
                'active' => post('active', '1') === '1' ? 1 : 0,
            ];
            if ($id > 0) {
                $old = row('SELECT * FROM people WHERE id = ? AND deleted_at IS NULL', [$id]);
                if ($old === null) {
                    flash('વ્યક્તિ મળી નથી.', 'error');
                    redirect('staff', ['tab' => 'people']);
                }
                update_row('people', $id, $data);
                audit('staff', 'person_edit', 'person:' . $id, $old, $data);
                flash('માહિતી સાચવી.');
            } else {
                $newId = insert('people', $data);
                audit('staff', 'person_add', 'person:' . $newId, null, $data);
                flash('નામ ઉમેરાયું. હવે એ દરેક ડ્રોપડાઉનમાં દેખાશે.');
            }
            redirect('staff', ['tab' => 'people']);
        }

        if ($action === 'toggle_person' || $action === 'delete_person') {
            require_can($action === 'delete_person' ? 'staff.delete' : 'staff.edit');
            $person = row('SELECT * FROM people WHERE id = ? AND deleted_at IS NULL', [$id]);
            if ($person === null) {
                flash('વ્યક્તિ મળી નથી.', 'error');
                redirect('staff', ['tab' => 'people']);
            }
            if ($action === 'delete_person') {
                soft_delete('people', $id);
                audit('staff', 'person_delete', 'person:' . $id, $person, null);
                flash('નામ યાદીમાંથી કાઢ્યું. જૂની એન્ટ્રીમાં નામ રહેશે.');
            } else {
                $active = (int)$person['active'] === 1 ? 0 : 1;
                update_row('people', $id, ['active' => $active]);
                audit('staff', $active === 1 ? 'person_activate' : 'person_deactivate',
                    'person:' . $id, ['active' => (int)$person['active']], ['active' => $active]);
                flash($active === 1 ? 'નામ ફરી ચાલુ કર્યું.' : 'નામ બંધ કર્યું.');
            }
            redirect('staff', ['tab' => 'people']);
        }

        flash('અજાણી ક્રિયા.', 'error');
        redirect('staff');
    }

    $tabs = [
        'users' => 'લોગિન અને ભાગીદાર',
        'roles' => 'ભૂમિકા અને પરવાનગી',
        'people' => 'સ્ટાફ, ડ્રાઇવર અને ઉઘરાણી',
        'activity' => 'કામગીરીનો ઇતિહાસ',
    ];
    $tab = isset($tabs[getp('tab')]) ? getp('tab') : 'users';
    ?>
<div class="page-head"><h1>સ્ટાફ અને ભાગીદાર</h1></div>
<div class="tabs">
  <?php foreach ($tabs as $k => $label): ?>
    <a class="tab<?= $tab === $k ? ' active' : '' ?>" href="<?= e(url('staff', ['tab' => $k])) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>
    <?php
    match ($tab) {
        'roles' => st_roles_tab(),
        'people' => st_people_tab(),
        'activity' => st_activity_tab(),
        default => st_users_tab(),
    };
}

function st_users_tab(): void
{
    $roles = rows('SELECT id, name_gu FROM roles ORDER BY is_system DESC, id');
    $users = rows(
        'SELECT u.*, r.name_gu AS role_name, r.slug AS role_slug,
                (SELECT COUNT(*) FROM activity_log a WHERE a.user_id = u.id) AS actions
           FROM users u JOIN roles r ON r.id = u.role_id
          WHERE u.deleted_at IS NULL ORDER BY u.active DESC, u.name'
    );
    $editId = (int)getp('edit');
    $editing = $editId > 0 ? st_user_with_role($editId) : null;
    $me = current_user();
    ?>
<?php if ($editing !== null && can('staff.edit')): ?>
<div class="card mb">
  <h2>લોગિન સુધારો: <?= e($editing['name']) ?></h2>
  <form class="form" method="post" action="<?= e(url('staff')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="edit_user">
    <input type="hidden" name="id" value="<?= (int)$editing['id'] ?>">
    <div class="row">
      <div class="field"><label for="su-name">નામ</label>
        <input class="input" id="su-name" name="name" type="text" value="<?= e($editing['name']) ?>" required></div>
      <div class="field"><label for="su-username">વપરાશકર્તા નામ</label>
        <input class="input" id="su-username" name="username" type="text" value="<?= e($editing['username']) ?>" required></div>
      <div class="field"><label for="su-phone">મોબાઇલ</label>
        <input class="input" id="su-phone" name="phone" type="tel" value="<?= e($editing['phone'] ?? '') ?>"></div>
      <div class="field"><label for="su-role">ભૂમિકા</label>
        <select id="su-role" name="role_id" required>
          <?= options($roles, 'id', 'name_gu', (int)$editing['role_id']) ?></select></div>
      <div class="field"><label for="su-active">સ્થિતિ</label>
        <select id="su-active" name="active">
          <option value="1"<?= (int)$editing['active'] === 1 ? ' selected' : '' ?>>ચાલુ</option>
          <option value="0"<?= (int)$editing['active'] === 0 ? ' selected' : '' ?>>બંધ</option>
        </select></div>
    </div>
    <button class="btn btn-primary" type="submit">સાચવો</button>
    <a class="btn btn-ghost" href="<?= e(url('staff')) ?>">રદ કરો</a>
  </form>
</div>
<?php elseif (can('staff.add')): ?>
<div class="card mb">
  <h2>નવું લોગિન</h2>
  <p class="muted">બીજા ભાગીદારને અલગ લોગિન આપો, એટલે કોણે શું કર્યું એ ઇતિહાસમાં અલગ દેખાય.</p>
  <form class="form" method="post" action="<?= e(url('staff')) ?>" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create_user">
    <div class="row">
      <div class="field"><label for="nu-name">નામ</label>
        <input class="input" id="nu-name" name="name" type="text" required></div>
      <div class="field"><label for="nu-username">વપરાશકર્તા નામ</label>
        <input class="input" id="nu-username" name="username" type="text" required></div>
      <div class="field"><label for="nu-phone">મોબાઇલ</label>
        <input class="input" id="nu-phone" name="phone" type="tel"></div>
      <div class="field"><label for="nu-role">ભૂમિકા</label>
        <select id="nu-role" name="role_id" required>
          <option value="">પસંદ કરો</option><?= options($roles, 'id', 'name_gu') ?></select></div>
    </div>
    <div class="row">
      <div class="field"><label for="nu-password">પાસવર્ડ (ઓછામાં ઓછા 8 અક્ષર)</label>
        <input class="input" id="nu-password" name="password" type="password" minlength="8"
               autocomplete="new-password" required></div>
      <div class="field"><label for="nu-confirm">પાસવર્ડ ફરી લખો</label>
        <input class="input" id="nu-confirm" name="confirm_password" type="password" minlength="8"
               autocomplete="new-password" required></div>
    </div>
    <button class="btn btn-primary" type="submit">લોગિન બનાવો</button>
  </form>
</div>
<?php endif; ?>

<div class="table-wrap">
<table>
  <thead><tr><th>નામ</th><th>વપરાશકર્તા નામ</th><th>ભૂમિકા</th><th>મોબાઇલ</th>
    <th>છેલ્લું લોગિન</th><th>કામગીરી</th><th>સ્થિતિ</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($users as $u): ?>
    <tr>
      <td><?= e($u['name']) ?><?= $me !== null && (int)$me['id'] === (int)$u['id'] ? ' <span class="badge badge-info">તમે</span>' : '' ?></td>
      <td><?= e($u['username']) ?></td>
      <td><?= e($u['role_name']) ?></td>
      <td><?= e($u['phone'] ?? '-') ?></td>
      <td><?= e(!empty($u['last_login_at'])
          ? in_date(substr((string)$u['last_login_at'], 0, 10)) . ' ' . date('h:i A', (int)strtotime((string)$u['last_login_at']))
          : 'ક્યારેય નહીં') ?></td>
      <td><a href="<?= e(url('staff', ['tab' => 'activity', 'user_id' => (int)$u['id']])) ?>">
        <?= e(num($u['actions'])) ?> એન્ટ્રી</a></td>
      <td><span class="badge <?= (int)$u['active'] === 1 ? 'badge-ok' : 'badge-bad' ?>">
            <?= (int)$u['active'] === 1 ? 'ચાલુ' : 'બંધ' ?></span>
        <?php if (!empty($u['locked_until']) && strtotime((string)$u['locked_until']) > time()): ?>
          <span class="badge badge-warn">થોડો સમય બંધ</span>
        <?php endif; ?></td>
      <td class="right">
        <span class="flex gap">
        <?php if (can('staff.edit')): ?>
          <a class="btn btn-sm btn-ghost" href="<?= e(url('staff', ['edit' => (int)$u['id']])) ?>">સુધારો</a>
          <form method="post" action="<?= e(url('staff')) ?>"
                data-confirm="<?= (int)$u['active'] === 1 ? 'આ ખાતું બંધ કરવું છે?' : 'આ ખાતું ફરી ચાલુ કરવું છે?' ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="toggle_user">
            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit"><?= (int)$u['active'] === 1 ? 'બંધ કરો' : 'ચાલુ કરો' ?></button>
          </form>
          <details>
            <summary class="btn btn-sm btn-ghost">પાસવર્ડ બદલી આપો</summary>
            <form class="form mt" method="post" action="<?= e(url('staff')) ?>" autocomplete="off">
              <?= csrf_field() ?><input type="hidden" name="action" value="reset_password">
              <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
              <div class="field"><label>નવો પાસવર્ડ</label>
                <input class="input" name="password" type="password" minlength="8" autocomplete="new-password" required></div>
              <div class="field"><label>ફરી લખો</label>
                <input class="input" name="confirm_password" type="password" minlength="8" autocomplete="new-password" required></div>
              <button class="btn btn-sm btn-primary" type="submit">પાસવર્ડ બદલો</button>
            </form>
          </details>
        <?php endif; ?>
        </span>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
    <?php
}

function st_roles_tab(): void
{
    $roles = rows(
        'SELECT r.*,
                (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id AND u.deleted_at IS NULL) AS users_n,
                (SELECT COUNT(*) FROM role_permissions p WHERE p.role_id = r.id) AS perms_n
           FROM roles r ORDER BY r.is_system DESC, r.id'
    );
    $roleId = (int)getp('role');
    $role = $roleId > 0 ? row('SELECT * FROM roles WHERE id = ?', [$roleId]) : null;
    ?>
<div class="grid-2">
  <div class="card">
    <h2>ભૂમિકાઓ</h2>
    <div class="table-wrap"><table>
      <thead><tr><th>નામ</th><th>કોડ</th><th>વપરાશકર્તા</th><th>પરવાનગી</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($roles as $r): ?>
        <tr>
          <td><?= e($r['name_gu']) ?>
            <?php if ((int)$r['is_system'] === 1): ?><span class="badge badge-info">સિસ્ટમ</span><?php endif; ?></td>
          <td><?= e($r['slug']) ?></td>
          <td><?= e(num($r['users_n'])) ?></td>
          <td><?= (string)$r['slug'] === 'partner' ? 'બધી' : e(num($r['perms_n'])) ?></td>
          <td class="right"><span class="flex gap">
            <a class="btn btn-sm btn-ghost" href="<?= e(url('staff', ['tab' => 'roles', 'role' => (int)$r['id']])) ?>">પરવાનગી</a>
            <?php if (can('staff.delete') && (int)$r['is_system'] === 0): ?>
              <form method="post" action="<?= e(url('staff')) ?>" data-confirm="આ ભૂમિકા કાઢવી છે?">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete_role">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="btn btn-sm btn-danger" type="submit">કાઢો</button>
              </form>
            <?php endif; ?>
          </span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>

  <?php if (can('staff.add') || can('staff.edit')): ?>
  <div class="card">
    <h2><?= $role === null ? 'નવી ભૂમિકા' : 'ભૂમિકાનું નામ' ?></h2>
    <form class="form" method="post" action="<?= e(url('staff')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_role">
      <input type="hidden" name="id" value="<?= $role === null ? 0 : (int)$role['id'] ?>">
      <div class="field"><label for="sr-name">ગુજરાતી નામ</label>
        <input class="input" id="sr-name" name="name_gu" type="text" value="<?= e($role['name_gu'] ?? '') ?>" required></div>
      <?php if ($role === null): ?>
      <div class="field"><label for="sr-slug">કોડ (અંગ્રેજીમાં, ખાલી રાખશો તો આપોઆપ બનશે)</label>
        <input class="input" id="sr-slug" name="slug" type="text" placeholder="helper"></div>
      <?php endif; ?>
      <button class="btn btn-primary" type="submit"><?= $role === null ? 'ભૂમિકા બનાવો' : 'નામ સાચવો' ?></button>
      <?php if ($role !== null): ?>
        <a class="btn btn-ghost" href="<?= e(url('staff', ['tab' => 'roles'])) ?>">નવી ભૂમિકા</a>
      <?php endif; ?>
    </form>
  </div>
  <?php endif; ?>
</div>

<?php if ($role !== null):
    $all = all_permissions();
    $isPartner = (string)$role['slug'] === 'partner';
    $held = $isPartner ? $all : array_column(
        rows('SELECT permission FROM role_permissions WHERE role_id = ?', [(int)$role['id']]),
        'permission'
    );
    $groups = [];
    foreach ($all as $perm) {
        $groups[explode('.', $perm, 2)[0]][] = $perm;
    }
    $modules = defined('MODULES') && is_array(MODULES) ? MODULES : [];
?>
<div class="card mt">
  <h2><?= e($role['name_gu']) ?> ની પરવાનગીઓ</h2>
  <?php if ($isPartner): ?>
    <p class="muted">ભાગીદાર પાસે બધી પરવાનગી રહે છે. અહીંથી ઓછી કરી શકાતી નથી, નહીં તો ધંધો પોતાના
       જ હિસાબમાંથી બહાર થઈ જાય.</p>
  <?php endif; ?>
  <form class="form" method="post" action="<?= e(url('staff')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_permissions">
    <input type="hidden" name="role_id" value="<?= (int)$role['id'] ?>">
    <div class="grid-3">
    <?php foreach ($groups as $module => $perms): ?>
      <div class="card">
        <h3><?= e((string)($modules[$module] ?? $module)) ?></h3>
        <?php foreach ($perms as $perm): ?>
          <div class="field">
            <label>
              <input type="checkbox" name="permissions[]" value="<?= e($perm) ?>"
                <?= in_array($perm, $held, true) ? ' checked' : '' ?>
                <?= $isPartner || !can('staff.edit') ? ' disabled' : '' ?>>
              <?= e(st_permission_label($perm)) ?>
            </label>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
    </div>
    <?php if (!$isPartner && can('staff.edit')): ?>
      <button class="btn btn-primary mt" type="submit">પરવાનગીઓ સાચવો</button>
    <?php endif; ?>
  </form>
</div>
<?php endif; ?>
    <?php
}

function st_people_tab(): void
{
    $kinds = st_kinds();
    $people = rows(
        'SELECT pe.*, u.username FROM people pe
           LEFT JOIN users u ON u.id = pe.user_id
          WHERE pe.deleted_at IS NULL ORDER BY pe.active DESC, pe.kind, pe.name'
    );
    $users = rows('SELECT id, name FROM users WHERE deleted_at IS NULL ORDER BY name');
    $editId = (int)getp('edit');
    $editing = $editId > 0
        ? row('SELECT * FROM people WHERE id = ? AND deleted_at IS NULL', [$editId])
        : null;
    ?>
<?php if (can('staff.add') || can('staff.edit')): ?>
<div class="card mb">
  <h2><?= $editing === null ? 'નવું નામ' : 'નામ સુધારો' ?></h2>
  <p class="muted">અહીંનું નામ ઉઘરાણી, ડ્રાઇવર અને ખર્ચ કોણે કર્યો એ બધા ડ્રોપડાઉનમાં તરત દેખાય છે.
     લોગિન વગરના માણસનું નામ પણ અહીં રહી શકે.</p>
  <form class="form" method="post" action="<?= e(url('staff')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_person">
    <input type="hidden" name="id" value="<?= $editing === null ? 0 : (int)$editing['id'] ?>">
    <div class="row">
      <div class="field"><label for="sp-name">નામ</label>
        <input class="input" id="sp-name" name="name" type="text" value="<?= e($editing['name'] ?? '') ?>" required></div>
      <div class="field"><label for="sp-kind">પ્રકાર</label>
        <select id="sp-kind" name="kind" required>
          <?php foreach ($kinds as $k => $label): ?>
            <option value="<?= e($k) ?>"<?= (string)($editing['kind'] ?? 'staff') === $k ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="field"><label for="sp-phone">મોબાઇલ</label>
        <input class="input" id="sp-phone" name="phone" type="tel" value="<?= e($editing['phone'] ?? '') ?>"></div>
      <div class="field"><label for="sp-user">લોગિન સાથે જોડો (હોય તો)</label>
        <select id="sp-user" name="user_id"><option value="">લોગિન વગર</option>
          <?= options($users, 'id', 'name', !empty($editing['user_id']) ? (int)$editing['user_id'] : null) ?></select></div>
      <div class="field"><label for="sp-active">સ્થિતિ</label>
        <select id="sp-active" name="active">
          <option value="1"<?= (int)($editing['active'] ?? 1) === 1 ? ' selected' : '' ?>>ચાલુ</option>
          <option value="0"<?= (int)($editing['active'] ?? 1) === 0 ? ' selected' : '' ?>>બંધ</option>
        </select></div>
    </div>
    <button class="btn btn-primary" type="submit">સાચવો</button>
    <?php if ($editing !== null): ?>
      <a class="btn btn-ghost" href="<?= e(url('staff', ['tab' => 'people'])) ?>">રદ કરો</a>
    <?php endif; ?>
  </form>
</div>
<?php endif; ?>

<?php if ($people === []): ?>
  <div class="empty">હજુ કોઈ નામ નથી.</div>
<?php else: ?>
<div class="table-wrap">
<table>
  <thead><tr><th>નામ</th><th>પ્રકાર</th><th>મોબાઇલ</th><th>લોગિન</th><th>સ્થિતિ</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($people as $p): ?>
    <tr>
      <td><?= e($p['name']) ?></td>
      <td><?= e($kinds[(string)$p['kind']] ?? (string)$p['kind']) ?></td>
      <td><?= e($p['phone'] ?? '-') ?></td>
      <td><?= e($p['username'] ?? '-') ?></td>
      <td><span class="badge <?= (int)$p['active'] === 1 ? 'badge-ok' : 'badge-bad' ?>">
        <?= (int)$p['active'] === 1 ? 'ચાલુ' : 'બંધ' ?></span></td>
      <td class="right"><span class="flex gap">
        <?php if (can('staff.edit')): ?>
          <a class="btn btn-sm btn-ghost"
             href="<?= e(url('staff', ['tab' => 'people', 'edit' => (int)$p['id']])) ?>">સુધારો</a>
          <form method="post" action="<?= e(url('staff')) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="toggle_person">
            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit"><?= (int)$p['active'] === 1 ? 'બંધ કરો' : 'ચાલુ કરો' ?></button>
          </form>
        <?php endif; ?>
        <?php if (can('staff.delete')): ?>
          <form method="post" action="<?= e(url('staff')) ?>"
                data-confirm="આ નામ યાદીમાંથી કાઢવું છે? જૂની એન્ટ્રીમાં નામ રહેશે.">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete_person">
            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
            <button class="btn btn-sm btn-danger" type="submit">કાઢો</button>
          </form>
        <?php endif; ?>
      </span></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
    <?php
}

function st_json_html(?string $json): string
{
    if ($json === null || trim($json) === '') {
        return '<span class="muted">-</span>';
    }
    $decoded = json_decode($json, true);
    $text = $decoded === null
        ? $json
        : (string)json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    return '<pre>' . e($text) . '</pre>';
}

function st_activity_tab(): void
{
    $userId = (int)getp('user_id');
    $module = trim(getp('module'));
    $from = st_valid_date(getp('from')) ? getp('from') : '';
    $to = st_valid_date(getp('to')) ? getp('to') : '';
    $search = trim(getp('q'));

    $where = ['1 = 1'];
    $params = [];
    if ($userId > 0) {
        $where[] = 'a.user_id = ?';
        $params[] = $userId;
    }
    if ($module !== '') {
        $where[] = 'a.module = ?';
        $params[] = $module;
    }
    if ($from !== '') {
        $where[] = 'DATE(a.created_at) >= ?';
        $params[] = $from;
    }
    if ($to !== '') {
        $where[] = 'DATE(a.created_at) <= ?';
        $params[] = $to;
    }
    if ($search !== '') {
        $where[] = '(a.action LIKE ? OR a.ref LIKE ?)';
        array_push($params, '%' . $search . '%', '%' . $search . '%');
    }
    $whereSql = implode(' AND ', $where);
    $total = (int)val("SELECT COUNT(*) FROM activity_log a WHERE $whereSql", $params);
    $pg = paginate($total, 25);
    $log = rows(
        "SELECT a.*, u.name AS user_name FROM activity_log a
           LEFT JOIN users u ON u.id = a.user_id
          WHERE $whereSql ORDER BY a.created_at DESC, a.id DESC
          LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'],
        $params
    );
    $users = rows('SELECT id, name FROM users WHERE deleted_at IS NULL ORDER BY name');
    $modules = array_column(rows('SELECT DISTINCT module FROM activity_log ORDER BY module'), 'module');
    $labels = defined('MODULES') && is_array(MODULES) ? MODULES : [];
    ?>
<form class="filters" method="get" action="index.php">
  <input type="hidden" name="page" value="staff">
  <input type="hidden" name="tab" value="activity">
  <div class="field"><label for="sa-user">કોણે</label>
    <select id="sa-user" name="user_id"><option value="">બધા</option>
      <?= options($users, 'id', 'name', $userId > 0 ? $userId : null) ?></select></div>
  <div class="field"><label for="sa-module">વિભાગ</label>
    <select id="sa-module" name="module"><option value="">બધા</option>
      <?php foreach ($modules as $m): ?>
        <option value="<?= e($m) ?>"<?= $module === (string)$m ? ' selected' : '' ?>>
          <?= e((string)($labels[$m] ?? $m)) ?></option>
      <?php endforeach; ?>
    </select></div>
  <div class="field"><label for="sa-from">તારીખથી</label>
    <input class="input" id="sa-from" name="from" type="date" value="<?= e($from) ?>"></div>
  <div class="field"><label for="sa-to">તારીખ સુધી</label>
    <input class="input" id="sa-to" name="to" type="date" value="<?= e($to) ?>"></div>
  <div class="field"><label for="sa-q">શોધો</label>
    <input class="input" id="sa-q" name="q" type="search" value="<?= e($search) ?>"></div>
  <button class="btn btn-primary" type="submit">જુઓ</button>
  <a class="btn btn-ghost" href="<?= e(url('staff', ['tab' => 'activity'])) ?>">સાફ કરો</a>
</form>

<?php if ($log === []): ?>
  <div class="empty">આ શરતોએ કોઈ એન્ટ્રી નથી.</div>
<?php else: ?>
<div class="table-wrap">
<table>
  <thead><tr><th>ક્યારે</th><th>કોણે</th><th>વિભાગ</th><th>કામ</th><th>સંદર્ભ</th><th>જૂનું અને નવું</th></tr></thead>
  <tbody>
  <?php foreach ($log as $a): ?>
    <tr>
      <td><?= e(in_date(substr((string)$a['created_at'], 0, 10))) ?><br>
        <span class="muted"><?= e(date('h:i A', (int)strtotime((string)$a['created_at']))) ?></span></td>
      <td><?= e($a['user_name'] ?? 'સિસ્ટમ') ?></td>
      <td><?= e((string)($labels[$a['module']] ?? $a['module'])) ?></td>
      <td><?= e($a['action']) ?></td>
      <td><?= e($a['ref'] ?? '-') ?></td>
      <td>
        <?php if (empty($a['old_json']) && empty($a['new_json'])): ?>
          <span class="muted">-</span>
        <?php else: ?>
        <details>
          <summary class="btn btn-sm btn-ghost">જુઓ</summary>
          <p><strong>જૂનું</strong></p><?= st_json_html($a['old_json'] ?? null) ?>
          <p><strong>નવું</strong></p><?= st_json_html($a['new_json'] ?? null) ?>
        </details>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= pager_html($pg, 'staff', array_filter([
    'tab' => 'activity',
    'user_id' => $userId > 0 ? $userId : '',
    'module' => $module, 'from' => $from, 'to' => $to, 'q' => $search,
], static fn ($v) => $v !== '' && $v !== null)) ?>
<?php endif; ?>
    <?php
}
