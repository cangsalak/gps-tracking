# Mobile Native App Wrapper (Capacitor — Android & iOS)

Wrapper นี้ใช้สำหรับสร้างแอป Android (`.apk`/`.aab`) และ iOS (`.ipa`) เพื่อ **ติดตามตำแหน่ง GPS ในพื้นหลังได้ 100% ตลอดเวลาแม้พับแอปหรือปิดหน้าจอ** โดยใช้ Backend PHP + PostgreSQL + PostGIS เดิมทั้งหมด

---

## 1. ตั้งค่า URL ของ Subdomain จริง
แก้ไขไฟล์ `mobile/capacitor.config.json`:
```json
"server": {
  "url": "https://gps.yourdomain.com/login.php",
  "allowNavigation": ["gps.yourdomain.com"]
}
```
> **สำคัญ**: บน Production ต้องใช้ **HTTPS** เพื่อให้เบราว์เซอร์/WebView อนุญาต GPS และ Cookie ทำงานได้อย่างปลอดภัย

---

## 2. ติดตั้งและสร้างโปรเจกต์ Native
```bash
cd mobile
npm install
npx cap add android
npx cap add ios
npx cap sync
```

---

## 3. ตั้งค่าสิทธิ์ Background GPS บน Android
เปิดไฟล์ `mobile/android/app/src/main/AndroidManifest.xml` แล้วเพิ่มสิทธิ์ต่อไปนี้ภายใน `<manifest>`:
```xml
<uses-permission android:name="android.permission.ACCESS_COARSE_LOCATION" />
<uses-permission android:name="android.permission.ACCESS_FINE_LOCATION" />
<uses-permission android:name="android.permission.ACCESS_BACKGROUND_LOCATION" />
<uses-permission android:name="android.permission.FOREGROUND_SERVICE" />
<uses-permission android:name="android.permission.FOREGROUND_SERVICE_LOCATION" />
<uses-permission android:name="android.permission.WAKE_LOCK" />
```
และใน `<application>` เพิ่ม Service ของ Background Geolocation (ตามคู่มือ `@capacitor-community/background-geolocation`):
```xml
<service
    android:name="com.equimaps.capacitor_background_geolocation.BackgroundGeolocationService"
    android:enabled="true"
    android:exported="false"
    android:foregroundServiceType="location" />
```
จากนั้นเปิด Android Studio เพื่อ Build APK:
```bash
npx cap open android
```

---

## 4. ตั้งค่าสิทธิ์ Background GPS บน iPhone (iOS)
เปิดโปรเจกต์ใน Xcode (`npx cap open ios`) แล้วตั้งค่า:
1. **Signing & Capabilities** → กด `+ Capability` → เลือก **Background Modes** → ติ๊กถูก **`Location updates`**
2. เปิด `Info.plist` แล้วเพิ่มข้อความขอสิทธิ์:
   - `NSLocationWhenInUseUsageDescription`: `ระบบต้องใช้ตำแหน่ง GPS เพื่อรายงานพิกัดระหว่างการฝึก`
   - `NSLocationAlwaysAndWhenInUseUsageDescription`: `ระบบต้องใช้ตำแหน่ง GPS ต่อเนื่องในพื้นหลังเพื่อติดตามความปลอดภัยระหว่างการฝึก`

---

## 5. การทำงานร่วมกับระบบเว็บเดิม
ใน `public/assets/js/tracker_pwa.js` ได้เพิ่มการตรวจจับ `window.Capacitor?.isNativePlatform()` ไว้แล้ว:
- เมื่อรันในแอปมือถือ: ระบบจะเรียก `BackgroundGeolocation.addWatcher(...)` (แสดง Notification บน Android และอ่าน GPS ต่อเนื่องในพื้นหลังได้แม้ล็อกหน้าจอ) แล้วบันทึกลง IndexedDB + Sync เข้า `/api/v1/gps/sync.php` และ `/api/tracking/heartbeat.php` อัตโนมัติ
- เมื่อรันบนเว็บเบราว์เซอร์ปกติ: ใช้ `navigator.geolocation.watchPosition` ตามเดิม 100%
