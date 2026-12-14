#!/usr/bin/env python3
"""
High-Concurrency & Ingestion Load Test for Personnel GPS Tracking System.
Simulates 200 concurrent trainees transmitting GPS telemetry to PostgreSQL + PostGIS backend.
"""

import concurrent.futures
import math
import random
import time
import uuid
import requests

BASE_URL = "http://localhost:8000"
NUM_TRAINEES = 200
CONCURRENCY = 40  # 40 workers concurrent thread pool

def login_user(username, password="Admin@GPSTracker2026!"):
    session = requests.Session()
    csrf = session.get(f"{BASE_URL}/api/auth/csrf.php").json()["data"]["csrf_token"]
    res = session.post(
        f"{BASE_URL}/api/auth/login.php",
        json={"username": username, "password": password, "csrf_token": csrf}
    )
    if res.status_code == 200:
        return session, csrf, res.json()["data"]["user"]
    return None, None, None

def send_gps_telemetry(session, user_id, seq_no, lat, lon):
    start = time.time()
    batch_key = str(uuid.uuid4())
    record_uuid = str(uuid.uuid4())
    now_str = time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime())

    payload = {
        "batch_idempotency_key": batch_key,
        "sync_source": "INTERNET",
        "records": [{
            "local_id": seq_no,
            "idempotency_key": record_uuid,
            "sequence_no": seq_no,
            "latitude": lat,
            "longitude": lon,
            "accuracy": random.uniform(3.0, 12.0),
            "altitude": random.uniform(15.0, 45.0),
            "speed": random.uniform(0.0, 8.5),
            "heading": random.uniform(0.0, 360.0),
            "recorded_at": now_str,
        }]
    }

    try:
        r = session.post(f"{BASE_URL}/api/v1/gps/sync.php", json=payload, timeout=10)
        elapsed_ms = (time.time() - start) * 1000
        return r.status_code == 200, elapsed_ms, r.status_code
    except Exception as e:
        elapsed_ms = (time.time() - start) * 1000
        return False, elapsed_ms, str(e)

def run_load_test():
    print("=" * 60)
    print(f"   200-PERSONNEL LIVE GPS CONCURRENCY LOAD TEST   ")
    print("=" * 60)

    # 1. Login all 200 trainees in parallel
    print(f"\n[PHASE 1] Authenticating {NUM_TRAINEES} trainees...")
    trainee_sessions = []
    
    def auth_worker(i):
        uname = f"trainee_{str(i).zfill(3)}"
        s, csrf, u = login_user(uname)
        return i, s, csrf, u

    t0 = time.time()
    with concurrent.futures.ThreadPoolExecutor(max_workers=CONCURRENCY) as executor:
        futures = [executor.submit(auth_worker, i) for i in range(2, NUM_TRAINEES + 2)]
        for f in concurrent.futures.as_completed(futures):
            i, s, csrf, u = f.result()
            if s and u:
                trainee_sessions.append((s, u["id"]))

    auth_time = time.time() - t0
    print(f"✔ Successfully authenticated {len(trainee_sessions)} trainees in {auth_time:.2f}s")
    assert len(trainee_sessions) == NUM_TRAINEES, f"Expected {NUM_TRAINEES} sessions, got {len(trainee_sessions)}"

    # 2. Simulate Concurrent Real-Time GPS Wave (40 req/sec target)
    print(f"\n[PHASE 2] Simulating Concurrent Real-Time Transmissions (200 GPS points)...")
    base_lat = 13.7563
    base_lon = 100.5018

    latencies = []
    successes = 0

    t_start = time.time()
    with concurrent.futures.ThreadPoolExecutor(max_workers=CONCURRENCY) as executor:
        futures = []
        for idx, (sess, uid) in enumerate(trainee_sessions):
            # Trainees deployed in a grid radius
            angle = (idx / NUM_TRAINEES) * 2 * math.pi
            r_deg = (idx % 20) * 0.001
            p_lat = base_lat + r_deg * math.cos(angle)
            p_lon = base_lon + r_deg * math.sin(angle)
            futures.append(executor.submit(send_gps_telemetry, sess, uid, 1, p_lat, p_lon))

        for f in concurrent.futures.as_completed(futures):
            ok, lat_ms, status = f.result()
            latencies.append(lat_ms)
            if ok:
                successes += 1

    total_time = time.time() - t_start
    throughput = successes / total_time
    latencies.sort()
    p50 = latencies[int(len(latencies) * 0.50)]
    p95 = latencies[int(len(latencies) * 0.95)]
    p99 = latencies[int(len(latencies) * 0.99)]

    print(f"✔ Completed {successes}/{NUM_TRAINEES} transmissions (Success rate: {(successes/NUM_TRAINEES)*100:.1f}%)")
    print(f"  - Total Elapsed: {total_time:.2f}s")
    print(f"  - Effective Ingestion Rate: {throughput:.1f} records/second")
    print(f"  - Latency p50: {p50:.1f} ms | p95: {p95:.1f} ms | p99: {p99:.1f} ms")
    assert successes == NUM_TRAINEES, f"Failed transmissions detected: {NUM_TRAINEES - successes}"

    # 3. Simulate Burst Offline Queue Sync (200 trainees * 5 queued points = 1,000 points)
    print(f"\n[PHASE 3] Simulating Burst Sync Recovery (1,000 Offline Points)...")
    def burst_worker(item):
        sess, uid = item
        batch_key = str(uuid.uuid4())
        recs = []
        for sq in range(2, 7):
            recs.append({
                "local_id": sq,
                "idempotency_key": str(uuid.uuid4()),
                "sequence_no": sq,
                "latitude": base_lat + random.uniform(-0.01, 0.01),
                "longitude": base_lon + random.uniform(-0.01, 0.01),
                "accuracy": 5.0,
                "recorded_at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()),
            })
        payload = {
            "batch_idempotency_key": batch_key,
            "sync_source": "BATCH_OFFLINE",
            "records": recs
        }
        t0 = time.time()
        r = sess.post(f"{BASE_URL}/api/v1/gps/sync.php", json=payload, timeout=15)
        return r.status_code == 200, (time.time() - t0) * 1000

    burst_latencies = []
    burst_success = 0
    t_burst_start = time.time()
    with concurrent.futures.ThreadPoolExecutor(max_workers=CONCURRENCY) as executor:
        futures = [executor.submit(burst_worker, item) for item in trainee_sessions]
        for f in concurrent.futures.as_completed(futures):
            ok, ms = f.result()
            burst_latencies.append(ms)
            if ok:
                burst_success += 1

    t_burst_total = time.time() - t_burst_start
    total_points = burst_success * 5
    burst_throughput = total_points / t_burst_total
    print(f"✔ Ingested {total_points} burst points across {burst_success} sessions in {t_burst_total:.2f}s")
    print(f"  - Burst Ingestion Throughput: {burst_throughput:.1f} points/second")

    # 4. Verify Live Dashboard Performance with 200 Active Trainees
    print(f"\n[PHASE 4] Verifying Live Dashboard Polling API with 200 Personnel...")
    admin_sess, _, _ = login_user("admin")
    t_dash_start = time.time()
    dash_res = admin_sess.get(f"{BASE_URL}/api/v1/tracking/live-locations.php")
    dash_ms = (time.time() - t_dash_start) * 1000

    assert dash_res.status_code == 200
    live_data = dash_res.json()["data"]
    print(f"✔ Live dashboard retrieved {len(live_data)} active personnel records in {dash_ms:.1f} ms")
    assert len(live_data) >= NUM_TRAINEES, f"Expected at least {NUM_TRAINEES} live personnel, got {len(live_data)}"

    online_count = sum(1 for p in live_data if p["computed_status"] in ["ONLINE", "LIVE"])
    print(f"  - Trainees with ONLINE/LIVE status: {online_count}/{len(live_data)}")

    print("\n" + "=" * 60)
    print("🎉 ALL 200-PERSONNEL CONCURRENCY & INGESTION TESTS PASSED (100% GREEN)")
    print("=" * 60)

if __name__ == "__main__":
    run_load_test()
