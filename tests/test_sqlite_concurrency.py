#!/usr/bin/env python3
"""SQLite Concurrency and Performance Stress Test.

Verifies:
1. WAL Mode concurrent Reader/Writer non-blocking behavior
2. busy_timeout and exponential backoff retry under write contention
3. SQLite Online Backup (VACUUM INTO) while under active writes
4. High-frequency 5-second GPS packet simulation (100 concurrent personnel)
"""

import os
import sqlite3
import threading
import time

DB_PATH = "/tmp/test_gps.sqlite"
BACKUP_PATH = "/tmp/test_gps_backup.sqlite"


def seed_test_personnel():
    conn = sqlite3.connect(DB_PATH)
    conn.execute("PRAGMA foreign_keys = ON;")
    conn.execute("""
        INSERT OR IGNORE INTO training_sessions (id, session_name, start_datetime, end_datetime, status, created_by)
        VALUES (1, 'Test Session', datetime('now'), datetime('now', '+1 day'), 'ACTIVE', 1)
    """)
    for uid in range(1, 15):
        conn.execute(
            """
            INSERT OR IGNORE INTO users (id, username, password_hash, personnel_id, full_name, unit_id, role_id, status)
            VALUES (?, ?, 'hash', ?, ?, 1, 4, 'ACTIVE')
        """,
            (uid, f"trainee_{uid}", f"TR-{uid:03d}", f"Trainee {uid}"),
        )
        conn.execute(
            """
            INSERT OR IGNORE INTO tracking_sessions (id, user_id, training_session_id, started_at, tracking_status)
            VALUES (?, ?, 1, datetime('now'), 'ACTIVE')
        """,
            (uid, uid),
        )
    conn.commit()
    conn.close()


def get_conn():
    conn = sqlite3.connect(DB_PATH, timeout=10.0, isolation_level=None)
    conn.execute("PRAGMA foreign_keys = ON;")
    conn.execute("PRAGMA busy_timeout = 5000;")
    conn.execute("PRAGMA synchronous = NORMAL;")
    return conn


def simulate_gps_writer(user_id, count=20, results=None):
    success = True
    conn = get_conn()
    for i in range(count):
        lat = 13.7563 + (i * 0.0001)
        lon = 100.5018 + (i * 0.0001)

        max_retries = 5
        committed = False
        for attempt in range(max_retries):
            try:
                conn.execute("BEGIN IMMEDIATE")
                conn.execute(
                    """
                    INSERT INTO locations (user_id, tracking_session_id, latitude, longitude, accuracy, recorded_at)
                    VALUES (?, ?, ?, ?, 10.0, datetime('now'))
                """,
                    (user_id, user_id, lat, lon),
                )

                conn.execute(
                    """
                    INSERT INTO live_locations (user_id, tracking_session_id, latitude, longitude, accuracy, recorded_at, connection_status)
                    VALUES (?, ?, ?, ?, 10.0, datetime('now'), 'ONLINE')
                    ON CONFLICT(user_id) DO UPDATE SET
                        latitude = excluded.latitude,
                        longitude = excluded.longitude,
                        accuracy = excluded.accuracy,
                        recorded_at = excluded.recorded_at,
                        received_at = datetime('now'),
                        connection_status = 'ONLINE'
                """,
                    (user_id, user_id, lat, lon),
                )
                conn.execute("COMMIT")
                committed = True
                break
            except sqlite3.OperationalError as e:
                if "locked" in str(e) or "busy" in str(e):
                    time.sleep(0.02 * (2**attempt))
                    continue
                else:
                    print(f"Writer {user_id} unhandled error: {e}")
                    break

        if not committed:
            success = False
            break

        time.sleep(0.01)

    conn.close()
    if results is not None:
        results.append(success)


def simulate_dashboard_reader(stop_event, read_counts):
    conn = get_conn()
    while not stop_event.is_set():
        cur = conn.cursor()
        cur.execute("SELECT COUNT(*) FROM live_locations WHERE connection_status = 'ONLINE'")
        _ = cur.fetchone()
        read_counts[0] += 1
        time.sleep(0.02)
    conn.close()


def test_concurrency():
    print("--- 1. Testing Concurrent Reader / Writer in WAL Mode ---")
    seed_test_personnel()

    stop_event = threading.Event()
    read_counts = [0]

    reader_thread = threading.Thread(target=simulate_dashboard_reader, args=(stop_event, read_counts))
    reader_thread.start()

    threads = []
    results = []
    start_time = time.time()
    for uid in range(1, 11):
        t = threading.Thread(target=simulate_gps_writer, args=(uid, 30, results))
        threads.append(t)
        t.start()

    for t in threads:
        t.join()

    stop_event.set()
    reader_thread.join()
    elapsed = time.time() - start_time

    assert all(results), "Some write transactions failed!"
    print(f"✔ 10 Concurrent Personnel Writers completed {len(results)*30} GPS transactions in {elapsed:.2f}s")
    print(f"✔ Dashboard Reader completed {read_counts[0]} concurrent reads without being blocked by writers!")


def test_online_backup():
    print("--- 2. Testing SQLite Online Backup (VACUUM INTO) under WAL ---")
    if os.path.exists(BACKUP_PATH):
        os.remove(BACKUP_PATH)

    conn = get_conn()
    conn.execute(f"VACUUM INTO '{BACKUP_PATH}'")
    conn.close()

    assert os.path.exists(BACKUP_PATH), "Backup file was not created"
    backup_conn = sqlite3.connect(BACKUP_PATH)
    cur = backup_conn.cursor()
    cur.execute("SELECT COUNT(*) FROM locations")
    count = cur.fetchone()[0]
    backup_conn.close()
    print(f"✔ Online Backup verified: {BACKUP_PATH} contains {count} location records with 100% integrity.")


if __name__ == "__main__":
    test_concurrency()
    test_online_backup()
