# ระบบติดตามกำลังพลแบบสด (Personnel Live GPS Tracking System)
### SQLite 3 Production Edition (Vanilla PHP 8.2+, SQLite 3 WAL, Leaflet.js)

ระบบติดตามตำแหน่งกำลังพลแบบเรียลไทม์ ออกแบบตามมาตรฐาน Modular Monolith บน **SQLite 3 (Write-Ahead Logging)** พร้อมระบบป้องกันการขัดแย้ง Database Lock และความมั่นคงปลอดภัยสูงสุดตามมาตรฐาน PDPA

---

## 📁 โครงสร้างโปรเจกต์ (Project Structure)

```text
gps_tool/
├── config/
│   ├── app.php                # การตั้งค่าแอปพลิเคชัน (Session, Tracking Intervals)
│   └── database.php           # การตั้งค่า SQLite 3 และ PRAGMA (WAL, busy_timeout, foreign_keys)
├── database/
│   ├── personnel_tracking.sqlite      # ไฟล์ฐานข้อมูลหลัก (อยู่นอก Public Web Root)
│   ├── personnel_tracking.sqlite-wal  # Write-Ahead Log (ความเร็วสูง รองรับการเขียนแบบขนาน)
│   ├── personnel_tracking.sqlite-shm  # Shared Memory Index สำหรับ Concurrent Readers
│   └── schema_sqlite.sql              # Migration SQL สำหรับสร้างตาราง SQLite
├── backups/                   # โฟลเดอร์เก็บ Safe Online Backup (.sqlite)
├── scripts/
│   ├── backup_sqlite.php      # สคริปต์สำรองข้อมูลแบบออนไลน์ (VACUUM INTO ไม่ขัดขวางระบบ)
│   └── restore_sqlite.php     # สคริปต์กู้คืนฐานข้อมูลพร้อมตรวจสอบ Integrity Check
├── logs/                      # บันทึก Error Log
├── public/                    # Document Root ของ Web Server
│   ├── .htaccess              # Apache Security Headers & Restrictions
│   ├── index.php              # ประตูทางเข้าและ Router
│   ├── login.php              # หน้าจอยืนยันตัวตน
│   ├── tracker.php            # หน้าจอสำหรับกำลังพล (Mobile Geolocation Watcher)
│   ├── dashboard.php          # หน้าจอ Live Tracking แผนที่สดสำหรับเจ้าหน้าที่
│   ├── history.php            # หน้าจอตรวจสอบประวัติเส้นทางย้อนหลัง (Route History)
│   ├── geofence.php           # หน้าจอจัดการขอบเขตพื้นที่การฝึก (Geofence Engine)
│   ├── assets/
│   │   ├── css/app.css        # Modern Enterprise & Responsive Design
│   │   └── js/
│   │       ├── tracker.js     # Engine Geolocation, WakeLock, Queue & Retry
│   │       └── live_map.js    # Engine Leaflet, 3s Polling, Marker Reconciliation
│   └── api/
│       ├── auth/              # login.php, logout.php, me.php, csrf.php
│       ├── tracking/          # start.php, stop.php, update-location.php, live-locations.php, history.php, status.php
│       ├── geofences/         # list.php, create.php, events.php
│       ├── personnel/         # list.php, create.php, meta.php
│       └── system/            # backup.php (Super Admin Online Backup API)
├── src/                       # Application Core & Business Logic
│   ├── init.php               # Bootstrap & PSR-4 Autoloader
│   ├── Core/
│   │   ├── Database.php       # SQLite Connection & Retry Transaction Manager (BEGIN IMMEDIATE)
│   │   ├── Request.php
│   │   ├── Response.php
│   │   └── Session.php
│   ├── Middleware/            # AuthMiddleware, CsrfMiddleware, RateLimiter
│   ├── Services/              # AuthService, TrackingService, GeofenceService, PersonnelService, AuditService
│   └── Utils/                 # GeoUtils (Haversine, Ray-Casting Polygon, Coordinate Bounds)
└── tests/
    ├── test_sqlite_concurrency.py   # Stress Test การรับส่งพิกัดพร้อมกัน 10 Threads (300 Write TPS)
    └── test_sqlite_full_system.py   # End-to-End System Integrity Verification
```

---

## ⚙️ คุณสมบัติทางเทคนิคเฉพาะของ SQLite 3

1. **โหมด WAL (Write-Ahead Logging):**
   - ผู้เปิดดู Dashboard แผนที่สด (อ่านทุก 3 วินาที) จะอ่านข้อมูลจาก Shared Memory Index โดย **ไม่บล็อก** กำลังพลที่กำลังส่งพิกัด
   - กำลังพลส่งพิกัดเข้ามาทุก 5 วินาที ข้อมูลจะถูกเขียนต่อท้ายไฟล์ WAL อย่างรวดเร็ว (~1.5 มิลลิวินาทีต่อจุด) โดย **ไม่ทำให้หน้าจอแผนที่กระตุก**
2. **การจัดการ Database Lock และ SQLITE_BUSY:**
   - ใช้ `PRAGMA busy_timeout = 5000;` ให้ฐานข้อมูลรอคิวเขียนสูงสุด 5 วินาที
   - ใช้ `BEGIN IMMEDIATE` เสมอในธุรกรรมบันทึกพิกัดเพื่อป้องกัน Deadlock
   - มีระบบ Application Retry พร้อม **Exponential Backoff with Jitter** รองรับกรณีเกิด Write Contention หนาแน่น
3. **ความปลอดภัยของตำแหน่งไฟล์:**
   - ฐานข้อมูลถูกเก็บไว้ที่ `database/personnel_tracking.sqlite` ซึ่ง **อยู่นอกโฟลเดอร์ `public/`** โดยมี Web Server คุ้มครอง ป้องกันไม่ให้บุคคลภายนอกดาวน์โหลดไฟล์ฐานข้อมูลผ่าน URL ได้อย่างเด็ดขาด

---

## 📦 การสำรองและกู้คืนข้อมูล (Safe Online Backup & Restore)

> **ข้อควรระวัง:** ในโหมด WAL ห้ามคัดลอกไฟล์ `.sqlite` ดิบๆ ขณะที่ระบบกำลังทำงานอยู่เด็ดขาด

### 1. การสำรองข้อมูล (Online Backup)
สร้างไฟล์ Snapshot ที่ผสานข้อมูล WAL อย่างสมบูรณ์และปลอดภัย:
```bash
php scripts/backup_sqlite.php
```
*(หรือสั่งผ่าน API `POST /api/system/backup.php` โดยบัญชีสิทธิ์ Super Admin)*

### 2. การกู้คืนข้อมูล (Restore)
ตรวจสอบความสมบูรณ์ (Integrity Check) และกู้คืนไฟล์ฐานข้อมูล:
```bash
php scripts/restore_sqlite.php backups/personnel_tracking_20261126_164500.sqlite
```

---

## 🧪 การทดสอบระบบ (Automated Tests)

1. **ทดสอบความพร้อมกันและจำลองการส่งพิกัดความถี่สูง (Concurrency & Stress Test):**
   ```bash
   python3 tests/test_sqlite_concurrency.py
   ```
2. **ทดสอบระบบรอบด้านแบบ End-to-End (Integrity Verification):**
   ```bash
   python3 tests/test_sqlite_full_system.py
   ```

---

## 👤 บัญชีผู้ดูแลระบบเริ่มต้น
- **Username:** `admin`
- **Password:** `Admin@GPSTracker2026!`
- **Role:** `SUPER_ADMIN`
