<?php
// Auth: class code + login ID + password. 5 wrong attempts = 15 minute lock.
// Forgot password: OTP flow stub. No SMS gateway yet, so the demo OTP is shown
// on screen (labelled DEMO) and also stored hashed in password_resets.
function pageLogin(): void {
    if (currentUser()) { header('Location: ?page=dashboard'); exit; }
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $code = trim((string)($_POST['class_code'] ?? ''));
        $loginId = trim((string)($_POST['login_id'] ?? ''));
        $pass = (string)($_POST['password'] ?? '');
        if ($code === '' || $loginId === '' || $pass === '') $err = 'Class code, login ID and password are all required.';
        else {
            $tenant = null;
            if (strtolower($code) === 'platform') {
                $tenant = ['id' => null];
            } else {
                $tenant = q1('SELECT * FROM tenants WHERE code = ? AND deleted_at IS NULL', [$code]);
            }
            if (!$tenant) $err = 'Class code not found or class is not active.';
            elseif ($tenant['id'] && $tenant['status'] !== 'active') $err = 'This class is suspended. Contact the platform admin.';
            else {
                $u = q1('SELECT * FROM users WHERE login_id = ? AND tenant_id ' . ($tenant['id'] ? '= ?' : 'IS NULL') . ' AND deleted_at IS NULL',
                    $tenant['id'] ? [$loginId, $tenant['id']] : [$loginId]);
                if (!$u) $err = 'Invalid login ID or password.';
                elseif ($u['status'] !== 'active') $err = 'This account is suspended.';
                elseif ($u['locked_until'] && strtotime($u['locked_until']) > time()) $err = 'Account locked after 5 wrong attempts. Try again after ' . date('H:i', strtotime($u['locked_until'])) . '.';
                elseif (!password_verify($pass, $u['password_hash'])) {
                    $fails = (int)$u['failed_attempts'] + 1;
                    $lock = $fails >= 5 ? ', locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE)' : '';
                    execSql("UPDATE users SET failed_attempts = ? $lock WHERE id = ?", [$fails, $u['id']]);
                    $err = $fails >= 5 ? 'Too many wrong attempts. Account locked for 15 minutes.' : 'Invalid login ID or password. Attempt ' . $fails . ' of 5.';
                } else {
                    execSql('UPDATE users SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?', [$u['id']]);
                    $_SESSION['user_id'] = $u['id'];
                    logActivity('login', 'auth', $u['id']);
                    header('Location: ?page=dashboard'); exit;
                }
            }
        }
    }
    renderHead('Login');
    echo '<div class="loginwrap"><div class="card logincard"><div style="text-align:center;margin-bottom:16px"><div class="logo" style="width:56px;height:56px;border-radius:16px;background:var(--color-primary);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:800;font-size:26px">S</div><h1 style="margin-top:10px">Sanket Tuition Classes</h1><p class="muted">Multi-tenant tuition management</p></div>';
    if ($err) echo '<div class="alert alert-error">' . e($err) . '</div>';
    echo '<form method="post">
        <div class="field"><label>Class code <span class="req">*</span></label><input name="class_code" placeholder="e.g. sanket (super admin: platform)" required></div>
        <div class="field"><label>Login ID <span class="req">*</span></label><input name="login_id" placeholder="Your login ID" required></div>
        <div class="field"><label>Password <span class="req">*</span></label><input type="password" name="password" required minlength="8"></div>
        <button class="btn btn-primary" style="width:100%;justify-content:center">Login</button></form>
        <p style="text-align:center;margin-top:12px"><a href="?page=forgot">Forgot password?</a></p>
        <p class="muted small" style="text-align:center">Demo logins are listed in README.md after install.</p>
    </div></div></body></html>';
}

// Logout: destroy the session and go back to login.
function pageLogout(): void {
    session_destroy();
    header('Location: ?page=login'); exit;
}

function pageForgot(): void {
    $step = $_GET['step'] ?? 'request';
    $msg = ''; $demoOtp = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 'request') {
        $code = trim((string)($_POST['class_code'] ?? ''));
        $loginId = trim((string)($_POST['login_id'] ?? ''));
        $tenant = q1('SELECT * FROM tenants WHERE code = ? AND deleted_at IS NULL', [$code]);
        $u = $tenant ? q1('SELECT * FROM users WHERE login_id = ? AND tenant_id = ? AND deleted_at IS NULL', [$loginId, $tenant['id']]) : null;
        if (!$u) $msg = 'If the class code and login ID match, an OTP was generated.';
        else {
            $otp = (string)random_int(100000, 999999);
            execSql('INSERT INTO password_resets (tenant_id, login_id, otp, expires_at) VALUES (?,?,?, DATE_ADD(NOW(), INTERVAL 5 MINUTE))',
                [$tenant['id'], $loginId, $otp]);
            $demoOtp = $otp; // DEMO ONLY: shown because no SMS gateway is connected yet.
            $msg = 'OTP generated. It is valid for 5 minutes, maximum 3 tries.';
        }
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 'verify') {
        $code = trim((string)($_POST['class_code'] ?? ''));
        $loginId = trim((string)($_POST['login_id'] ?? ''));
        $otp = trim((string)($_POST['otp'] ?? ''));
        $np = (string)($_POST['new_password'] ?? '');
        $tenant = q1('SELECT * FROM tenants WHERE code = ? AND deleted_at IS NULL', [$code]);
        $reset = $tenant ? q1('SELECT * FROM password_resets WHERE login_id = ? AND tenant_id = ? AND used = 0 AND expires_at > NOW() ORDER BY id DESC LIMIT 1', [$loginId, $tenant['id']]) : null;
        if (!$reset) $msg = 'OTP expired or not found. Request a new one.';
        elseif ((int)$reset['attempts'] >= 3) $msg = 'Too many wrong OTP tries. Request a new OTP.';
        elseif ($reset['otp'] !== $otp) {
            execSql('UPDATE password_resets SET attempts = attempts + 1 WHERE id = ?', [$reset['id']]);
            $msg = 'Wrong OTP. Try again.';
        } elseif (strlen($np) < 8) $msg = 'New password must be at least 8 characters.';
        else {
            execSql('UPDATE password_resets SET used = 1 WHERE id = ?', [$reset['id']]);
            execSql('UPDATE users SET password_hash = ?, failed_attempts = 0, locked_until = NULL WHERE login_id = ? AND tenant_id = ?', [password_hash($np, PASSWORD_DEFAULT), $loginId, $tenant['id']]);
            flash('success', 'Password changed. Please login.');
            header('Location: ?page=login'); exit;
        }
    }
    renderHead('Forgot password');
    echo '<div class="loginwrap"><div class="card logincard"><h1>Forgot password</h1><p class="muted">Class code + login ID se OTP milega. (Demo: OTP screen par dikhay che, SMS gateway haju jodvano baki che.)</p>';
    if ($msg) echo '<div class="alert alert-info">' . e($msg) . '</div>';
    if ($demoOtp) echo '<div class="alert alert-success">DEMO OTP: <strong>' . e($demoOtp) . '</strong> (valid 5 minutes)</div>';
    echo '<form method="post" action="?page=forgot&step=request">
        <div class="field"><label>Class code *</label><input name="class_code" required></div>
        <div class="field"><label>Login ID *</label><input name="login_id" required></div>
        <button class="btn btn-primary">Send OTP</button></form>
        <hr><h3>Verify OTP & set new password</h3>
        <form method="post" action="?page=forgot&step=verify">
        <div class="field"><label>Class code *</label><input name="class_code" required></div>
        <div class="field"><label>Login ID *</label><input name="login_id" required></div>
        <div class="field"><label>OTP (6 digit) *</label><input name="otp" maxlength="6" required></div>
        <div class="field"><label>New password (min 8) *</label><input type="password" name="new_password" required minlength="8"></div>
        <button class="btn btn-primary">Reset password</button></form>
        <p><a href="?page=login">← Back to login</a></p></div></div></body></html>';
}

function pageProfile(): void {
    $u = currentUser();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        $cur = (string)($_POST['current_password'] ?? '');
        $np = (string)($_POST['new_password'] ?? '');
        if (!password_verify($cur, $u['password_hash'])) flash('error', 'Current password is wrong.');
        elseif (strlen($np) < 8) flash('error', 'New password must be at least 8 characters.');
        else {
            execSql('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($np, PASSWORD_DEFAULT), $u['id']]);
            flash('success', 'Password changed.');
        }
        header('Location: ?page=profile'); exit;
    }
    renderLayout('My Profile', 'profile', function () use ($u) {
        echo '<div class="card"><h2>' . e($u['name']) . '</h2><p class="muted">' . e($u['role_name']) . ' · ' . e($u['tenant_name'] ?? 'Platform') . ' · Login ID: ' . e($u['login_id']) . '</p>
        <p>Email: ' . e($u['email'] ?? '-') . ' · Mobile: ' . e($u['mobile'] ?? '-') . ' · Last login: ' . e($u['last_login_at'] ?? '-') . '</p></div>';
        echo '<div class="card" style="margin-top:16px"><h2>Change password</h2><form method="post">' . csrfField() . '
        <div class="field"><label>Current password *</label><input type="password" name="current_password" required></div>
        <div class="field"><label>New password (min 8) *</label><input type="password" name="new_password" required minlength="8"></div>
        <button class="btn btn-primary">Change password</button></form></div>';
    });
}
