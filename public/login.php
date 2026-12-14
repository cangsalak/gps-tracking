<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/init.php';

use App\Core\Session;

// If already logged in, redirect based on role
$user = Session::get('user');
if ($user) {
    $role = strtoupper((string)($user['role_name'] ?? ''));
    if ($role === 'TRAINEE' || $role === 'PERSONNEL') {
        header('Location: tracker.php');
    } else {
        header('Location: dashboard.php');
    }
    exit;
}

$csrfToken = Session::getCsrfToken();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="#f8f9fa">
    <title>เข้าสู่ระบบ - Personnel Live GPS Tracking System</title>
    <link rel="stylesheet" href="assets/vendor/sb-admin/styles.css">
    <link rel="stylesheet" href="assets/vendor/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/gps-sb-admin.css?v=<?= time() ?>">
</head>
<body class="login-page">
    <div class="login-card shadow-lg" id="loginCard">
        <div class="login-logo">
            <div class="login-radar-badge d-inline-flex align-items-center justify-content-center rounded-circle bg-primary bg-opacity-10 border border-primary border-opacity-25 text-info mb-3" style="width: 64px; height: 64px;">
                <i class="bi bi-radar fs-2"></i>
            </div>
            <h4 class="fw-bold text-white mb-1">ระบบติดตามกำลังพล</h4>
            <p class="text-muted small mb-0">Personnel Live GPS Tracking System</p>
        </div>

        <div id="alertBox" class="alert d-none py-2 small" role="alert"></div>

        <form id="loginForm">
            <input type="hidden" name="csrf_token" id="csrfToken" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

            <div class="mb-3">
                <label class="form-label small text-muted" for="username">ชื่อผู้ใช้งาน (Username / รหัสประจำตัว)</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-person"></i></span>
                    <input type="text" id="username" class="form-control" placeholder="ระบุชื่อผู้ใช้" required autocomplete="username" autofocus>
                </div>
            </div>

            <div class="mb-2">
                <label class="form-label small text-muted" for="password">รหัสผ่าน (Password)</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                    <input type="password" id="password" class="form-control" placeholder="ระบุรหัสผ่าน" required autocomplete="current-password">
                    <button class="btn btn-outline-secondary" type="button" id="toggleLoginPwd" title="แสดง/ซ่อนรหัสผ่าน" tabindex="-1">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
                <div id="capsLockHint" class="form-text text-warning small d-none">
                    <i class="bi bi-exclamation-triangle me-1"></i>Caps Lock เปิดอยู่
                </div>
            </div>

            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="rememberUsername">
                <label class="form-check-label small text-muted" for="rememberUsername">จดจำชื่อผู้ใช้งานไว้ในเครื่องนี้</label>
            </div>

            <button type="submit" id="submitBtn" class="btn btn-primary w-100 py-2 fw-semibold">
                <i class="bi bi-box-arrow-in-right me-1"></i>เข้าสู่ระบบ
            </button>
        </form>

        <div class="mt-3 text-center">
            <a href="register.php" class="btn btn-outline-info btn-sm w-100">
                <i class="bi bi-person-plus me-1"></i>สมัครสมาชิกเข้ารับการฝึก (กรอกรหัสลับ)
            </a>
        </div>

        <div class="mt-3 text-center text-muted" style="font-size: 0.75rem;">
            <i class="bi bi-shield-lock me-1"></i>เชื่อมต่อแบบปลอดภัยผ่าน HTTPS • มาตรฐาน PDPA
        </div>
    </div>

    <script src="assets/vendor/bootstrap.bundle.min.js"></script>
    <script>
        const form = document.getElementById('loginForm');
        const loginCard = document.getElementById('loginCard');
        const alertBox = document.getElementById('alertBox');
        const submitBtn = document.getElementById('submitBtn');
        const usernameInput = document.getElementById('username');
        const passwordInput = document.getElementById('password');
        const rememberChk = document.getElementById('rememberUsername');
        const capsHint = document.getElementById('capsLockHint');

        // Restore remembered username & show logout notice if redirected from logout
        try {
            const savedUser = localStorage.getItem('gps_saved_username');
            if (savedUser) {
                usernameInput.value = savedUser;
                rememberChk.checked = true;
                passwordInput.focus();
            }
        } catch (_e) {}

        if (new URLSearchParams(window.location.search).get('logged_out') === '1') {
            alertBox.className = 'alert alert-info py-2 small';
            alertBox.innerHTML = '<i class="bi bi-check-circle me-1"></i>ออกจากระบบเรียบร้อยแล้ว';
        }

        document.getElementById('toggleLoginPwd')?.addEventListener('click', () => {
            const isPwd = passwordInput.type === 'password';
            passwordInput.type = isPwd ? 'text' : 'password';
            document.getElementById('toggleLoginPwd').innerHTML = isPwd ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
        });

        passwordInput.addEventListener('keyup', (e) => {
            if (typeof e.getModifierState === 'function') {
                capsHint?.classList.toggle('d-none', !e.getModifierState('CapsLock'));
            }
        });

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            alertBox.className = 'alert d-none py-2 small';
            loginCard?.classList.remove('auth-shake');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>กำลังตรวจสอบ...';

            const uname = usernameInput.value.trim();
            try {
                if (rememberChk.checked && uname) localStorage.setItem('gps_saved_username', uname);
                else localStorage.removeItem('gps_saved_username');
            } catch (_e) {}

            const payload = {
                username: uname,
                password: passwordInput.value,
                csrf_token: document.getElementById('csrfToken').value
            };

            try {
                const res = await fetch('api/auth/login.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();

                if (!res.ok) {
                    throw new Error(data.message || 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง');
                }

                alertBox.className = 'alert alert-success py-2 small';
                alertBox.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i>เข้าสู่ระบบสำเร็จ กำลังพาไปยังหน้าหลัก...';
                submitBtn.innerHTML = '<i class="bi bi-check-lg me-1"></i>สำเร็จ!';

                setTimeout(() => {
                    const role = (data.data?.user?.role_name || '').toUpperCase();
                    if (role === 'TRAINEE' || role === 'PERSONNEL') {
                        window.location.href = 'tracker.php';
                    } else {
                        window.location.href = 'dashboard.php';
                    }
                }, 450);
            } catch (err) {
                alertBox.className = 'alert alert-danger py-2 small';
                alertBox.innerHTML = `<i class="bi bi-exclamation-circle me-1"></i>${err.message}`;
                void loginCard?.offsetWidth;
                loginCard?.classList.add('auth-shake');
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="bi bi-box-arrow-in-right me-1"></i>เข้าสู่ระบบ';
            }
        });
    </script>
</body>
</html>
