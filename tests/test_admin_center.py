"""
Admin Management Center & RBAC Comprehensive Integration Test
Personnel Live GPS Tracking System
"""

import unittest
import requests
import json

BASE_URL = "http://localhost:8000"

class TestAdminCenter(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.session = requests.Session()
        # Fetch CSRF
        csrf_res = cls.session.get(f"{BASE_URL}/api/auth/csrf.php")
        cls.csrf_token = csrf_res.json()['data']['csrf_token']

        # Login as Admin
        login_res = cls.session.post(
            f"{BASE_URL}/api/auth/login.php",
            json={"username": "cangsalak", "password": "Admin@GPSTracker2026!"},
            headers={"X-CSRF-Token": cls.csrf_token}
        )
        assert login_res.status_code == 200, f"Login failed: {login_res.text}"

    def test_01_dashboard_stats(self):
        res = self.session.get(f"{BASE_URL}/api/v1/admin/dashboard-stats.php")
        self.assertEqual(res.status_code, 200)
        data = res.json()['data']
        self.assertIn('personnel', data)
        self.assertIn('spatial', data)
        self.assertIn('alerts', data)
        self.assertGreaterEqual(data['personnel']['total'], 200)

    def test_02_users_list_and_csv_export(self):
        res = self.session.get(f"{BASE_URL}/api/v1/admin/users.php?limit=10")
        self.assertEqual(res.status_code, 200)
        data = res.json()['data']
        self.assertGreaterEqual(data['total'], 200)
        self.assertLessEqual(len(data['data']), 10)

        # Test CSV Export
        csv_res = self.session.get(f"{BASE_URL}/api/v1/admin/personnel-csv.php")
        self.assertEqual(csv_res.status_code, 200)
        self.assertIn("Full_Name", csv_res.text)
        self.assertIn("System Administrator", csv_res.text)

    def test_03_units_management(self):
        # Create unit
        code = f"TEST-UNIT-{id(self) % 10000}"
        res = self.session.post(
            f"{BASE_URL}/api/v1/admin/units.php",
            json={
                "action": "create",
                "unit_code": code,
                "unit_name": "หน่วยทดสอบทางยุทธวิธี",
                "description": "คำอธิบายที่ต้องคงอยู่หลังแก้ไข",
            },
            headers={"X-CSRF-Token": self.csrf_token}
        )
        self.assertIn(res.status_code, [200, 201])
        unit_id = res.json()['data']['id']

        update_res = self.session.post(
            f"{BASE_URL}/api/v1/admin/units.php",
            json={"action": "update", "id": unit_id, "unit_code": code, "unit_name": "หน่วยทดสอบที่แก้ไข"},
            headers={"X-CSRF-Token": self.csrf_token}
        )
        self.assertEqual(update_res.status_code, 200)

        units_res = self.session.get(f"{BASE_URL}/api/v1/admin/units.php")
        self.assertEqual(units_res.status_code, 200)
        unit = next(unit for unit in units_res.json()['data'] if unit['id'] == unit_id)
        self.assertEqual(unit['description'], "คำอธิบายที่ต้องคงอยู่หลังแก้ไข")
        self.assertEqual(int(unit['personnel_count']), 0)

        # Delete unit
        del_res = self.session.post(
            f"{BASE_URL}/api/v1/admin/units.php",
            json={"action": "delete", "id": unit_id},
            headers={"X-CSRF-Token": self.csrf_token}
        )
        self.assertEqual(del_res.status_code, 200)
        remaining_units = self.session.get(f"{BASE_URL}/api/v1/admin/units.php").json()['data']
        self.assertNotIn(unit_id, [unit['id'] for unit in remaining_units])

    def test_04_training_areas_and_geojson(self):
        # Create tactical area
        code = f"TAC-TEST-{id(self) % 10000}"
        geom = {
            "type": "Polygon",
            "coordinates": [[[100.50, 13.75], [100.52, 13.75], [100.52, 13.77], [100.50, 13.77], [100.50, 13.75]]]
        }
        res = self.session.post(
            f"{BASE_URL}/api/v1/admin/areas.php",
            json={"action": "create", "area_name": "เขตทดสอบ", "area_code": code, "geojson": geom},
            headers={"X-CSRF-Token": self.csrf_token}
        )
        self.assertIn(res.status_code, [200, 201])
        area_id = res.json()['data']['id']

        # Export GeoJSON
        geo_res = self.session.get(f"{BASE_URL}/api/v1/admin/areas.php?format=geojson")
        self.assertEqual(geo_res.status_code, 200)
        self.assertEqual(geo_res.json()['type'], 'FeatureCollection')

        # Cleanup
        self.session.post(
            f"{BASE_URL}/api/v1/admin/areas.php",
            json={"action": "delete", "id": area_id},
            headers={"X-CSRF-Token": self.csrf_token}
        )

    def test_05_alert_rules_and_events(self):
        # Create alert rule
        res = self.session.post(
            f"{BASE_URL}/api/v1/admin/alerts.php",
            json={
                "action": "create_rule",
                "rule_name": "กฎทดสอบตรวจจับความเร็วสูง",
                "rule_type": "SPEED_EXCEEDED",
                "severity": "HIGH",
                "threshold_value": 50.0,
                "debounce_seconds": 30,
                "is_active": True
            },
            headers={"X-CSRF-Token": self.csrf_token}
        )
        self.assertIn(res.status_code, [200, 201])
        rule_id = res.json()['data']['id']

        # List rules
        list_res = self.session.get(f"{BASE_URL}/api/v1/admin/alerts.php?type=rules")
        self.assertEqual(list_res.status_code, 200)
        self.assertTrue(any(r['id'] == rule_id for r in list_res.json()['data']))

        # Delete rule
        del_res = self.session.post(
            f"{BASE_URL}/api/v1/admin/alerts.php",
            json={"action": "delete_rule", "id": rule_id},
            headers={"X-CSRF-Token": self.csrf_token}
        )
        self.assertEqual(del_res.status_code, 200)

    def test_06_rbac_roles_and_permissions(self):
        res = self.session.get(f"{BASE_URL}/api/v1/admin/roles.php?role_id=2")
        self.assertEqual(res.status_code, 200)
        data = res.json()['data']
        self.assertEqual(len(data['roles']), 7)
        self.assertGreaterEqual(len(data['permissions']), 30)

    def test_07_system_settings(self):
        res = self.session.get(f"{BASE_URL}/api/v1/admin/settings.php")
        self.assertEqual(res.status_code, 200)
        settings = res.json()['data']
        self.assertIn('default_map_provider', settings)

    def test_08_trainee_blocked_from_admin(self):
        # Create unprivileged session as trainee_002
        trainee_sess = requests.Session()
        csrf_res = trainee_sess.get(f"{BASE_URL}/api/auth/csrf.php")
        token = csrf_res.json()['data']['csrf_token']
        login_res = trainee_sess.post(
            f"{BASE_URL}/api/auth/login.php",
            json={"username": "trainee_002", "password": "Admin@GPSTracker2026!"},
            headers={"X-CSRF-Token": token}
        )
        self.assertEqual(login_res.status_code, 200)
        # Attempt to access admin settings (requires SETTINGS_VIEW which trainee role does not have)
        res = trainee_sess.get(f"{BASE_URL}/api/v1/admin/settings.php")
        self.assertEqual(res.status_code, 403)
        self.assertFalse(res.json()['success'])

if __name__ == '__main__':
    unittest.main(verbosity=2)
