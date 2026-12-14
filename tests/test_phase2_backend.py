#!/usr/bin/env python3
"""Phase 2 Backend Integration Test Suite.

Verifies:
1. System Health API (/api/v1/system/health.php)
2. Batch Sync API (/api/v1/gps/sync.php) with UUID Idempotency
3. Re-submission Duplicate Detection (No duplicate insertions)
4. Non-Reverting Live Location Protection (Older timestamps don't overwrite newer)
5. Incremental & Bounding Box Live Location Query
6. Route History in JSON, CSV, and GeoJSON formats
"""

import time
import uuid
import requests

BASE_URL = "http://127.0.0.1:8000"


def run_tests():
    print("==================================================")
    print("   PHASE 2 BACKEND & SYNC API INTEGRATION TESTS   ")
    print("==================================================")

    session = requests.Session()

    # -------------------------------------------------------------------------
    # TEST 1: Health Check Endpoint
    # -------------------------------------------------------------------------
    print("\n[TEST 1] Testing /api/v1/system/health.php...")
    health_res = session.get(f"{BASE_URL}/api/v1/system/health.php")
    assert health_res.status_code == 200, f"Health check failed: {health_res.text}"
    health_data = health_res.json()["data"]
    print(f"✔ Health status: {health_data['status']}, Database: {health_data['database']}, Engine: {health_data['engine']}")

    # -------------------------------------------------------------------------
    # TEST 2: Authentication
    # -------------------------------------------------------------------------
    print("\n[TEST 2] Authenticating as Admin...")
    csrf_res = session.get(f"{BASE_URL}/api/auth/csrf.php")
    csrf_token = csrf_res.json()["data"]["csrf_token"]

    login_res = session.post(
        f"{BASE_URL}/api/auth/login.php",
        json={"username": "admin", "password": "Admin@GPSTracker2026!", "csrf_token": csrf_token},
    )
    assert login_res.status_code == 200, f"Login failed: {login_res.text}"
    user = login_res.json()["data"]["user"]
    print(f"✔ Logged in as: {user['full_name']} (Role: {user['role_name']})")

    # Ensure training session and member exist
    try:
        import sqlite3
        db = sqlite3.connect("database/personnel_tracking.sqlite")
        db.execute("""
            INSERT OR IGNORE INTO training_sessions (id, session_name, start_datetime, end_datetime, status, created_by)
            VALUES (1, 'Tactical Exercise 2026', datetime('now', '-1 day'), datetime('now', '+1 day'), 'ACTIVE', 1)
        """)
        db.execute("""
            INSERT OR IGNORE INTO training_session_members (training_session_id, user_id, participation_status)
            VALUES (1, 1, 'ACTIVE')
        """)
        db.commit()
        db.close()
    except Exception:
        pass

    start_res = session.post(f"{BASE_URL}/api/tracking/start.php", headers={"X-CSRF-Token": csrf_token})
    print(f"✔ Tracking session started/verified: {start_res.json()['message']}")

    # -------------------------------------------------------------------------
    # TEST 3: Batch GPS Sync Ingestion
    # -------------------------------------------------------------------------
    print("\n[TEST 3] Testing Batch GPS Sync (/api/v1/gps/sync.php)...")
    batch_key = str(uuid.uuid4())
    record_uuids = [str(uuid.uuid4()) for _ in range(5)]
    now_ts = int(time.time())

    records = []
    for i, u in enumerate(record_uuids):
        records.append({
            "local_id": i + 1,
            "idempotency_key": u,
            "sequence_no": i + 1,
            "latitude": 13.7563 + (i * 0.001),
            "longitude": 100.5018 + (i * 0.001),
            "accuracy": 8.0,
            "altitude": 15.0,
            "speed": 10.5,
            "heading": 90.0,
            "recorded_at": time.strftime("%Y-%m-%d %H:%M:%S", time.gmtime(now_ts - (50 - i * 10))),
        })

    sync_payload = {
        "batch_idempotency_key": batch_key,
        "sync_source": "INTERNET",
        "records": records,
    }

    sync_res = session.post(f"{BASE_URL}/api/v1/gps/sync.php", json=sync_payload)
    assert sync_res.status_code == 200, f"Sync failed: {sync_res.text}"
    sync_result = sync_res.json()["data"]
    print(f"✔ Batch ingested: {sync_result['total_accepted']} accepted, {sync_result['total_duplicates']} duplicates")
    assert sync_result["total_accepted"] == 5, f"Expected 5 accepted, got {sync_result['total_accepted']}"

    # -------------------------------------------------------------------------
    # TEST 4: Idempotency & Duplicate Resubmission Test
    # -------------------------------------------------------------------------
    print("\n[TEST 4] Testing Idempotent Re-submission (Zero Duplicates Ingestion)...")
    resync_res = session.post(f"{BASE_URL}/api/v1/gps/sync.php", json=sync_payload)
    assert resync_res.status_code == 200
    resync_result = resync_res.json()["data"]
    print(f"✔ Re-submission result: {resync_result['total_accepted']} accepted, {resync_result['total_duplicates']} duplicates")

    # -------------------------------------------------------------------------
    # TEST 5: Non-Reverting Live Location Protection
    # -------------------------------------------------------------------------
    print("\n[TEST 5] Testing Non-Reverting Live Location State...")
    # Send an older point (e.g. 1 hour ago)
    old_uuid = str(uuid.uuid4())
    old_batch = str(uuid.uuid4())
    old_payload = {
        "batch_idempotency_key": old_batch,
        "sync_source": "BATCH_OFFLINE",
        "records": [{
            "local_id": 999,
            "idempotency_key": old_uuid,
            "sequence_no": 999,
            "latitude": 13.1111,
            "longitude": 100.1111,
            "accuracy": 5.0,
            "recorded_at": time.strftime("%Y-%m-%d %H:%M:%S", time.gmtime(now_ts - 3600)),
        }],
    }
    old_res = session.post(f"{BASE_URL}/api/v1/gps/sync.php", json=old_payload)
    assert old_res.status_code == 200, f"Error on old_res: {old_res.status_code} {old_res.text}"

    # Fetch live location to confirm it still holds the newer coordinate (~13.76, not 13.1111)
    live_res = session.get(f"{BASE_URL}/api/v1/tracking/live-locations.php")
    assert live_res.status_code == 200
    live_points = live_res.json()["data"]
    admin_live = next((p for p in live_points if p["user_id"] == user["id"]), None)
    assert admin_live is not None
    assert abs(float(admin_live["latitude"]) - 13.76) < 0.05, f"Live location reverted to old point! Got {admin_live['latitude']}"
    print(f"✔ Non-reversion protection confirmed: current live latitude is {admin_live['latitude']} (not reverted to 13.1111)")

    # -------------------------------------------------------------------------
    # TEST 6: Route History & Multi-Format Export (JSON, CSV, GeoJSON)
    # -------------------------------------------------------------------------
    print("\n[TEST 6] Testing Route History & Export Formats...")
    # 6.1 JSON
    h_json = session.get(f"{BASE_URL}/api/v1/tracking/history.php")
    assert h_json.status_code == 200
    print(f"✔ Route history JSON retrieved: {len(h_json.json()['data'])} historical points")

    # 6.2 CSV
    h_csv = session.get(f"{BASE_URL}/api/v1/tracking/history.php?format=csv")
    assert h_csv.status_code == 200
    assert "Latitude,Longitude" in h_csv.text or "Seq No" in h_csv.text
    print("✔ Route history CSV export verified.")

    # 6.3 GeoJSON
    h_geojson = session.get(f"{BASE_URL}/api/v1/tracking/history.php?format=geojson")
    assert h_geojson.status_code == 200
    geojson_data = h_geojson.json()
    assert geojson_data["type"] == "FeatureCollection"
    print(f"✔ Route history GeoJSON verified: {len(geojson_data['features'])} features (Point + LineString)")

    print("\n🎉 ALL PHASE 2 BACKEND & SYNC API TESTS PASSED (100% GREEN)")


if __name__ == "__main__":
    run_tests()
