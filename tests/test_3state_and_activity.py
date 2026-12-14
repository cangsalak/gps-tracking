import json
import unittest
import os
import urllib.request
import urllib.error
import http.cookiejar
import uuid
import concurrent.futures
import subprocess
from pathlib import Path
from datetime import datetime, timedelta, timezone
from urllib.parse import urlencode

BASE_URL = os.environ.get("GPS_TEST_BASE_URL", "http://127.0.0.1:8000")


class ApiClient:
    def __init__(self):
        self.cj = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.cj))
        self.csrf = ""

    def request(self, method, path, data=None):
        url = f"{BASE_URL}{path}"
        body = json.dumps(data).encode("utf-8") if data is not None else None
        headers = {"Content-Type": "application/json"}
        if self.csrf:
            headers["X-CSRF-Token"] = self.csrf
        req = urllib.request.Request(url, data=body, headers=headers, method=method)
        try:
            with self.opener.open(req, timeout=10) as resp:
                raw = resp.read().decode("utf-8")
                try:
                    return resp.status, json.loads(raw)
                except json.JSONDecodeError:
                    return resp.status, raw
        except urllib.error.HTTPError as e:
            raw = e.read().decode("utf-8")
            e.close()
            try:
                return e.code, json.loads(raw)
            except json.JSONDecodeError:
                return e.code, raw

    def login(self, username, password):
        # fetch csrf first
        status, res = self.request("GET", "/api/auth/csrf.php")
        if status == 200 and isinstance(res, dict):
            self.csrf = (res.get("data") or {}).get("csrf_token", "")
        status, res = self.request("POST", "/api/auth/login.php", {
            "username": username,
            "password": password,
            "csrf_token": self.csrf
        })
        if status == 200 and isinstance(res, dict):
            new_csrf = (res.get("data") or {}).get("csrf_token")
            if new_csrf:
                self.csrf = new_csrf
        return status, res


class TestThreeStateAndActivity(unittest.TestCase):
    def test_01_system_config_and_bs5_pages(self):
        admin = ApiClient()
        st, _ = admin.login("cangsalak", "Admin@GPSTracker2026!")
        self.assertEqual(st, 200)

        # Runtime config endpoint
        st, cfg = admin.request("GET", "/api/v1/system/config.php")
        self.assertEqual(st, 200)
        self.assertTrue(cfg["success"])
        self.assertIn("gps_tracking_interval_seconds", cfg["data"])
        self.assertIn("heartbeat_interval_seconds", cfg["data"])
        self.assertIn("online_timeout_seconds", cfg["data"])

        # Check all Bootstrap 5 pages return HTTP 200 and include bootstrap.min.css
        for page in ["/dashboard.php", "/history.php", "/geofence.php", "/tracker.php", "/admin/index.php"]:
            req = urllib.request.Request(f"{BASE_URL}{page}")
            with admin.opener.open(req, timeout=10) as resp:
                html = resp.read().decode("utf-8")
                self.assertEqual(resp.status, 200, f"{page} failed")
                self.assertTrue(
                    "bootstrap.min.css" in html or "sb-admin/styles.css" in html,
                    f"{page} missing Bootstrap/SB-Admin stylesheet",
                )

    def test_02_three_state_lifecycle_online_logout_and_activity_log(self):
        admin = ApiClient()
        st, _ = admin.login("cangsalak", "Admin@GPSTracker2026!")
        self.assertEqual(st, 200)

        suffix = str(uuid.uuid4())[:6]
        # Setup temp session + temp user
        st, s_res = admin.request("POST", "/api/v1/admin/sessions.php", {
            "action": "create",
            "session_name": f"Temp 3State {suffix}",
            "prefix_code": "TST-",
            "secret_code": f"S3{suffix}",
            "start_datetime": "2026-11-26T00:00:00Z",
            "end_datetime": "2026-12-30T00:00:00Z",
            "status": "ACTIVE"
        })
        self.assertEqual(st, 201)
        temp_sid = s_res["data"]["id"]

        st, u_res = admin.request("POST", "/api/v1/admin/users.php", {
            "action": "create",
            "username": f"t3_{suffix}",
            "password": "TempPass@2026!",
            "full_name": f"Test 3State {suffix}",
            "personnel_id": f"TST-{suffix}",
            "rank": "พลฯ",
            "unit_id": 1,
            "role_id": 6
        })
        self.assertEqual(st, 201)
        trainee_id = u_res["data"]["id"]
        admin.request("POST", "/api/v1/admin/sessions.php", {
            "action": "bulk_assign",
            "id": temp_sid,
            "user_ids": [trainee_id]
        })

        # 1. Login as temp trainee
        trainee = ApiClient()
        st, login_res = trainee.login(f"t3_{suffix}", "TempPass@2026!")
        self.assertEqual(st, 200)

        # 2. Start tracking
        st, _ = trainee.request("POST", "/api/tracking/start.php", {})
        self.assertEqual(st, 200)

        st, tracker_html = trainee.request("GET", "/tracker.php")
        self.assertEqual(st, 200)
        self.assertIn(f"Temp 3State {suffix}", tracker_html)
        self.assertNotIn("การฝึกยุทธวิธีร่วม 2026", tracker_html)
        self.assertIn("window.GPS_HAS_ACTIVE_TRAINING_SESSION = true;", tracker_html)

        # 3. Sync a real GPS record
        now_iso = datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
        st, _ = trainee.request("POST", "/api/v1/gps/sync.php", {
            "batch_idempotency_key": str(uuid.uuid4()),
            "sync_source": "INTERNET",
            "records": [{
                "idempotency_key": str(uuid.uuid4()),
                "sequence_no": 1,
                "latitude": 13.7563,
                "longitude": 100.5018,
                "accuracy": 8.5,
                "speed": 1.2,
                "heading": 90.0,
                "recorded_at": now_iso,
            }]
        })
        self.assertEqual(st, 200)

        # 4. Send Heartbeat
        st, hb_res = trainee.request("POST", "/api/tracking/heartbeat.php", {"connection_status": "ONLINE"})
        self.assertEqual(st, 200)
        self.assertTrue(hb_res["data"]["heartbeat_recorded"])

        # 5. Trainee dashboard and live map are limited to the assigned unit and fields
        st, dashboard_res = trainee.request("GET", "/dashboard.php")
        self.assertEqual(st, 200)
        self.assertIn('data-view-mode="limited"', dashboard_res)
        self.assertNotIn('id="activityLogModal"', dashboard_res)

        st, limited_live_res = trainee.request(
            "GET",
            "/api/v1/tracking/live-locations.php?unit_id=999999"
        )
        self.assertEqual(st, 200, f"limited live-locations failed: {limited_live_res}")
        self.assertEqual(limited_live_res["data"]["view_mode"], "limited")
        self.assertIsNone(limited_live_res["data"]["summary"])
        limited_record = next(
            (p for p in limited_live_res["data"]["personnel"] if int(p["user_id"]) == int(trainee_id)),
            None
        )
        self.assertIsNotNone(limited_record, "client-supplied unit_id must not hide the assigned unit")
        self.assertIn("address", limited_record)
        self.assertIn("phone", limited_record)
        for restricted_field in (
            "personnel_id", "unit_id", "computed_status", "speed", "accuracy",
            "heartbeat_at", "logout_at", "tracking_session_id"
        ):
            self.assertNotIn(restricted_field, limited_record)

        # 6. Admin checks live-locations -> temp trainee must be ONLINE
        st, live_res = admin.request("GET", "/api/v1/tracking/live-locations.php")
        self.assertEqual(st, 200)
        personnel = live_res["data"]["personnel"]
        t_rec = next((p for p in personnel if int(p["user_id"]) == int(trainee_id)), None)
        self.assertIsNotNone(t_rec, "temp trainee must appear in live-locations")
        self.assertEqual(t_rec["computed_status"], "ONLINE")

        # 7. Trainee logs out -> must become LOGOUT
        st, _ = trainee.request("POST", "/api/auth/logout.php", {"reason": "TEST_LOGOUT"})
        self.assertEqual(st, 200)

        st, live_res2 = admin.request("GET", "/api/v1/tracking/live-locations.php")
        self.assertEqual(st, 200)
        t_rec2 = next((p for p in live_res2["data"]["personnel"] if int(p["user_id"]) == int(trainee_id)), None)
        self.assertIsNotNone(t_rec2, "logged-out trainee must still appear with LOGOUT status")
        self.assertEqual(t_rec2["computed_status"], "LOGOUT")

        # 8. Admin checks Activity Logs for temp trainee
        st, act_res = admin.request("GET", f"/api/v1/personnel/activity-logs.php?user_id={trainee_id}")
        self.assertEqual(st, 200)
        event_types = [row["event_type"] for row in act_res["data"]["logs"]]
        self.assertIn("LOGIN", event_types)
        self.assertIn("GPS_STARTED", event_types)
        self.assertIn("LOGOUT", event_types)

        # Cleanup temp user & session
        admin.request("POST", "/api/v1/admin/users.php", {"action": "delete", "id": trainee_id})
        admin.request("POST", "/api/v1/admin/sessions.php", {"action": "delete", "id": temp_sid})

    def test_03_unauthenticated_cannot_access_activity_logs_or_live_map(self):
        anon = ApiClient()

        st1, _ = anon.request("GET", "/api/v1/personnel/activity-logs.php?user_id=2")
        self.assertEqual(st1, 401)

        st2, _ = anon.request("GET", "/api/v1/tracking/live-locations.php")
        self.assertEqual(st2, 401)

        st3, _ = anon.request("POST", "/api/tracking/heartbeat.php", {"connection_status": "ONLINE"})
        self.assertEqual(st3, 401)

    def test_04_navbar_search_and_admin_delete_crud(self):
        admin = ApiClient()
        st, _ = admin.login("cangsalak", "Admin@GPSTracker2026!")
        self.assertEqual(st, 200)

        # 1. Navbar global personnel search (search admin which always exists)
        st, search_res = admin.request("GET", "/api/v1/personnel/search.php?q=admin")
        self.assertEqual(st, 200)
        self.assertTrue(search_res["success"])
        self.assertGreaterEqual(len(search_res["data"]), 1)

        # 2. Create temp user -> Delete temp user
        unique_suffix = str(uuid.uuid4())[:6]
        st, create_u = admin.request("POST", "/api/v1/admin/users.php", {
            "action": "create",
            "username": f"deltest_{unique_suffix}",
            "password": "TempPass@2026!",
            "full_name": f"Temp Delete {unique_suffix}",
            "personnel_id": f"DEL-{unique_suffix}",
            "rank": "พลทหาร",
            "unit_id": 1,
            "role_id": 6
        })
        self.assertEqual(st, 201, f"create user failed: {create_u}")
        new_uid = create_u["data"]["id"]

        st, del_u = admin.request("POST", "/api/v1/admin/users.php", {
            "action": "delete",
            "id": new_uid
        })
        self.assertEqual(st, 200)

        # 3. Create temp session -> Update -> Delete
        st, create_s = admin.request("POST", "/api/v1/admin/sessions.php", {
            "action": "create",
            "session_name": f"Temp Session {unique_suffix}",
            "start_datetime": "2026-11-26T00:00:00Z",
            "end_datetime": "2026-11-27T00:00:00Z",
            "status": "ACTIVE"
        })
        self.assertEqual(st, 201)
        new_sid = create_s["data"]["id"]

        st, upd_s = admin.request("POST", "/api/v1/admin/sessions.php", {
            "action": "update",
            "id": new_sid,
            "session_name": f"Updated Session {unique_suffix}"
        })
        self.assertEqual(st, 200)

        st, del_s = admin.request("POST", "/api/v1/admin/sessions.php", {
            "action": "delete",
            "id": new_sid
        })
        self.assertEqual(st, 200)

    def test_05_geofence_create_list_delete_circle_and_polygon(self):
        admin = ApiClient()
        st, _ = admin.login("cangsalak", "Admin@GPSTracker2026!")
        self.assertEqual(st, 200)

        suffix = str(uuid.uuid4())[:6]
        st, s_res = admin.request("POST", "/api/v1/admin/sessions.php", {
            "action": "create",
            "session_name": f"Temp Geo {suffix}",
            "start_datetime": "2026-11-26T00:00:00Z",
            "end_datetime": "2026-12-30T00:00:00Z",
            "status": "ACTIVE"
        })
        self.assertEqual(st, 201)
        temp_sid = s_res["data"]["id"]

        # Create Circle Geofence
        st, c_res = admin.request("POST", "/api/geofences/create.php", {
            "training_session_id": temp_sid,
            "name": "Test Circle Zone",
            "geometry_type": "CIRCLE",
            "geometry_data": [13.7563, 100.5018],
            "radius": 500,
            "csrf_token": admin.csrf
        })
        self.assertEqual(st, 201, f"circle create failed: {c_res}")
        circle_id = c_res["data"]["id"]

        # Create Polygon Geofence
        st, p_res = admin.request("POST", "/api/geofences/create.php", {
            "training_session_id": temp_sid,
            "name": "Test Polygon Zone",
            "geometry_type": "POLYGON",
            "geometry_data": [[13.75, 100.50], [13.76, 100.50], [13.76, 100.51], [13.75, 100.51]],
            "csrf_token": admin.csrf
        })
        self.assertEqual(st, 201, f"polygon create failed: {p_res}")
        poly_id = p_res["data"]["id"]

        # List Geofences
        st, l_res = admin.request("GET", f"/api/geofences/list.php?session_id={temp_sid}")
        self.assertEqual(st, 200)
        ids = [int(g["id"]) for g in l_res["data"]]
        self.assertIn(int(circle_id), ids)
        self.assertIn(int(poly_id), ids)

        # Delete both test geofences & temp session
        for gid in (circle_id, poly_id):
            st, d_res = admin.request("POST", "/api/geofences/delete.php", {
                "id": gid,
                "csrf_token": admin.csrf
            })
            self.assertEqual(st, 200, f"delete geofence {gid} failed: {d_res}")
        admin.request("POST", "/api/v1/admin/sessions.php", {"action": "delete", "id": temp_sid})

    def test_06_geofence_transition_is_recorded_once_per_crossing(self):
        admin = ApiClient()
        st, _ = admin.login("cangsalak", "Admin@GPSTracker2026!")
        self.assertEqual(st, 200)

        suffix = str(uuid.uuid4())[:6]
        temp_sid = None
        trainee_id = None
        geofence_id = None
        alert_rule_id = None
        trainee_clients = []

        try:
            st, session_res = admin.request("POST", "/api/v1/admin/sessions.php", {
                "action": "create",
                "session_name": f"Temp Geofence Idempotency {suffix}",
                "start_datetime": "2026-11-26T00:00:00Z",
                "end_datetime": "2026-12-30T00:00:00Z",
                "status": "ACTIVE"
            })
            self.assertEqual(st, 201, f"create session failed: {session_res}")
            temp_sid = session_res["data"]["id"]

            st, user_res = admin.request("POST", "/api/v1/admin/users.php", {
                "action": "create",
                "username": f"gf_{suffix}",
                "password": "TempPass@2026!",
                "full_name": f"Geofence Test {suffix}",
                "personnel_id": f"GF-{suffix}",
                "rank": "พลทหาร",
                "unit_id": 1,
                "role_id": 6
            })
            self.assertEqual(st, 201, f"create user failed: {user_res}")
            trainee_id = user_res["data"]["id"]

            st, assign_res = admin.request("POST", "/api/v1/admin/sessions.php", {
                "action": "bulk_assign",
                "id": temp_sid,
                "user_ids": [trainee_id]
            })
            self.assertEqual(st, 200, f"assign user failed: {assign_res}")

            st, fence_res = admin.request("POST", "/api/geofences/create.php", {
                "training_session_id": temp_sid,
                "name": f"Idempotency Zone {suffix}",
                "geometry_type": "CIRCLE",
                "geometry_data": [13.7563, 100.5018],
                "radius": 100,
                "csrf_token": admin.csrf
            })
            self.assertEqual(st, 201, f"create geofence failed: {fence_res}")
            geofence_id = fence_res["data"]["id"]

            st, rule_res = admin.request("POST", "/api/v1/admin/alerts.php", {
                "action": "create_rule",
                "rule_name": f"Geofence exit {suffix}",
                "rule_type": "GEOFENCE_EXIT",
                "severity": "HIGH",
                "training_session_id": temp_sid,
                "geofence_id": geofence_id,
                "debounce_seconds": 60,
                "is_active": True
            })
            self.assertEqual(st, 201, f"create alert rule failed: {rule_res}")
            alert_rule_id = rule_res["data"]["id"]

            for _ in range(8):
                client = ApiClient()
                st, _ = client.login(f"gf_{suffix}", "TempPass@2026!")
                self.assertEqual(st, 200)
                trainee_clients.append(client)

            st, start_res = trainee_clients[0].request("POST", "/api/tracking/start.php", {})
            self.assertEqual(st, 200, f"start tracking failed: {start_res}")

            def update_location(client, latitude, longitude):
                return client.request("POST", "/api/tracking/update-location.php", {
                    "latitude": latitude,
                    "longitude": longitude,
                    "accuracy": 5,
                    "recorded_at_timestamp_ms": int(datetime.now(timezone.utc).timestamp() * 1000)
                })

            with concurrent.futures.ThreadPoolExecutor(max_workers=len(trainee_clients)) as executor:
                futures = [
                    executor.submit(update_location, client, 13.7563, 100.5018)
                    for client in trainee_clients
                ]
                responses = [future.result() for future in futures]

            for status, response in responses:
                self.assertEqual(status, 200, f"location update failed: {response}")
            enter_alerts = [
                event
                for _, response in responses
                for event in response["data"]["geofence_alerts"]
                if event["event_type"] == "ENTER"
            ]
            self.assertEqual(len(enter_alerts), 1, "concurrent inside samples must emit one ENTER")

            st, exit_res = update_location(trainee_clients[0], 13.80, 100.55)
            self.assertEqual(st, 200, f"exit location update failed: {exit_res}")
            self.assertEqual(
                [event["event_type"] for event in exit_res["data"]["geofence_alerts"]],
                ["EXIT"]
            )

            st, reenter_res = update_location(trainee_clients[0], 13.7563, 100.5018)
            self.assertEqual(st, 200, f"re-entry location update failed: {reenter_res}")
            self.assertEqual(
                [event["event_type"] for event in reenter_res["data"]["geofence_alerts"]],
                ["ENTER"]
            )

            st, repeated_exit_res = update_location(trainee_clients[0], 13.80, 100.55)
            self.assertEqual(st, 200, f"repeated exit location update failed: {repeated_exit_res}")
            self.assertEqual(
                [event["event_type"] for event in repeated_exit_res["data"]["geofence_alerts"]],
                ["EXIT"]
            )

            st, alerts_res = admin.request(
                "GET",
                f"/api/v1/admin/alerts.php?type=events&session_id={temp_sid}&limit=100"
            )
            self.assertEqual(st, 200, f"fetch alerts failed: {alerts_res}")
            matching_alerts = [
                event for event in alerts_res["data"]["data"]
                if int(event["rule_id"]) == int(alert_rule_id)
                and int(event["user_id"]) == int(trainee_id)
                and event["event_type"] == "GEOFENCE_EXIT"
            ]
            self.assertEqual(
                len(matching_alerts),
                1,
                "repeated exits at the same location inside the debounce window must be deduplicated"
            )

            st, events_res = admin.request("GET", "/api/geofences/events.php?limit=100")
            self.assertEqual(st, 200, f"fetch events failed: {events_res}")
            self.assertIsInstance(events_res["data"], list)
            matching_events = [
                event for event in events_res["data"]
                if int(event["geofence_id"]) == int(geofence_id)
                and int(event["user_id"]) == int(trainee_id)
            ]
            self.assertTrue(matching_events)
            for event in matching_events:
                self.assertIsInstance(event["id"], int)
                self.assertIsInstance(event["tracking_session_id"], int)
                self.assertIsInstance(event["latitude"], float)
                self.assertIsInstance(event["longitude"], float)
                self.assertRegex(event["occurred_at"], r"^\d{4}-\d\d-\d\dT.*\+00:00$")
            self.assertEqual(
                [event["event_type"] for event in matching_events].count("ENTER"),
                2
            )
            self.assertEqual(
                [event["event_type"] for event in matching_events].count("EXIT"),
                2
            )
        finally:
            if trainee_clients:
                trainee_clients[0].request("POST", "/api/tracking/stop.php", {})
            if alert_rule_id is not None:
                admin.request("POST", "/api/v1/admin/alerts.php", {
                    "action": "delete_rule",
                    "id": alert_rule_id
                })
            if geofence_id is not None:
                admin.request("POST", "/api/geofences/delete.php", {
                    "id": geofence_id,
                    "csrf_token": admin.csrf
                })
            if trainee_id is not None:
                admin.request("POST", "/api/v1/admin/users.php", {
                    "action": "delete",
                    "id": trainee_id
                })
            if temp_sid is not None:
                admin.request("POST", "/api/v1/admin/sessions.php", {
                    "action": "delete",
                    "id": temp_sid
                })

    def test_07_no_signal_alert_scheduler_is_debounced(self):
        admin = ApiClient()
        st, _ = admin.login("cangsalak", "Admin@GPSTracker2026!")
        self.assertEqual(st, 200)

        suffix = str(uuid.uuid4())[:6]
        temp_sid = None
        trainee_id = None
        alert_rule_id = None
        trainee = None

        try:
            st, session_res = admin.request("POST", "/api/v1/admin/sessions.php", {
                "action": "create",
                "session_name": f"Temp No Signal {suffix}",
                "start_datetime": "2026-11-26T00:00:00Z",
                "end_datetime": "2026-12-30T00:00:00Z",
                "status": "ACTIVE"
            })
            self.assertEqual(st, 201, f"create session failed: {session_res}")
            temp_sid = session_res["data"]["id"]

            st, user_res = admin.request("POST", "/api/v1/admin/users.php", {
                "action": "create",
                "username": f"ns_{suffix}",
                "password": "TempPass@2026!",
                "full_name": f"No Signal Test {suffix}",
                "personnel_id": f"NS-{suffix}",
                "rank": "พลทหาร",
                "unit_id": 1,
                "role_id": 6
            })
            self.assertEqual(st, 201, f"create user failed: {user_res}")
            trainee_id = user_res["data"]["id"]

            st, assign_res = admin.request("POST", "/api/v1/admin/sessions.php", {
                "action": "bulk_assign",
                "id": temp_sid,
                "user_ids": [trainee_id]
            })
            self.assertEqual(st, 200, f"assign user failed: {assign_res}")

            st, rule_res = admin.request("POST", "/api/v1/admin/alerts.php", {
                "action": "create_rule",
                "rule_name": f"No signal {suffix}",
                "rule_type": "NO_SIGNAL",
                "severity": "HIGH",
                "training_session_id": temp_sid,
                "threshold_value": 0,
                "debounce_seconds": 60,
                "is_active": True
            })
            self.assertEqual(st, 201, f"create alert rule failed: {rule_res}")
            alert_rule_id = rule_res["data"]["id"]

            trainee = ApiClient()
            st, _ = trainee.login(f"ns_{suffix}", "TempPass@2026!")
            self.assertEqual(st, 200)
            st, start_res = trainee.request("POST", "/api/tracking/start.php", {})
            self.assertEqual(st, 200, f"start tracking failed: {start_res}")

            evaluator = Path(__file__).resolve().parents[1] / "scripts" / "evaluate_alerts.php"
            first_run = subprocess.run(
                ["php", str(evaluator)],
                cwd=evaluator.parents[1],
                capture_output=True,
                text=True,
                timeout=30
            )
            self.assertEqual(first_run.returncode, 0, first_run.stderr)

            second_run = subprocess.run(
                ["php", str(evaluator)],
                cwd=evaluator.parents[1],
                capture_output=True,
                text=True,
                timeout=30
            )
            self.assertEqual(second_run.returncode, 0, second_run.stderr)

            st, alerts_res = admin.request(
                "GET",
                f"/api/v1/admin/alerts.php?type=events&session_id={temp_sid}&limit=100"
            )
            self.assertEqual(st, 200, f"fetch alerts failed: {alerts_res}")
            matching_alerts = [
                event for event in alerts_res["data"]["data"]
                if int(event["rule_id"]) == int(alert_rule_id)
                and int(event["user_id"]) == int(trainee_id)
                and event["event_type"] == "NO_SIGNAL"
            ]
            self.assertEqual(
                len(matching_alerts),
                1,
                "repeated scheduler runs inside the debounce window must not duplicate NO_SIGNAL alerts"
            )
        finally:
            if trainee is not None:
                trainee.request("POST", "/api/tracking/stop.php", {})
            if alert_rule_id is not None:
                admin.request("POST", "/api/v1/admin/alerts.php", {
                    "action": "delete_rule",
                    "id": alert_rule_id
                })
            if trainee_id is not None:
                admin.request("POST", "/api/v1/admin/users.php", {
                    "action": "delete",
                    "id": trainee_id
                })
            if temp_sid is not None:
                admin.request("POST", "/api/v1/admin/sessions.php", {
                    "action": "delete",
                    "id": temp_sid
                })

    def test_08_secret_code_registration_and_self_profile_update(self):
        admin = ApiClient()
        st, _ = admin.login("cangsalak", "Admin@GPSTracker2026!")
        self.assertEqual(st, 200)

        suffix = str(uuid.uuid4())[:6].upper()
        secret_code = f"SEC{suffix}"
        # 1. Admin creates training session with prefix_code HMC- and secret_code
        st, sess_res = admin.request("POST", "/api/v1/admin/sessions.php", {
            "action": "create",
            "session_name": f"ร้อย.ค.หนัก {suffix}",
            "prefix_code": "HMC-",
            "secret_code": secret_code,
            "start_datetime": "2026-11-26T00:00:00Z",
            "end_datetime": "2026-12-30T00:00:00Z",
            "status": "ACTIVE"
        })
        self.assertEqual(st, 201, f"create session failed: {sess_res}")
        sess_id = sess_res["data"]["id"]

        # 2. Public user verifies secret code
        guest = ApiClient()
        st, csrf_res = guest.request("GET", "/api/auth/csrf.php")
        self.assertEqual(st, 200)
        guest.csrf = csrf_res["data"]["csrf_token"]

        st, ver_res = guest.request("POST", "/api/auth/verify-training-code.php", {
            "secret_code": secret_code
        })
        self.assertEqual(st, 200)
        self.assertEqual(ver_res["data"]["prefix_code"], "HMC-")

        # 3. Guest registers with 10-digit military ID & custom unit/position/phone
        mil_id = str(int(uuid.uuid4().int % 9000000000) + 1000000000)
        st, reg_res = guest.request("POST", "/api/auth/register.php", {
            "secret_code": secret_code,
            "military_id": mil_id,
            "rank": "ส.อ.",
            "full_name": f"ทดสอบ สมัคร {suffix}",
            "unit_name": f"ร้อย.ค.หนัก พัน.{suffix}",
            "position": "พลยิง ค.81",
            "phone": "0891234567",
            "password": "RegPass@2026!",
            "csrf_token": guest.csrf
        })
        self.assertEqual(st, 201, f"register failed: {reg_res}")
        self.assertEqual(reg_res["data"]["personnel_id"], f"HMC-{mil_id}")
        self.assertEqual(reg_res["data"]["role_name"], "PERSONNEL")
        new_uid = reg_res["data"]["user_id"]

        # 4. New user logs in & updates own unit/position/phone
        member = ApiClient()
        st, _ = member.login(reg_res["data"]["personnel_id"], "RegPass@2026!")
        self.assertEqual(st, 200)

        st, history_html = member.request("GET", "/history.php")
        self.assertEqual(st, 200)
        self.assertIn(f'id="userSelect" value="{new_uid}"', history_html)
        self.assertNotIn("ขอบเขตพื้นที่ (Geofence)", history_html)
        self.assertIn('dashArray: "8, 8"', history_html)

        st, own_history = member.request("GET", f"/api/tracking/history.php?user_id={new_uid}")
        self.assertEqual(st, 200, f"self history failed: {own_history}")
        st, other_history = member.request("GET", "/api/tracking/history.php?user_id=1")
        self.assertEqual(st, 403, f"personnel must not read another user's history: {other_history}")

        st, geofence_html = member.request("GET", "/geofence.php")
        self.assertEqual(st, 403)
        self.assertIsInstance(geofence_html, str)
        self.assertIn("ไม่มีสิทธิ์เข้าถึงหน้า Geofence", geofence_html)
        self.assertNotIn('"success":false', geofence_html)

        st, prof_res = member.request("POST", "/api/auth/update-profile.php", {
            "full_name": f"ทดสอบ อัปเดต {suffix}",
            "unit_name": f"ร้อย.ค.หนัก ปรับหน่วย {suffix}",
            "rank": "จ.ส.ต.",
            "position": "ผบ.หมู่",
            "phone": "0899998888",
            "csrf_token": member.csrf
        })
        self.assertEqual(st, 200, f"profile update failed: {prof_res}")

        # 5. Cleanup test user and test session
        st, _ = admin.request("POST", "/api/v1/admin/users.php", {"action": "delete", "id": new_uid})
        self.assertEqual(st, 200)
        st, _ = admin.request("POST", "/api/v1/admin/sessions.php", {"action": "delete", "id": sess_id})
        self.assertEqual(st, 200)

    def test_09_batch_geofence_summary_ignores_repeated_and_stale_points(self):
        if os.environ.get("GPS_TEST_ALLOW_MUTATING_GEOFENCE_TESTS") != "1":
            self.skipTest("Set GPS_TEST_ALLOW_MUTATING_GEOFENCE_TESTS=1 only for an isolated test database.")

        admin = ApiClient()
        st, _ = admin.login("cangsalak", "Admin@GPSTracker2026!")
        self.assertEqual(st, 200)

        suffix = str(uuid.uuid4())[:6]
        temp_sid = None
        trainee_id = None
        geofence_id = None
        trainee = ApiClient()

        def timestamp(seconds_ago):
            return (datetime.now(timezone.utc) - timedelta(seconds=seconds_ago)).isoformat().replace("+00:00", "Z")

        def sync(records):
            return trainee.request("POST", "/api/v1/gps/sync.php", {
                "batch_idempotency_key": str(uuid.uuid4()),
                "sync_source": "BATCH_OFFLINE",
                "records": records
            })

        def record(sequence_no, latitude, longitude, seconds_ago, battery_level=None):
            gps_record = {
                "idempotency_key": str(uuid.uuid4()),
                "sequence_no": sequence_no,
                "latitude": latitude,
                "longitude": longitude,
                "accuracy": 5,
                "recorded_at": timestamp(seconds_ago)
            }
            if battery_level is not None:
                gps_record["battery_level"] = battery_level
            return gps_record

        try:
            st, session_res = admin.request("POST", "/api/v1/admin/sessions.php", {
                "action": "create",
                "session_name": f"Temp Batch Geofence {suffix}",
                "start_datetime": (datetime.now(timezone.utc) - timedelta(days=1)).isoformat(),
                "end_datetime": (datetime.now(timezone.utc) + timedelta(days=1)).isoformat(),
                "status": "ACTIVE"
            })
            self.assertEqual(st, 201, f"create session failed: {session_res}")
            temp_sid = session_res["data"]["id"]

            st, user_res = admin.request("POST", "/api/v1/admin/users.php", {
                "action": "create",
                "username": f"gb_{suffix}",
                "password": "TempPass@2026!",
                "full_name": f"Batch Geofence Test {suffix}",
                "personnel_id": f"GB-{suffix}",
                "rank": "พลทหาร",
                "unit_id": 1,
                "role_id": 6
            })
            self.assertEqual(st, 201, f"create user failed: {user_res}")
            trainee_id = user_res["data"]["id"]

            st, assign_res = admin.request("POST", "/api/v1/admin/sessions.php", {
                "action": "bulk_assign",
                "id": temp_sid,
                "user_ids": [trainee_id]
            })
            self.assertEqual(st, 200, f"assign user failed: {assign_res}")

            st, fence_res = admin.request("POST", "/api/geofences/create.php", {
                "training_session_id": temp_sid,
                "name": f"Batch Zone {suffix}",
                "geometry_type": "CIRCLE",
                "geometry_data": [13.7563, 100.5018],
                "radius": 100,
                "csrf_token": admin.csrf
            })
            self.assertEqual(st, 201, f"create geofence failed: {fence_res}")
            geofence_id = fence_res["data"]["id"]

            st, login_res = trainee.login(f"gb_{suffix}", "TempPass@2026!")
            self.assertEqual(st, 200, f"trainee login failed: {login_res}")
            st, start_res = trainee.request("POST", "/api/tracking/start.php", {})
            self.assertEqual(st, 200, f"start tracking failed: {start_res}")

            # Reverse input order to verify backfill transitions use recorded time.
            st, first_batch = sync([
                record(2, 13.7563, 100.5018, 40, battery_level=12),
                record(1, 13.80, 100.55, 60)
            ])
            self.assertEqual(st, 200, f"first batch failed: {first_batch}")

            st, repeated_batch = sync([record(3, 13.7563, 100.5018, 20)])
            self.assertEqual(st, 200, f"repeated inside batch failed: {repeated_batch}")

            st, stale_batch = sync([record(4, 13.80, 100.55, 50)])
            self.assertEqual(st, 200, f"stale batch failed: {stale_batch}")

            start_time = timestamp(120)
            end_time = datetime.now(timezone.utc).isoformat().replace("+00:00", "Z")
            summary_query = urlencode({
                "start_time": start_time,
                "end_time": end_time,
                "geofence_id": geofence_id
            })
            st, summary_res = admin.request(
                "GET",
                f"/api/v1/tracking/geofence-summary.php?{summary_query}"
            )
            self.assertEqual(st, 200, f"summary request failed: {summary_res}")
            summary = summary_res["data"]
            self.assertEqual(summary["totals"]["event_count"], 1)
            self.assertEqual(summary["geofences"][0]["enter_count"], 1)
            self.assertEqual(summary["geofences"][0]["exit_count"], 0)
        finally:
            trainee.request("POST", "/api/tracking/stop.php", {})
            if geofence_id is not None:
                admin.request("POST", "/api/geofences/delete.php", {
                    "id": geofence_id,
                    "csrf_token": admin.csrf
                })
            if trainee_id is not None:
                admin.request("POST", "/api/v1/admin/users.php", {
                    "action": "delete",
                    "id": trainee_id
                })
            if temp_sid is not None:
                admin.request("POST", "/api/v1/admin/sessions.php", {
                    "action": "delete",
                    "id": temp_sid
                })

    def test_10_geofence_summary_contract_and_time_validation(self):
        admin = ApiClient()
        st, _ = admin.login("cangsalak", "Admin@GPSTracker2026!")
        self.assertEqual(st, 200)

        end_time = datetime.now(timezone.utc)
        params = urlencode({
            "start_time": (end_time - timedelta(hours=1)).isoformat().replace("+00:00", "Z"),
            "end_time": end_time.isoformat().replace("+00:00", "Z")
        })
        st, response = admin.request(
            "GET",
            f"/api/v1/tracking/geofence-summary.php?{params}"
        )
        self.assertEqual(st, 200, f"summary request failed: {response}")
        self.assertEqual(
            set(response["data"]),
            {"range", "totals", "geofences"}
        )
        self.assertIn("event_count", response["data"]["totals"])
        self.assertIsInstance(response["data"]["geofences"], list)

        invalid_params = urlencode({
            "start_time": end_time.isoformat().replace("+00:00", "Z"),
            "end_time": (end_time - timedelta(hours=1)).isoformat().replace("+00:00", "Z")
        })
        st, invalid_response = admin.request(
            "GET",
            f"/api/v1/tracking/geofence-summary.php?{invalid_params}"
        )
        self.assertEqual(st, 422, f"reversed range should be rejected: {invalid_response}")

    def test_11_admin_routes_render_only_the_requested_page(self):
        admin = ApiClient()
        st, _ = admin.login("cangsalak", "Admin@GPSTracker2026!")
        self.assertEqual(st, 200)

        page_markers = {
            "dashboard": 'id="statPersonnelTotal"',
            "personnel": 'id="personnelTableBody"',
            "units": 'id="unitsTableBody"',
            "sessions": 'id="sessionsTableBody"',
            "tactical-areas": 'id="adminMapContainer"',
            "alerts": 'id="alertEventsTableBody"',
            "rbac": 'id="permissionsContainer"',
            "settings": 'id="cfgMapProvider"',
            "activity-log": 'id="auditTableBody"'
        }
        for page, marker in page_markers.items():
            status, html = admin.request("GET", f"/admin/index.php?page={page}")
            self.assertEqual(status, 200, f"admin page {page} did not load")
            self.assertIn(f'data-admin-page="{page}"', html)
            self.assertIn(marker, html)

        status, _ = admin.request("GET", "/admin/index.php?page=unknown")
        self.assertEqual(status, 404)

        status, live_map_html = admin.request("GET", "/admin/index.php?page=live-map")
        self.assertEqual(status, 200)
        self.assertIn("Live GPS Tracking Dashboard", live_map_html)

        status, geofence_html = admin.request("GET", "/admin/index.php?page=geofences")
        self.assertEqual(status, 200)
        self.assertIn("Geofence Management", geofence_html)

    def test_12_training_sessions_require_explicit_valid_dates(self):
        admin = ApiClient()
        status, _ = admin.login("cangsalak", "Admin@GPSTracker2026!")
        self.assertEqual(status, 200)

        invalid_sessions = [
            {
                "action": "create",
                "session_name": "Validation only",
            },
            {
                "action": "create",
                "session_name": "Validation only",
                "start_datetime": "2026-11-28T00:00:00Z",
                "end_datetime": "2026-11-27T00:00:00Z",
            },
            {
                "action": "create",
                "session_name": "Validation only",
                "start_datetime": "2026-02-30T00:00:00Z",
                "end_datetime": "2026-03-01T00:00:00Z",
            },
        ]
        for payload in invalid_sessions:
            with self.subTest(payload=payload):
                status, response = admin.request("POST", "/api/v1/admin/sessions.php", payload)
                self.assertEqual(status, 400, response)
                self.assertFalse(response["success"])


if __name__ == "__main__":
    unittest.main(verbosity=2)
