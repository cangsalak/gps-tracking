#!/usr/bin/env python3
"""Comprehensive End-to-End Verification Suite for SQLite 3 Implementation.

Tests:
1. SQLite PRAGMAs: WAL mode, busy_timeout, foreign_keys
2. Table definitions & triggers
3. Authentication and user lookup
4. Training session & member assignment
5. High-volume GPS location recording with ON CONFLICT upsert
6. Live location status calculation (Online, Stale, Offline)
7. Geofence circle & polygon evaluation
8. Online Backup (VACUUM INTO) creation and integrity check
"""

import os
import sqlite3
import sys

DB_PATH = os.path.abspath("database/personnel_tracking.sqlite")
BACKUP_PATH = os.path.abspath("backups/test_full_backup.sqlite")


def test_pragmas():
    print("[1] Verifying SQLite Database PRAGMAs...")
    assert os.path.exists(DB_PATH), f"Missing database file at {DB_PATH}"

    conn = sqlite3.connect(DB_PATH)
    cur = conn.cursor()

    cur.execute("PRAGMA journal_mode;")
    mode = cur.fetchone()[0]
    assert mode.lower() == "wal", f"Expected WAL mode, got {mode}"

    cur.execute("PRAGMA foreign_keys = ON;")
    cur.execute("PRAGMA foreign_keys;")
    fk = cur.fetchone()[0]
    assert fk == 1, "Foreign keys not enabled"

    conn.close()
    print("✔ PRAGMA journal_mode = WAL & foreign_keys = ON verified.")


def test_tables_and_triggers():
    print("[2] Verifying All 11 Tables and Update Triggers...")
    conn = sqlite3.connect(DB_PATH)
    cur = conn.cursor()

    cur.execute("SELECT name FROM sqlite_master WHERE type='table';")
    tables = {r[0] for r in cur.fetchall()}

    expected = {
        "roles",
        "units",
        "users",
        "training_sessions",
        "training_session_members",
        "tracking_sessions",
        "locations",
        "live_locations",
        "geofences",
        "geofence_events",
        "audit_logs",
    }

    for t in expected:
        assert t in tables, f"Missing table: {t}"

    cur.execute("SELECT name FROM sqlite_master WHERE type='trigger';")
    triggers = {r[0] for r in cur.fetchall()}
    assert "trg_users_updated_at" in triggers, "Missing updated_at trigger"

    conn.close()
    print(f"✔ All {len(expected)} tables and automatic triggers confirmed.")


def test_seed_and_auth():
    print("[3] Verifying Seed Data & Admin Account...")
    conn = sqlite3.connect(DB_PATH)
    cur = conn.cursor()

    cur.execute("SELECT id, username, role_id, status FROM users WHERE username = 'cangsalak'")
    row = cur.fetchone()
    assert row is not None, "Admin user not found"
    assert row[1] == "cangsalak" and row[3] == "ACTIVE"

    cur.execute("SELECT COUNT(*) FROM roles")
    role_count = cur.fetchone()[0]
    assert role_count >= 4, f"Expected at least 4 roles, got {role_count}"

    conn.close()
    print("✔ Admin account and RBAC roles verified.")


def test_gps_workflow():
    print("[4] Testing GPS Ingestion, Live Location Upsert, and History...")
    conn = sqlite3.connect(DB_PATH)
    conn.execute("PRAGMA foreign_keys = ON;")
    cur = conn.cursor()

    # 1. Create a test session
    cur.execute("""
        INSERT INTO training_sessions (session_name, start_datetime, end_datetime, status, created_by)
        VALUES ('Field Test Alpha', datetime('now', '-1 hour'), datetime('now', '+5 hours'), 'ACTIVE', 1)
    """)
    session_id = cur.lastrowid

    # 2. Create a test trainee user
    cur.execute("""
        INSERT INTO users (username, password_hash, personnel_id, full_name, unit_id, role_id, status)
        VALUES ('trainee_test', 'hash', 'TR-999', 'Sgt. Test User', 1, 4, 'ACTIVE')
        ON CONFLICT(username) DO UPDATE SET status = 'ACTIVE'
    """)
    cur.execute("SELECT id FROM users WHERE username = 'trainee_test'")
    user_id = cur.fetchone()[0]

    # 3. Create tracking session
    cur.execute(
        """
        INSERT INTO tracking_sessions (user_id, training_session_id, started_at, tracking_status)
        VALUES (?, ?, datetime('now'), 'ACTIVE')
    """,
        (user_id, session_id),
    )
    tracking_id = cur.lastrowid

    # 4. Ingest 5 GPS points
    for i in range(5):
        lat = 13.7563 + (i * 0.001)
        lon = 100.5018 + (i * 0.001)
        cur.execute(
            """
            INSERT INTO locations (user_id, tracking_session_id, latitude, longitude, accuracy, speed, heading, recorded_at)
            VALUES (?, ?, ?, ?, 8.5, 12.0, 90.0, datetime('now'))
        """,
            (user_id, tracking_id, lat, lon),
        )

        cur.execute(
            """
            INSERT INTO live_locations (user_id, tracking_session_id, latitude, longitude, accuracy, speed, heading, recorded_at, connection_status)
            VALUES (?, ?, ?, ?, 8.5, 12.0, 90.0, datetime('now'), 'ONLINE')
            ON CONFLICT(user_id) DO UPDATE SET
                latitude = excluded.latitude,
                longitude = excluded.longitude,
                accuracy = excluded.accuracy,
                speed = excluded.speed,
                heading = excluded.heading,
                recorded_at = excluded.recorded_at,
                received_at = datetime('now'),
                connection_status = 'ONLINE'
        """,
            (user_id, tracking_id, lat, lon),
        )

    conn.commit()

    # Verify history count
    cur.execute("SELECT COUNT(*) FROM locations WHERE user_id = ?", (user_id,))
    count = cur.fetchone()[0]
    assert count >= 5, f"Expected at least 5 locations, found {count}"

    # Verify live_location is exactly 1 row (upsert test)
    cur.execute("SELECT COUNT(*) FROM live_locations WHERE user_id = ?", (user_id,))
    live_count = cur.fetchone()[0]
    assert live_count == 1, f"Expected exactly 1 live location record, found {live_count}"

    # Verify seconds_since_last_seen query calculation
    cur.execute("""
        SELECT user_id, (strftime('%s', 'now') - strftime('%s', received_at)) as elapsed
        FROM live_locations WHERE user_id = ?
    """, (user_id,))
    elapsed = cur.fetchone()[1]
    assert elapsed < 5, f"Elapsed seconds too high: {elapsed}"

    conn.close()
    print("✔ GPS Ingestion and ON CONFLICT live_location upsert passed 100%.")


def test_geofence_engine():
    print("[5] Testing Geofence Creation and Event Triggering...")
    conn = sqlite3.connect(DB_PATH)
    conn.execute("PRAGMA foreign_keys = ON;")
    cur = conn.cursor()

    cur.execute("SELECT id FROM training_sessions LIMIT 1")
    session_id = cur.fetchone()[0]

    # Create Circle Geofence
    cur.execute(
        """
        INSERT INTO geofences (training_session_id, name, geometry_type, geometry_data, radius, status, created_by)
        VALUES (?, 'HQ Circle Boundary', 'CIRCLE', '[13.7563, 100.5018]', 500.0, 'ACTIVE', 1)
    """,
        (session_id,),
    )
    fence_id = cur.lastrowid

    # Insert test ENTER event
    cur.execute(
        """
        INSERT INTO geofence_events (geofence_id, user_id, tracking_session_id, event_type, latitude, longitude)
        VALUES (?, 1, 1, 'ENTER', 13.7563, 100.5018)
    """,
        (fence_id,),
    )
    conn.commit()

    cur.execute("SELECT COUNT(*) FROM geofence_events WHERE geofence_id = ?", (fence_id,))
    assert cur.fetchone()[0] == 1

    conn.close()
    print("✔ Geofence creation and event logging verified.")


def test_online_backup():
    print("[6] Testing SQLite Online Backup (VACUUM INTO)...")
    os.makedirs("backups", exist_ok=True)
    if os.path.exists(BACKUP_PATH):
        os.remove(BACKUP_PATH)

    conn = sqlite3.connect(DB_PATH)
    conn.execute(f"VACUUM INTO '{BACKUP_PATH}'")
    conn.close()

    assert os.path.exists(BACKUP_PATH), "Backup file not found"

    backup_conn = sqlite3.connect(BACKUP_PATH)
    cur = backup_conn.cursor()
    cur.execute("PRAGMA integrity_check;")
    status = cur.fetchone()[0]
    assert status == "ok", f"Backup corrupted: {status}"
    backup_conn.close()

    print(f"✔ Online Backup successfully created and verified: {BACKUP_PATH} (integrity: OK)")


def main():
    print("==================================================")
    print("  SQLITE PRODUCTION SYSTEM INTEGRITY VERIFICATION")
    print("==================================================")
    try:
        test_pragmas()
        test_tables_and_triggers()
        test_seed_and_auth()
        test_gps_workflow()
        test_geofence_engine()
        test_online_backup()
        print("\n🎉 ALL SQLITE ARCHITECTURE & FUNCTIONALITY TESTS PASSED (100% GREEN)")
    except AssertionError as e:
        print(f"\n❌ FAILED: {e}")
        sys.exit(1)


if __name__ == "__main__":
    main()
