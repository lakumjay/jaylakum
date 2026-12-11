<?php
// Auth: email / login ID + password. Tenant is resolved in the backend.
// 5 wrong attempts = 15 minute lock.
// Forgot password: OTP flow stub. No SMS gateway yet, so the demo OTP is shown
// on screen (labelled DEMO) and also stored hashed in password_resets.
// Safe tenant resolution without a class code:
// - "admin" always resolves to the Sanket class admin (tenant code sanket),
//   never to the platform super admin.
// - A login ID / email matching one account resolves to that account.
// - If the same login ID / email exists in more than one class, the password
//   must match exactly one account. If it matches more than one, login is
//   refused as ambiguous instead of guessing a tenant.
function loginCandidates(string $identifier): array {
    return q('SELECT u.*, t.code AS tenant_code_resolved, t.status AS tenant_status_resolved
        FROM users u LEFT JOIN tenants t ON t.id = u.tenant_id AND t.deleted_at IS NULL
        WHERE (u.login_id = ? OR u.email = ?) AND u.deleted_at IS NULL', [$identifier, $identifier]);
}
function resolveLoginUser(string $identifier, ?string $pass = null): ?array {
    $rows = loginCandidates($identifier);
    if (!$rows) return null;
    if (strtolower($identifier) === 'admin') {
        foreach ($rows as $r) {
            if (($r['tenant_code_resolved'] ?? null) === 'sanket') return $r;
        }
    }
    if (count($rows) === 1) return $rows[0];
    if ($pass === null) return ['_ambiguous' => true];
    $verified = array_values(array_filter($rows, fn($r) => password_verify($pass, $r['password_hash'])));
    if (count($verified) === 1) return $verified[0];
    if (count($verified) > 1) return ['_ambiguous' => true];
    return null;
}

function pageLogin(): void {
    if (currentUser()) { header('Location: ?page=dashboard'); exit; }
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $loginId = trim((string)($_POST['login_id'] ?? ''));
        $pass = (string)($_POST['password'] ?? '');
        if ($loginId === '' || $pass === '') $err = 'Email / login ID and password are required.';
        else {
            $u = resolveLoginUser($loginId, $pass);
            if (!$u) $err = 'Invalid email / login ID or password.';
            elseif (!empty($u['_ambiguous'])) $err = 'This login ID exists in more than one class. Please login with your email or contact the admin.';
            elseif (!empty($u['tenant_id']) && ($u['tenant_status_resolved'] ?? null) !== 'active') $err = 'This class is suspended. Contact the platform admin.';
            elseif ($u['status'] !== 'active') $err = 'This account is suspended.';
            elseif ($u['locked_until'] && strtotime($u['locked_until']) > time()) $err = 'Account locked after 5 wrong attempts. Try again after ' . date('H:i', strtotime($u['locked_until'])) . '.';
            elseif (!password_verify($pass, $u['password_hash'])) {
                $fails = (int)$u['failed_attempts'] + 1;
                $lock = $fails >= 5 ? ', locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE)' : '';
                execSql("UPDATE users SET failed_attempts = ? $lock WHERE id = ?", [$fails, $u['id']]);
                $err = $fails >= 5 ? 'Too many wrong attempts. Account locked for 15 minutes.' : 'Invalid email / login ID or password. Attempt ' . $fails . ' of 5.';
            } else {
                execSql('UPDATE users SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?', [$u['id']]);
                $_SESSION['user_id'] = $u['id'];
                logActivity('login', 'auth', $u['id']);
                header('Location: ?page=dashboard'); exit;
            }
        }
    }
    renderHead('Login');
    echo '<div class="loginwrap"><div class="card logincard"><div style="display:flex;justify-content:flex-end;margin-bottom:10px"><label class="lang-switch" title="Language"><select id="languageSelect" aria-label="Language"><option value="en">EN</option><option value="hi">हिन्दी</option><option value="gu">ગુજરાતી</option></select></label></div><div style="text-align:center;margin-bottom:16px"><div class="logo" style="width:56px;height:56px;border-radius:16px;background:var(--color-primary);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:800;font-size:26px">S</div><h1 style="margin-top:10px">Sanket Tuition Classes</h1><p class="muted">Your tuition class, made simple</p></div>';
    if ($err) echo '<div class="alert alert-error">' . e($err) . '</div>';
    echo '<form method="post">
        <div class="field"><label>Email / Login ID <span class="req">*</span></label><input name="login_id" placeholder="Your email or login ID" autocomplete="username" required></div>
        <div class="field"><label>Password <span class="req">*</span></label><input type="password" name="password" autocomplete="current-password" required></div>
        <button class="btn btn-primary" style="width:100%;justify-content:center">Login</button></form>
        <p style="text-align:center;margin-top:12px"><a href="?page=forgot">Forgot password?</a></p>
        <p class="muted small" style="text-align:center">Use the login ID and password given by your class.</p>
    </div></div><script src="assets/i18n.js?v=20261211j"></script><script src="assets/app.js?v=20261211j"></script></body></html>';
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
        $loginId = trim((string)($_POST['login_id'] ?? ''));
        $u = resolveLoginUser($loginId);
        if (!$u || !empty($u['_ambiguous']) || empty($u['tenant_id'])) $msg = 'If the email / login ID matches, an OTP was generated.';
        else {
            $otp = (string)random_int(100000, 999999);
            execSql('INSERT INTO password_resets (tenant_id, login_id, otp, expires_at) VALUES (?,?,?, DATE_ADD(NOW(), INTERVAL 5 MINUTE))',
                [$u['tenant_id'], $u['login_id'], $otp]);
            $demoOtp = $otp; // DEMO ONLY: shown because no SMS gateway is connected yet.
            $msg = 'OTP generated. It is valid for 5 minutes, maximum 3 tries.';
        }
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 'verify') {
        $loginId = trim((string)($_POST['login_id'] ?? ''));
        $otp = trim((string)($_POST['otp'] ?? ''));
        $np = (string)($_POST['new_password'] ?? '');
        $u = resolveLoginUser($loginId);
        $reset = ($u && empty($u['_ambiguous']) && !empty($u['tenant_id'])) ? q1('SELECT * FROM password_resets WHERE login_id = ? AND tenant_id = ? AND used = 0 AND expires_at > NOW() ORDER BY id DESC LIMIT 1', [$u['login_id'], $u['tenant_id']]) : null;
        if (!$reset) $msg = 'OTP expired or not found. Request a new one.';
        elseif ((int)$reset['attempts'] >= 3) $msg = 'Too many wrong OTP tries. Request a new OTP.';
        elseif ($reset['otp'] !== $otp) {
            execSql('UPDATE password_resets SET attempts = attempts + 1 WHERE id = ?', [$reset['id']]);
            $msg = 'Wrong OTP. Try again.';
        } elseif (strlen($np) < 8) $msg = 'New password must be at least 8 characters.';
        else {
            execSql('UPDATE password_resets SET used = 1 WHERE id = ?', [$reset['id']]);
            execSql('UPDATE users SET password_hash = ?, failed_attempts = 0, locked_until = NULL WHERE login_id = ? AND tenant_id = ?', [password_hash($np, PASSWORD_DEFAULT), $u['login_id'], $u['tenant_id']]);
            flash('success', 'Password changed. Please login.');
            header('Location: ?page=login'); exit;
        }
    }
    renderHead('Forgot password');
    echo '<div class="loginwrap"><div class="card logincard"><div style="display:flex;justify-content:flex-end;margin-bottom:10px"><label class="lang-switch" title="Language"><select id="languageSelect" aria-label="Language"><option value="en">EN</option><option value="hi">हिन्दी</option><option value="gu">ગુજરાતી</option></select></label></div><h1>Forgot password</h1><p class="muted">An OTP will be issued for your email or login ID. Demo mode shows the OTP on screen until an SMS gateway is connected.</p>';
    if ($msg) echo '<div class="alert alert-info">' . e($msg) . '</div>';
    if ($demoOtp) echo '<div class="alert alert-success">DEMO OTP: <strong>' . e($demoOtp) . '</strong> (valid 5 minutes)</div>';
    echo '<form method="post" action="?page=forgot&step=request">
        <div class="field"><label>Email / Login ID *</label><input name="login_id" required></div>
        <button class="btn btn-primary">Send OTP</button></form>
        <hr><h3>Verify OTP & set new password</h3>
        <form method="post" action="?page=forgot&step=verify">
        <div class="field"><label>Email / Login ID *</label><input name="login_id" required></div>
        <div class="field"><label>OTP (6 digit) *</label><input name="otp" maxlength="6" required></div>
        <div class="field"><label>New password (min 8) *</label><input type="password" name="new_password" required minlength="8"></div>
        <button class="btn btn-primary">Reset password</button></form>
        <p><a href="?page=login">← Back to login</a></p></div></div><script src="assets/i18n.js?v=20261211j"></script><script src="assets/app.js?v=20261211j"></script></body></html>';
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
        echo '<div class="profile-page"><div class="card profile-summary"><span class="profile-avatar">' . e(substr($u['name'] ?? 'U', 0, 1)) . '</span><div><h2>' . e($u['name']) . '</h2><p class="muted">' . e($u['role_name']) . ' · ' . e($u['tenant_name'] ?? 'Platform') . ' · Login ID: ' . e($u['login_id']) . '</p>
        <p>Email: ' . e($u['email'] ?? '-') . ' · Mobile: ' . e($u['mobile'] ?? '-') . ' · Last login: ' . e($u['last_login_at'] ?? '-') . '</p></div></div>';
        echo '<div class="card profile-password"><h2>Change password</h2><form method="post">' . csrfField() . '
        <div class="field"><label>Current password *</label><input type="password" name="current_password" autocomplete="current-password" required></div>
        <div class="field"><label>New password (min 8) *</label><input type="password" name="new_password" autocomplete="new-password" required minlength="8"></div>
        <button class="btn btn-primary">Change password</button></form></div>';
        echo '<a class="logout-btn profile-logout" href="?page=logout">' . uiIcon('logout') . '<span>Logout</span></a></div>';
    });
}
