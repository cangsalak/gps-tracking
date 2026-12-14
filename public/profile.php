<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/init.php';

use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\PersonnelService;
use App\Services\ProfileService;

$user = AuthMiddleware::authenticate(true);
$profile = ProfileService::getOwnProfile((int)$user['id']);
$units = PersonnelService::listUnits();
if ($profile === null) {
    http_response_code(404);
    exit('ไม่พบข้อมูลโปรไฟล์ของบัญชีนี้');
}

$csrfToken = Session::getCsrfToken();
$pageTitle = 'ข้อมูลส่วนตัว - Personnel Live GPS Tracking System';
$activeNav = 'profile';
$escape = static fn(mixed $value): string => htmlspecialchars(
    (string)($value ?? ''),
    ENT_QUOTES,
    'UTF-8'
);

require_once __DIR__ . '/../src/Views/sb_layout_head.php';
?>

<main class="container py-4" style="max-width: 900px;">
    <header class="mb-4">
        <h1 class="h3 fw-bold mb-1">ข้อมูลส่วนตัว / สังกัด</h1>
        <p class="text-muted mb-0">ตรวจสอบและแก้ไขข้อมูลโปรไฟล์ของคุณได้จากหน้านี้</p>
    </header>

    <section class="gps-card mb-3" aria-labelledby="profileAccountTitle">
        <div class="gps-card-header">
            <h2 class="h6 mb-0" id="profileAccountTitle">
                <i class="bi bi-person-vcard text-info me-1" aria-hidden="true"></i>ข้อมูลบัญชี
            </h2>
        </div>
        <div class="gps-card-body">
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="profilePersonnelId">รหัสประจำตัว</label>
                    <input id="profilePersonnelId" class="form-control" value="<?= $escape($profile['personnel_id']) ?>" readonly>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="profileUsername">ชื่อผู้ใช้ (Username) <span class="text-danger">*</span></label>
                    <input id="profileUsername" class="form-control" maxlength="100" pattern="[A-Za-z0-9_.\-]{3,100}" value="<?= $escape($profile['username']) ?>" required>
                </div>
            </div>
            <p class="form-text mb-0 mt-2">รหัสประจำตัวแก้ไขไม่ได้ แต่สามารถแก้ไขชื่อผู้ใช้และกดบันทึกด้านล่างได้</p>
        </div>
    </section>

    <section class="gps-card mb-3" aria-labelledby="profilePhotoTitle">
        <div class="gps-card-body d-flex flex-column flex-sm-row align-items-center gap-3">
            <div class="profile-photo-preview-wrap mb-0" aria-hidden="true">
                <img data-profile-photo-avatar alt="" hidden>
                <i class="bi bi-person-circle" data-profile-photo-fallback></i>
            </div>
            <div class="flex-grow-1 text-center text-sm-start">
                <h2 class="h6 mb-1" id="profilePhotoTitle">รูปโปรไฟล์</h2>
                <p class="text-muted small mb-2">ใช้รูปของคุณบนแผนที่และในหน้าระบบ</p>
                <button class="btn btn-outline-info" type="button" id="btnProfilePhotoPage">
                    <i class="bi bi-image me-1" aria-hidden="true"></i>เปลี่ยนรูปโปรไฟล์
                </button>
            </div>
        </div>
    </section>

    <section class="gps-card" aria-labelledby="profileDetailsTitle">
        <div class="gps-card-header">
            <h2 class="h6 mb-0" id="profileDetailsTitle">
                <i class="bi bi-pencil-square text-info me-1" aria-hidden="true"></i>ข้อมูลส่วนตัวและสังกัด
            </h2>
        </div>
        <div class="gps-card-body">
            <div id="profileMessage" class="alert d-none" role="status" aria-live="polite"></div>
            <form id="profileForm">
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="profileFullName">ชื่อ - นามสกุล <span class="text-danger" aria-hidden="true">*</span></label>
                        <input
                            id="profileFullName"
                            class="form-control"
                            type="text"
                            name="full_name"
                            autocomplete="name"
                            maxlength="150"
                            value="<?= $escape($profile['full_name']) ?>"
                            required
                        >
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="profileUnitId">สังกัด / หน่วย <span class="text-danger" aria-hidden="true">*</span></label>
                        <select id="profileUnitId" class="form-select" name="unit_id" required>
                            <?php foreach ($units as $un): ?>
                                <option value="<?= (int)$un['id'] ?>" <?= (int)($profile['unit_id'] ?? 0) === (int)$un['id'] ? 'selected' : '' ?>>
                                    <?= $escape($un['unit_name']) ?> (<?= $escape($un['unit_code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="profileRank">ยศ</label>
                        <input
                            id="profileRank"
                            class="form-control"
                            type="text"
                            name="rank"
                            maxlength="50"
                            value="<?= $escape($profile['rank']) ?>"
                        >
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="profilePosition">ตำแหน่ง</label>
                        <input
                            id="profilePosition"
                            class="form-control"
                            type="text"
                            name="position"
                            maxlength="100"
                            value="<?= $escape($profile['position']) ?>"
                        >
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="profileServiceNumber">เลขประจำตัวทหาร (10 หลัก)</label>
                        <input
                            id="profileServiceNumber"
                            class="form-control"
                            type="text"
                            name="service_number"
                            maxlength="50"
                            value="<?= $escape($profile['service_number']) ?>"
                        >
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="profileBloodType">หมู่เลือด</label>
                        <select id="profileBloodType" class="form-select" name="blood_type">
                            <?php foreach (['O', 'A', 'B', 'AB', 'O-', 'A-', 'B-', 'AB-'] as $bt): ?>
                                <option value="<?= $bt ?>" <?= ($profile['blood_type'] ?? 'O') === $bt ? 'selected' : '' ?>><?= $bt ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="profilePhone">เบอร์ติดต่อ</label>
                        <input
                            id="profilePhone"
                            class="form-control"
                            type="tel"
                            name="phone"
                            autocomplete="tel"
                            inputmode="tel"
                            maxlength="50"
                            value="<?= $escape($profile['phone']) ?>"
                        >
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="profileEmergencyName">ชื่อผู้ติดต่อฉุกเฉิน</label>
                        <input
                            id="profileEmergencyName"
                            class="form-control"
                            type="text"
                            name="emergency_contact_name"
                            maxlength="150"
                            value="<?= $escape($profile['emergency_contact_name']) ?>"
                        >
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="profileAllergies">ประวัติแพ้ยา / อาหาร</label>
                        <input
                            id="profileAllergies"
                            class="form-control"
                            type="text"
                            name="allergies"
                            placeholder="ไม่มี"
                            value="<?= $escape($profile['allergies']) ?>"
                        >
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="profileMedicalNotes">ข้อมูลทางการแพทย์</label>
                        <input
                            id="profileMedicalNotes"
                            class="form-control"
                            type="text"
                            name="medical_notes"
                            value="<?= $escape($profile['medical_notes']) ?>"
                        >
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="profileAddress">ที่อยู่ปัจจุบัน</label>
                        <textarea
                            id="profileAddress"
                            class="form-control"
                            name="address"
                            autocomplete="street-address"
                            rows="4"
                            maxlength="500"
                        ><?= $escape($profile['address']) ?></textarea>
                    </div>
                </div>
                <div class="d-flex flex-column flex-sm-row gap-2 mt-4">
                    <button class="btn btn-primary" type="submit" id="btnSaveProfile">
                        <i class="bi bi-save me-1" aria-hidden="true"></i>บันทึกข้อมูล
                    </button>
                    <a class="btn btn-outline-secondary" href="tracker.php">
                        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>กลับหน้า Tracker
                    </a>
                </div>
            </form>
        </div>
    </section>
</main>

<?php
$extraScripts = '
<script>
    const profileForm = document.getElementById("profileForm");
    const profileMessage = document.getElementById("profileMessage");
    const saveProfileButton = document.getElementById("btnSaveProfile");

    document.getElementById("btnProfilePhotoPage")?.addEventListener("click", () => {
        if (window.profilePhotoController) {
            window.profilePhotoController.open();
        } else {
            window.gpsAlert("เปิดรูปโปรไฟล์ไม่ได้", "กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง", "error");
        }
    });

    profileForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (!profileForm.reportValidity()) return;

        saveProfileButton.disabled = true;
        saveProfileButton.innerHTML = \'<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>กำลังบันทึก...\';
        profileMessage.className = "alert alert-info";
        profileMessage.textContent = "กำลังบันทึกข้อมูล...";

        const profileUnitSel = document.getElementById("profileUnitId");
        const payload = {
            username: document.getElementById("profileUsername").value.trim(),
            full_name: document.getElementById("profileFullName").value.trim(),
            unit_id: profileUnitSel?.value ? parseInt(profileUnitSel.value, 10) : null,
            unit_name: profileUnitSel?.selectedOptions?.[0]?.textContent?.trim() || "",
            rank: document.getElementById("profileRank").value.trim(),
            position: document.getElementById("profilePosition").value.trim(),
            service_number: document.getElementById("profileServiceNumber").value.trim(),
            blood_type: document.getElementById("profileBloodType").value,
            emergency_contact_phone: document.getElementById("profilePhone").value.trim(),
            emergency_contact_name: document.getElementById("profileEmergencyName").value.trim(),
            allergies: document.getElementById("profileAllergies").value.trim(),
            medical_notes: document.getElementById("profileMedicalNotes").value.trim(),
            address: document.getElementById("profileAddress").value.trim()
        };

        try {
            const response = await fetch("api/auth/update-profile.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-Token": document.getElementById("csrfToken").value
                },
                body: JSON.stringify(payload)
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.message || "บันทึกข้อมูลไม่สำเร็จ");

            profileMessage.className = "alert alert-success";
            profileMessage.textContent = "บันทึกข้อมูลเรียบร้อยแล้ว กำลังอัปเดตหน้า...";
            window.setTimeout(() => window.location.reload(), 700);
        } catch (error) {
            profileMessage.className = "alert alert-danger";
            profileMessage.textContent = error instanceof Error ? error.message : "เกิดข้อผิดพลาดในการบันทึกข้อมูล";
            saveProfileButton.disabled = false;
            saveProfileButton.innerHTML = \'<i class="bi bi-save me-1" aria-hidden="true"></i>บันทึกข้อมูล\';
        }
    });
</script>
';
require_once __DIR__ . '/../src/Views/sb_layout_foot.php';
?>
