<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/init.php';

use App\Core\Session;
use App\Services\PersonnelService;

$user = Session::get('user');
if ($user) {
    $role = strtoupper((string)($user['role_name'] ?? ''));
    if (in_array($role, ['TRAINEE', 'PERSONNEL'], true)) {
        header('Location: tracker.php');
    } else {
        header('Location: dashboard.php');
    }
    exit;
}

$csrfToken = Session::getCsrfToken();
$units = PersonnelService::listUnits();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="#f8f9fa">
    <title>สมัครสมาชิกเข้ารับการฝึก - Personnel Live GPS Tracking System</title>
    <link rel="stylesheet" href="assets/vendor/sb-admin/styles.css">
    <link rel="stylesheet" href="assets/vendor/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/gps-sb-admin.css?v=<?= time() ?>">
</head>
<body class="login-page">
    <div class="login-card shadow-lg" style="max-width: 520px;">
        <div class="login-logo mb-3">
            <div class="login-radar-badge d-inline-flex align-items-center justify-content-center rounded-circle bg-info bg-opacity-10 border border-info border-opacity-25 text-info mb-2" style="width: 56px; height: 56px;">
                <i class="bi bi-person-plus-fill fs-3"></i>
            </div>
            <h4 class="fw-bold text-white mb-1">สมัครสมาชิกเข้ารับการฝึก</h4>
            <p class="text-muted small mb-2">กรอกรหัสลับเพื่อเข้าร่วมแผนการฝึกและรับรหัสประจำตัวอัตโนมัติ</p>
            <div class="d-flex justify-content-center align-items-center gap-2 small">
                <span id="regStepBadge1" class="badge bg-primary">1. รหัสลับการฝึก</span>
                <span class="text-muted">→</span>
                <span id="regStepBadge2" class="badge bg-secondary">2. ข้อมูลกำลังพล</span>
            </div>
        </div>

        <input type="hidden" id="csrfToken" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

        <!-- Step 1: Verify Secret Code -->
        <div id="stepVerifyCode">
            <div class="mb-3">
                <label class="form-label small text-muted" for="secretCodeInput">รหัสลับการฝึก (Secret Code) <span class="text-danger">*</span></label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-key-fill text-warning"></i></span>
                    <input type="text" id="secretCodeInput" class="form-control" placeholder="ระบุรหัสลับที่ได้รับจากผู้ดูแลระบบ เช่น HMC2026" autofocus>
                </div>
                <div class="form-text text-muted small">ระบบจะตรวจสอบรหัสลับและนำท่านเข้าสู่แผนการฝึกนั้นโดยอัตโนมัติ</div>
            </div>
            <button type="button" id="btnVerifyCode" class="btn btn-info text-dark fw-semibold w-100 py-2">
                <i class="bi bi-shield-check me-1"></i>ตรวจสอบรหัสลับการฝึก
            </button>
        </div>

        <!-- Step 2: Registration Form -->
        <form id="registerForm" class="d-none">
            <div class="alert alert-info py-2 px-3 small mb-3 d-flex justify-content-between align-items-center">
                <div>
                    <div class="fw-bold" id="verifiedSessionName">-</div>
                    <div class="text-info-emphasis" style="font-size:0.75rem;">รหัสประจำตัวขึ้นต้นด้วย: <strong id="verifiedPrefix">-</strong></div>
                </div>
                <button type="button" id="btnChangeCode" class="btn btn-sm btn-outline-light py-0 px-2">เปลี่ยนรหัส</button>
            </div>

            <div class="row g-2 mb-2">
                <div class="col-12">
                    <label class="form-label small text-muted mb-1">รหัสทหาร 10 หลัก <span class="text-danger">*</span></label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text fw-bold text-info" id="prefixAddon">HMC-</span>
                        <input type="text" id="regMilitaryId" class="form-control" maxlength="10" pattern="\d{10}" placeholder="ตัวเลข 10 หลัก เช่น 1234567890" required>
                    </div>
                    <div class="form-text text-muted" style="font-size:0.72rem;">รหัสประจำตัวเต็ม: <strong class="text-white" id="fullPidPreview">-</strong></div>
                </div>

                <div class="col-4">
                    <label class="form-label small text-muted mb-1">ยศ</label>
                    <input type="text" id="regRank" class="form-control form-control-sm" placeholder="เช่น ส.อ., พลฯ">
                </div>
                <div class="col-8">
                    <label class="form-label small text-muted mb-1">ชื่อ - นามสกุล <span class="text-danger">*</span></label>
                    <input type="text" id="regFullName" class="form-control form-control-sm" placeholder="ชื่อ นามสกุล" required>
                </div>

                <div class="col-12">
                    <label class="form-label small text-muted mb-1" for="regUnitId">สังกัด / หน่วย <span class="text-danger">*</span></label>
                    <select id="regUnitId" class="form-select form-select-sm" required>
                        <option value="">-- เลือกสังกัด / หน่วย --</option>
                        <?php foreach ($units as $un): ?>
                            <option value="<?= (int)$un['id'] ?>">
                                <?= htmlspecialchars((string)$un['unit_name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string)$un['unit_code'], ENT_QUOTES, 'UTF-8') ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-6">
                    <label class="form-label small text-muted mb-1">ตำแหน่ง (กรอกเอง) <span class="text-danger">*</span></label>
                    <input type="text" id="regPosition" class="form-control form-control-sm" placeholder="เช่น พลยิง, ผบ.หมู่" required>
                </div>
                <div class="col-6">
                    <label class="form-label small text-muted mb-1">เบอร์ติดต่อ <span class="text-danger">*</span></label>
                    <input type="tel" id="regPhone" class="form-control form-control-sm" placeholder="08x-xxx-xxxx" required>
                </div>
                <div class="col-4">
                    <label class="form-label small text-muted mb-1">หมู่เลือด</label>
                    <select id="regBloodType" class="form-select form-select-sm">
                        <option value="O">O</option>
                        <option value="A">A</option>
                        <option value="B">B</option>
                        <option value="AB">AB</option>
                        <option value="O-">O-</option>
                        <option value="A-">A-</option>
                        <option value="B-">B-</option>
                        <option value="AB-">AB-</option>
                    </select>
                </div>
                <div class="col-8">
                    <label class="form-label small text-muted mb-1">ชื่อผู้ติดต่อฉุกเฉิน</label>
                    <input type="text" id="regEmergencyName" class="form-control form-control-sm" placeholder="ชื่อ-สกุล ผู้ติดต่อฉุกเฉิน">
                </div>
                <div class="col-6">
                    <label class="form-label small text-muted mb-1">ประวัติแพ้ยา / อาหาร</label>
                    <input type="text" id="regAllergies" class="form-control form-control-sm" placeholder="ไม่มี">
                </div>
                <div class="col-6">
                    <label class="form-label small text-muted mb-1">ข้อมูลทางการแพทย์</label>
                    <input type="text" id="regMedicalNotes" class="form-control form-control-sm" placeholder="โรคประจำตัว (ถ้ามี)">
                </div>
                <div class="col-12">
                    <label class="form-label small text-muted mb-1" for="regAddress">ที่อยู่ปัจจุบัน</label>
                    <textarea id="regAddress" class="form-control form-control-sm" rows="2" maxlength="500" placeholder="ระบุที่อยู่ (ไม่บังคับ)"></textarea>
                </div>

                <div class="col-6">
                    <label class="form-label small text-muted mb-1">ชื่อผู้ใช้ (Username)</label>
                    <input type="text" id="regUsername" class="form-control form-control-sm" placeholder="เว้นว่าง = ใช้รหัสประจำตัว">
                </div>
                <div class="col-6">
                    <label class="form-label small text-muted mb-1">รหัสผ่าน (≥ 8 ตัว) <span class="text-danger">*</span></label>
                    <div class="input-group input-group-sm">
                        <input type="password" id="regPassword" class="form-control form-control-sm" minlength="8" placeholder="อย่างน้อย 8 ตัวอักษร" required>
                        <button class="btn btn-outline-secondary" type="button" id="toggleRegPwd" tabindex="-1"><i class="bi bi-eye"></i></button>
                    </div>
                    <div class="progress mt-1" style="height: 4px;">
                        <div id="regPwdStrengthBar" class="progress-bar bg-danger" style="width: 0%;"></div>
                    </div>
                </div>
                <div class="col-12">
                    <div class="form-text text-muted" style="font-size:0.72rem;">
                        <i class="bi bi-info-circle me-1"></i>หากเคยฝึกในปีที่ผ่านมา กรอกรหัสทหารเดิม + รหัสผ่านเดิมเพื่อเข้าร่วมรอบฝึกใหม่ได้ทันที
                    </div>
                </div>
            </div>

            <button type="submit" id="btnSubmitRegister" class="btn btn-success w-100 py-2 fw-semibold mt-2">
                <i class="bi bi-check-circle-fill me-1"></i>ยืนยันสมัครสมาชิก (สิทธิ์: PERSONNEL)
            </button>
        </form>

        <div class="mt-3 text-center">
            <a href="login.php" class="text-decoration-none small text-info">
                <i class="bi bi-arrow-left me-1"></i>มีบัญชีอยู่แล้ว? กลับไปเข้าสู่ระบบ
            </a>
        </div>
    </div>

    <script src="assets/vendor/bootstrap.bundle.min.js"></script>
    <script src="assets/vendor/sweetalert2.all.min.js"></script>
    <script>
        let verifiedSecret = '';
        let verifiedPrefix = '';

        const step1 = document.getElementById('stepVerifyCode');
        const step2 = document.getElementById('registerForm');
        const secretInput = document.getElementById('secretCodeInput');
        const milIdInput = document.getElementById('regMilitaryId');
        const pidPreview = document.getElementById('fullPidPreview');

        function updatePreview() {
            const digits = milIdInput.value.replace(/\D/g, '').slice(0, 10);
            milIdInput.value = digits;
            pidPreview.innerText = digits ? (verifiedPrefix + digits) : (verifiedPrefix + 'XXXXXXXXXX');
        }
        milIdInput.addEventListener('input', updatePreview);

        secretInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                document.getElementById('btnVerifyCode').click();
            }
        });

        document.getElementById('btnVerifyCode').addEventListener('click', async () => {
            const code = secretInput.value.trim();
            if (!code) {
                return Swal.fire({ icon: 'warning', title: 'กรุณาระบุรหัสลับ', background: '#fff', color: '#212529' });
            }
            try {
                const res = await fetch('api/auth/verify-training-code.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ secret_code: code })
                });
                const json = await res.json();
                if (!res.ok) throw new Error(json.message || 'รหัสลับไม่ถูกต้อง');

                verifiedSecret = code;
                verifiedPrefix = json.data.prefix_code || '';
                document.getElementById('verifiedSessionName').innerText = json.data.session_name;
                document.getElementById('verifiedPrefix').innerText = verifiedPrefix || '(ไม่มีตัวย่อ)';
                document.getElementById('prefixAddon').innerText = verifiedPrefix || '#';

                step1.classList.add('d-none');
                step2.classList.remove('d-none');
                document.getElementById('regStepBadge1').className = 'badge bg-success';
                document.getElementById('regStepBadge2').className = 'badge bg-primary';
                updatePreview();
            } catch (err) {
                Swal.fire({ icon: 'error', title: 'ตรวจสอบไม่สำเร็จ', text: err.message, background: '#fff', color: '#212529' });
            }
        });

        document.getElementById('btnChangeCode').addEventListener('click', () => {
            step2.classList.add('d-none');
            step1.classList.remove('d-none');
            document.getElementById('regStepBadge1').className = 'badge bg-primary';
            document.getElementById('regStepBadge2').className = 'badge bg-secondary';
        });

        const regPwdInput = document.getElementById('regPassword');
        const regPwdBar = document.getElementById('regPwdStrengthBar');
        document.getElementById('toggleRegPwd')?.addEventListener('click', () => {
            const isPwd = regPwdInput.type === 'password';
            regPwdInput.type = isPwd ? 'text' : 'password';
            document.getElementById('toggleRegPwd').innerHTML = isPwd ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
        });
        regPwdInput?.addEventListener('input', () => {
            const v = regPwdInput.value;
            let score = 0;
            if (v.length >= 8) score += 35;
            if (/[A-Z]/.test(v) && /[a-z]/.test(v)) score += 25;
            if (/\d/.test(v)) score += 20;
            if (/[^A-Za-z0-9]/.test(v)) score += 20;
            regPwdBar.style.width = `${score}%`;
            regPwdBar.className = score >= 80 ? 'progress-bar bg-success' : (score >= 50 ? 'progress-bar bg-warning' : 'progress-bar bg-danger');
        });

        step2.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = document.getElementById('btnSubmitRegister');
            btn.disabled = true;

            const payload = {
                secret_code: verifiedSecret,
                military_id: milIdInput.value.trim(),
                rank: document.getElementById('regRank').value.trim(),
                full_name: document.getElementById('regFullName').value.trim(),
                unit_id: document.getElementById('regUnitId').value ? parseInt(document.getElementById('regUnitId').value, 10) : null,
                unit_name: document.getElementById('regUnitId').selectedOptions?.[0]?.textContent?.trim() || '',
                position: document.getElementById('regPosition').value.trim(),
                phone: document.getElementById('regPhone').value.trim(),
                blood_type: document.getElementById('regBloodType').value,
                emergency_contact_name: document.getElementById('regEmergencyName').value.trim(),
                allergies: document.getElementById('regAllergies').value.trim(),
                medical_notes: document.getElementById('regMedicalNotes').value.trim(),
                address: document.getElementById('regAddress').value.trim(),
                username: document.getElementById('regUsername').value.trim(),
                password: document.getElementById('regPassword').value,
                csrf_token: document.getElementById('csrfToken').value
            };

            try {
                const res = await fetch('api/auth/register.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': payload.csrf_token },
                    body: JSON.stringify(payload)
                });
                const json = await res.json();
                if (!res.ok) throw new Error(json.message || 'สมัครสมาชิกไม่สำเร็จ');

                await Swal.fire({
                    icon: 'success',
                    title: 'สมัครสมาชิกสำเร็จ!',
                    html: `รหัสประจำตัวของคุณคือ <strong class="text-info">${json.data.personnel_id}</strong><br>ชื่อผู้ใช้: <strong>${json.data.username}</strong><br>เข้าร่วมแผน: <strong>${json.data.session_name}</strong>`,
                    background: '#fff',
                    color: '#212529',
                    confirmButtonText: 'ไปหน้าเข้าสู่ระบบ'
                });
                window.location.href = 'login.php';
            } catch (err) {
                Swal.fire({ icon: 'error', title: 'สมัครสมาชิกไม่สำเร็จ', text: err.message, background: '#fff', color: '#212529' });
            } finally {
                btn.disabled = false;
            }
        });
    </script>
</body>
</html>
