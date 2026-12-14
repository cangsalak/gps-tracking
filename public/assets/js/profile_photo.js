class ProfilePhotoController {
    constructor() {
        this.openButton = document.getElementById('btnOpenProfilePhoto');
        this.modalElement = document.getElementById('profilePhotoModal');
        this.form = document.getElementById('profilePhotoForm');
        this.fileInput = document.getElementById('profilePhotoInput');
        this.preview = document.getElementById('profilePhotoPreview');
        this.previewFallback = document.getElementById('profilePhotoPreviewFallback');
        this.message = document.getElementById('profilePhotoMessage');
        this.saveButton = document.getElementById('btnSaveProfilePhoto');
        this.currentPhotoUrl = null;
        this.previewObjectUrl = null;
        this.userId = null;
        this.currentUserData = null;

        if (!this.modalElement || !this.form || !this.fileInput) return;
        this.modal = bootstrap.Modal.getOrCreateInstance(this.modalElement);
        this.init();
    }

    init() {
        this.openButton?.addEventListener('click', () => this.open());
        this.fileInput.addEventListener('change', () => this.previewSelectedFile());
        this.form.addEventListener('submit', (event) => {
            event.preventDefault();
            this.uploadSelectedFile();
        });
        this.preview.addEventListener('error', () => this.showFallback());
        this.loadCurrentPhoto();
    }

    async loadCurrentPhoto() {
        try {
            const response = await fetch(window.gpsUrl ? window.gpsUrl('api/auth/me.php') : 'api/auth/me.php', {
                headers: { Accept: 'application/json' }
            });
            const result = await response.json();
            if (!response.ok || !result.success || !result.data?.user) {
                throw new Error(result.message || 'อ่านข้อมูลโปรไฟล์ไม่ได้');
            }

            this.userId = Number(result.data.user.id);
            this.currentUserData = result.data.user;
            this.availableUnits = Array.isArray(result.data.units) ? result.data.units : [];
            this.currentPhotoUrl = result.data.user.profile_photo_url || null;
            this.updateAvatars(this.currentPhotoUrl);
            this.populateForm(this.currentUserData);
        } catch (error) {
            console.error('[PROFILE_PHOTO] Could not load current profile:', error);
        }
    }

    populateForm(u) {
        if (!u) return;
        const setVal = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.value = val ?? '';
        };
        setVal('upPersonnelId', u.personnel_id);
        setVal('upUsername', u.username);
        setVal('upRoleName', u.role_name);
        setVal('upRank', u.rank);
        setVal('upFullName', u.full_name);
        const unitSel = document.getElementById('upUnitId');
        if (unitSel) {
            const units = this.availableUnits || [];
            unitSel.innerHTML = units.map(un =>
                `<option value="${Number(un.id)}">${String(un.unit_name).replace(/</g, '&lt;')} (${String(un.unit_code || '').replace(/</g, '&lt;')})</option>`
            ).join('');
            if (u.unit_id) unitSel.value = String(u.unit_id);
        }
        setVal('upPosition', u.position);
        setVal('upServiceNumber', u.service_number);
        setVal('upBloodType', u.blood_type || 'O');
        setVal('upPhone', u.emergency_contact_phone);
        setVal('upEmergencyName', u.emergency_contact_name);
        setVal('upAllergies', u.allergies);
        setVal('upMedicalNotes', u.medical_notes);
        setVal('upAddress', u.address);
    }

    async open() {
        this.clearMessage();
        this.fileInput.value = '';
        await this.loadCurrentPhoto();
        this.showPhoto(this.currentPhotoUrl);
        this.modal.show();
    }

    previewSelectedFile() {
        const file = this.fileInput.files?.[0];
        if (!file) return;

        const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
        if ((file.type && !allowedTypes.includes(file.type)) || file.size > 5 * 1024 * 1024) {
            this.fileInput.value = '';
            this.showMessage('เลือกไฟล์ JPEG, PNG หรือ WebP ที่มีขนาดไม่เกิน 5 MB', 'danger');
            return;
        }

        if (this.previewObjectUrl) URL.revokeObjectURL(this.previewObjectUrl);
        this.previewObjectUrl = URL.createObjectURL(file);
        this.showPhoto(this.previewObjectUrl);
        this.clearMessage();
    }

    async uploadSelectedFile() {
        const file = this.fileInput.files?.[0];
        const csrf = document.getElementById('csrfToken')?.value || '';
        this.saveButton.disabled = true;
        this.showMessage('กำลังบันทึกข้อมูลและรูปโปรไฟล์…', 'muted');

        try {
            // 1. Upload photo if a new file was selected
            if (file) {
                const formData = new FormData();
                formData.append('photo', file);
                const response = await fetch(window.gpsUrl ? window.gpsUrl('api/auth/upload-profile-photo.php') : 'api/auth/upload-profile-photo.php', {
                    method: 'POST',
                    headers: { 'X-CSRF-Token': csrf },
                    body: formData
                });
                const result = await response.json();
                if (!response.ok || !result.success || typeof result.data?.profile_photo_url !== 'string') {
                    throw new Error(result.message || 'บันทึกรูปโปรไฟล์ไม่สำเร็จ');
                }
                this.currentPhotoUrl = result.data.profile_photo_url;
                this.showPhoto(this.currentPhotoUrl);
                this.updateAvatars(this.currentPhotoUrl);
                this.fileInput.value = '';
                if (this.previewObjectUrl) {
                    URL.revokeObjectURL(this.previewObjectUrl);
                    this.previewObjectUrl = null;
                }
                window.dispatchEvent(new CustomEvent('profile-photo-updated', {
                    detail: { user_id: this.userId, profile_photo_url: this.currentPhotoUrl }
                }));
            }

            // 2. Save unified profile fields if present in modal
            const fullNameEl = document.getElementById('upFullName');
            if (fullNameEl) {
                const unitSel = document.getElementById('upUnitId');
                const payload = {
                    username: document.getElementById('upUsername')?.value.trim() || '',
                    full_name: fullNameEl.value.trim(),
                    unit_id: unitSel?.value ? parseInt(unitSel.value, 10) : null,
                    unit_name: unitSel?.selectedOptions?.[0]?.textContent?.trim() || '',
                    rank: document.getElementById('upRank')?.value.trim() || '',
                    position: document.getElementById('upPosition')?.value.trim() || '',
                    service_number: document.getElementById('upServiceNumber')?.value.trim() || '',
                    blood_type: document.getElementById('upBloodType')?.value || 'O',
                    emergency_contact_phone: document.getElementById('upPhone')?.value.trim() || '',
                    emergency_contact_name: document.getElementById('upEmergencyName')?.value.trim() || '',
                    allergies: document.getElementById('upAllergies')?.value.trim() || '',
                    medical_notes: document.getElementById('upMedicalNotes')?.value.trim() || '',
                    address: document.getElementById('upAddress')?.value.trim() || '',
                    csrf_token: csrf
                };
                const profRes = await fetch(window.gpsUrl ? window.gpsUrl('api/auth/update-profile.php') : 'api/auth/update-profile.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                    body: JSON.stringify(payload)
                });
                const profJson = await profRes.json();
                if (!profRes.ok || !profJson.success) {
                    throw new Error(profJson.message || 'บันทึกข้อมูลส่วนตัวไม่สำเร็จ');
                }
            }

            this.showMessage('บันทึกข้อมูลส่วนตัวและรูปโปรไฟล์เรียบร้อยแล้ว', 'success');
            if (window.showGpsToast) {
                window.showGpsToast('บันทึกข้อมูลส่วนตัวเรียบร้อยแล้ว', 'success');
            }
        } catch (error) {
            const message = error instanceof Error ? error.message : String(error);
            console.error('[PROFILE_PHOTO] Save failed:', message);
            this.showMessage(message, 'danger');
        } finally {
            this.saveButton.disabled = false;
        }
    }

    resolvePhotoUrl(photoUrl) {
        if (!photoUrl) return null;
        if (/^(https?:|blob:|data:)/i.test(photoUrl)) return photoUrl;
        return window.gpsUrl ? window.gpsUrl(photoUrl) : photoUrl;
    }

    updateAvatars(photoUrl) {
        const resolved = this.resolvePhotoUrl(photoUrl);
        document.querySelectorAll('[data-profile-photo-avatar]').forEach((image) => {
            const fallback = image.parentElement?.querySelector('[data-profile-photo-fallback]');
            if (!resolved) {
                image.hidden = true;
                image.removeAttribute('src');
                if (fallback) fallback.hidden = false;
                return;
            }

            image.onerror = () => {
                image.hidden = true;
                if (fallback) fallback.hidden = false;
            };
            image.onload = () => {
                image.hidden = false;
                if (fallback) fallback.hidden = true;
            };
            image.src = resolved;
        });
    }

    showPhoto(photoUrl) {
        const resolved = this.resolvePhotoUrl(photoUrl);
        if (!resolved) {
            this.preview.hidden = true;
            this.preview.removeAttribute('src');
            this.previewFallback.hidden = false;
            return;
        }
        this.previewFallback.hidden = true;
        this.preview.hidden = false;
        this.preview.src = resolved;
    }

    showFallback() {
        this.preview.hidden = true;
        this.previewFallback.hidden = false;
    }

    showMessage(message, type) {
        this.message.className = `small text-${type}`;
        this.message.textContent = message;
    }

    clearMessage() {
        this.message.className = 'small';
        this.message.textContent = '';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    window.profilePhotoController = new ProfilePhotoController();
});
