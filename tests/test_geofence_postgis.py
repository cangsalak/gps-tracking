#!/usr/bin/env python3
import requests

BASE_URL = "http://localhost:8000"

def test_geofencing():
    print("=" * 50)
    print("   POSTGIS GEOFENCING & SPATIAL EVENT TESTS   ")
    print("=" * 50)

    s = requests.Session()
    # 1. CSRF & Login
    csrf = s.get(f"{BASE_URL}/api/auth/csrf.php").json()["data"]["csrf_token"]
    login_res = s.post(
        f"{BASE_URL}/api/auth/login.php",
        json={"username": "admin", "password": "Admin@GPSTracker2026!", "csrf_token": csrf}
    )
    assert login_res.status_code == 200, f"Login failed: {login_res.text}"
    print("✔ Logged in successfully")

    # 2. Create Polygon Geofence (Zone Bravo)
    polygon_payload = {
        "training_session_id": 1,
        "name": "พื้นที่ทดสอบยุทธวิธี Bravo (Polygon Bravo)",
        "geometry_type": "POLYGON",
        "geometry_data": [
            [13.7500, 100.5000],
            [13.7600, 100.5000],
            [13.7600, 100.5100],
            [13.7500, 100.5100],
            [13.7500, 100.5000]
        ],
        "csrf_token": csrf
    }
    create_res = s.post(
        f"{BASE_URL}/api/geofences/create.php",
        json=polygon_payload,
        headers={"X-CSRF-Token": csrf}
    )
    assert create_res.status_code in [201, 200], f"Geofence create failed: {create_res.text}"
    fence_id = create_res.json()["data"]["id"]
    print(f"✔ Polygon Geofence created successfully: ID {fence_id}")

    # 3. List Geofences
    list_res = s.get(f"{BASE_URL}/api/geofences/list.php?session_id=1")
    assert list_res.status_code == 200
    fences = list_res.json()["data"]
    assert len(fences) >= 2, f"Expected at least 2 geofences, got {len(fences)}"
    print(f"✔ Listed {len(fences)} geofences from PostGIS with coordinates converted for Leaflet")

    # 4. Fetch Geofence Events
    events_res = s.get(f"{BASE_URL}/api/geofences/events.php")
    assert events_res.status_code == 200
    print(f"✔ Successfully queried geofence events endpoint")

    print("\n🎉 ALL POSTGIS GEOFENCING TESTS PASSED (100% GREEN)")

if __name__ == "__main__":
    test_geofencing()
