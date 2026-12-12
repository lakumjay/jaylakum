<?php
declare(strict_types=1);

/**
 * Login and profile pages.
 *
 * Login renders a complete standalone HTML document (index.php must not
 * wrap the login slug in the app layout). Profile is a normal page that
 * runs inside the layout.
 */

function au_h(string $s): string
{
    return e($s);
}

/**
 * Standalone login page: username + password, password_verify, active
 * check, lockout after 5 failures for 15 minutes, session regeneration,
 * last_login_at and an audit entry on success.
 */
function page_login(): void
{
    if (current_user() !== null) {
        redirect('dashboard');
    }

    $error = '';
    $username = '';

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        $username = trim(post('username'));
        $password = (string)($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = 'વપરાશકર્તા નામ અને પાસવર્ડ બંને લખો.';
        } else {
            $user = row(
                'SELECT * FROM users WHERE username = ? AND deleted_at IS NULL LIMIT 1',
                [$username]
            );

            if ($user === null) {
                // Verify against a dummy hash so an unknown username takes
                // about the same time as a wrong password.
                password_verify($password, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
                $error = 'વપરાશકર્તા નામ અથવા પાસવર્ડ ખોટો છે.';
            } elseif ((int)$user['active'] !== 1) {
                $error = 'આ ખાતું બંધ કરવામાં આવ્યું છે. ભાગીદારનો સંપર્ક કરો.';
            } elseif (!empty($user['locked_until']) && strtotime((string)$user['locked_until']) > time()) {
                $error = 'ઘણા ખોટા પ્રયત્નોને કારણે ખાતું થોડો સમય બંધ છે. '
                    . date('h:i A', (int)strtotime((string)$user['locked_until']))
                    . ' પછી ફરી પ્રયત્ન કરો.';
            } elseif (!password_verify($password, (string)$user['password_hash'])) {
                $attempts = (int)$user['failed_attempts'] + 1;
                if ($attempts >= 5) {
                    update_row('users', (int)$user['id'], [
                        'failed_attempts' => $attempts,
                        'locked_until' => date('Y-m-d H:i:s', time() + 15 * 60),
                    ]);
                    $error = 'પાંચ ખોટા પ્રયત્નો થયા છે. ખાતું 15 મિનિટ માટે બંધ કર્યું છે.';
                } else {
                    update_row('users', (int)$user['id'], [
                        'failed_attempts' => $attempts,
                        'locked_until' => null,
                    ]);
                    $error = 'વપરાશકર્તા નામ અથવા પાસવર્ડ ખોટો છે.';
                }
            } else {
                // Success: clear the failure counters, stamp the login,
                // regenerate the session id, then store the identity.
                update_row('users', (int)$user['id'], [
                    'failed_attempts' => 0,
                    'locked_until' => null,
                    'last_login_at' => date('Y-m-d H:i:s'),
                ]);
                login_user((int)$user['id']);
                audit('auth', 'login', 'user:' . (int)$user['id'], null, [
                    'username' => (string)$user['username'],
                ]);
                redirect('dashboard');
            }
        }
    }

    $business = setting('business_name', '');
    $logo = setting('logo_path', '');
    ?>
<!DOCTYPE html>
<html lang="gu">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= au_h($business !== '' ? $business : 'પાણીનો ધંધો') ?> - લોગિન</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Gujarati:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
<style>
/* Standalone page, so the centring cannot depend on the app layout. */
.login-body { margin: 0; min-height: 100vh; display: grid; place-items: center;
  padding: 16px; box-sizing: border-box;
  font-family: "Noto Sans Gujarati", system-ui, sans-serif; background: #eef3fb; }
html[data-theme="dark"] .login-body { background: #0b1526; }
.login-wrap { width: 100%; max-width: 400px; }
.login-card { padding: 28px; }
.login-card h1 { margin: 0 0 4px; }
.login-logo img { max-height: 72px; max-width: 100%; }
.login-card .btn-primary { width: 100%; }
</style>
</head>
<body class="login-body">
<main class="login-wrap">
  <div class="card login-card">
    <?php if ($logo !== ''): ?>
      <p class="login-logo"><img src="<?= au_h($logo) ?>" alt="<?= au_h($business) ?>"></p>
    <?php endif; ?>
    <h1><?= au_h($business !== '' ? $business : 'પાણીનો ધંધો') ?></h1>
    <p class="muted">પાણી જાર અને ફિલ્ટર પાણી વ્યવસ્થાપન</p>
    <?php if ($error !== ''): ?>
      <div class="toast toast-error" role="alert"><?= au_h($error) ?></div>
    <?php endif; ?>
    <form class="form" method="post" action="<?= au_h(url('login')) ?>" autocomplete="on">
      <?= csrf_field() ?>
      <div class="field">
        <label for="login-username">વપરાશકર્તા નામ</label>
        <input class="input" id="login-username" name="username" type="text"
               value="<?= au_h($username) ?>" autocomplete="username" required autofocus>
      </div>
      <div class="field">
        <label for="login-password">પાસવર્ડ</label>
        <input class="input" id="login-password" name="password" type="password"
               autocomplete="current-password" required>
      </div>
      <button class="btn btn-primary" type="submit">લોગિન કરો</button>
    </form>
  </div>
</main>
<script>
(function () {
  try {
    var t = localStorage.getItem('water-theme') || '';
    if (t === 'dark' || t === '1') { document.documentElement.dataset.theme = 'dark'; }
  } catch (e) {}
})();
</script>
</body>
</html>
    <?php
}

/**
 * Own profile: change name and phone, change password (the current
 * password is required for a password change).
 */
function page_profile(): void
{
    $me = current_user();
    if ($me === null) {
        redirect('login');
    }
    $myId = (int)$me['id'];

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        $action = post('action');
        $user = row('SELECT * FROM users WHERE id = ? AND deleted_at IS NULL', [$myId]);
        if ($user === null) {
            flash('તમારું ખાતું મળ્યું નથી.', 'error');
            redirect('dashboard');
        }

        if ($action === 'update_profile') {
            $name = trim(post('name'));
            $phone = trim(post('phone'));
            if ($name === '') {
                flash('નામ લખવું જરૂરી છે.', 'error');
                redirect('profile');
            }
            if ($phone !== '' && !preg_match('/^[0-9+\-\s]{8,15}$/', $phone)) {
                flash('મોબાઇલ નંબર સાચો લખો.', 'error');
                redirect('profile');
            }
            $old = ['name' => (string)$user['name'], 'phone' => (string)($user['phone'] ?? '')];
            update_row('users', $myId, [
                'name' => $name,
                'phone' => $phone !== '' ? $phone : null,
                'updated_by' => $myId,
            ]);
            // Keep the linked people row (collector/driver dropdowns) in step.
            q('UPDATE people SET name = ?, phone = ? WHERE user_id = ? AND deleted_at IS NULL',
                [$name, $phone !== '' ? $phone : null, $myId]);
            audit('profile', 'update', 'user:' . $myId, $old, ['name' => $name, 'phone' => $phone]);
            flash('માહિતી સાચવી દીધી.');
            redirect('profile');
        }

        if ($action === 'change_password') {
            $current = (string)($_POST['current_password'] ?? '');
            $new = (string)($_POST['new_password'] ?? '');
            $confirm = (string)($_POST['confirm_password'] ?? '');
            if (!password_verify($current, (string)$user['password_hash'])) {
                flash('હાલનો પાસવર્ડ ખોટો છે.', 'error');
                redirect('profile');
            }
            if (strlen($new) < 8) {
                flash('નવો પાસવર્ડ ઓછામાં ઓછા 8 અક્ષરનો રાખો.', 'error');
                redirect('profile');
            }
            if ($new !== $confirm) {
                flash('નવો પાસવર્ડ અને ફરી લખેલો પાસવર્ડ સરખા નથી.', 'error');
                redirect('profile');
            }
            if (password_verify($new, (string)$user['password_hash'])) {
                flash('નવો પાસવર્ડ જૂના પાસવર્ડથી જુદો રાખો.', 'error');
                redirect('profile');
            }
            update_row('users', $myId, [
                'password_hash' => password_hash($new, PASSWORD_DEFAULT),
                'failed_attempts' => 0,
                'locked_until' => null,
                'updated_by' => $myId,
            ]);
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            audit('profile', 'password_change', 'user:' . $myId);
            flash('પાસવર્ડ બદલાઈ ગયો.');
            redirect('profile');
        }

        flash('અજાણી ક્રિયા.', 'error');
        redirect('profile');
    }

    $user = row(
        'SELECT u.*, r.name_gu AS role_name FROM users u
           JOIN roles r ON r.id = u.role_id
          WHERE u.id = ? AND u.deleted_at IS NULL',
        [$myId]
    );
    if ($user === null) {
        echo '<div class="empty">તમારું ખાતું મળ્યું નથી.</div>';
        return;
    }
    ?>
<div class="page-head">
  <h1>મારી માહિતી</h1>
  <span class="badge badge-info"><?= e($user['role_name']) ?></span>
</div>

<div class="grid-2">
  <div class="card">
    <h2>નામ અને મોબાઇલ</h2>
    <p class="muted">
      વપરાશકર્તા નામ: <strong><?= e($user['username']) ?></strong><br>
      છેલ્લું લોગિન: <?= e(!empty($user['last_login_at'])
          ? in_date(substr((string)$user['last_login_at'], 0, 10)) . ' ' . date('h:i A', (int)strtotime((string)$user['last_login_at']))
          : '-') ?>
    </p>
    <form class="form" method="post" action="<?= e(url('profile')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_profile">
      <div class="field">
        <label for="pf-name">નામ</label>
        <input class="input" id="pf-name" name="name" type="text" value="<?= e($user['name']) ?>" required>
      </div>
      <div class="field">
        <label for="pf-phone">મોબાઇલ નંબર</label>
        <input class="input" id="pf-phone" name="phone" type="tel" value="<?= e($user['phone'] ?? '') ?>">
      </div>
      <button class="btn btn-primary" type="submit">સાચવો</button>
    </form>
  </div>

  <div class="card">
    <h2>પાસવર્ડ બદલો</h2>
    <form class="form" method="post" action="<?= e(url('profile')) ?>" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="change_password">
      <div class="field">
        <label for="pf-current">હાલનો પાસવર્ડ</label>
        <input class="input" id="pf-current" name="current_password" type="password"
               autocomplete="current-password" required>
      </div>
      <div class="field">
        <label for="pf-new">નવો પાસવર્ડ (ઓછામાં ઓછા 8 અક્ષર)</label>
        <input class="input" id="pf-new" name="new_password" type="password"
               autocomplete="new-password" minlength="8" required>
      </div>
      <div class="field">
        <label for="pf-confirm">નવો પાસવર્ડ ફરી લખો</label>
        <input class="input" id="pf-confirm" name="confirm_password" type="password"
               autocomplete="new-password" minlength="8" required>
      </div>
      <button class="btn btn-primary" type="submit">પાસવર્ડ બદલો</button>
    </form>
  </div>
</div>
    <?php
}
