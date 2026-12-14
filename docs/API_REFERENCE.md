# API Reference

All JSON responses follow `Response::json()` / `Response::success()` / `Response::error()`:
```json
{ "success": true, "status_code": 200, "message": "...", "timestamp": "...", "data": {} }
```
Mutating `POST` requests require `X-CSRF-Token` header (obtainable from `GET /api/auth/csrf.php` or `#csrfToken` hidden input).

## HTTP Error Responses
API errors retain the JSON envelope above and return the matching HTTP status. Common statuses include `400` for malformed JSON or invalid requests, `401` for missing authentication, `403` for insufficient permissions, `404` for missing resources/routes, and `500` for unexpected server errors. Unexpected `500` responses use a generic client message; details are logged server-side. Browser requests receive a Thai-language HTML error page for `400`, `401`, `403`, `404`, and `500`.

## Authentication & Registration
| Method | Endpoint | Auth | Description |
|---|---|---|---|
| `GET` | `/api/auth/csrf.php` | Public | Returns `{ csrf_token }` |
| `POST` | `/api/auth/login.php` | Public | Login with `{ username, password, csrf_token }`; `username` accepts either the account username or `personnel_id` (case-insensitive). |
| `POST` | `/api/auth/logout.php` | Session | Marks `live_locations.logout_at`, stops tracking session, destroys PHP session |
| `GET` | `/api/auth/me.php` | Session | Current authenticated user info |
| `POST` | `/api/auth/upload-profile-photo.php` | Session + CSRF | Upload the authenticated user's JPEG, PNG, or WebP profile photo (maximum 5 MB and 4096 × 4096 pixels). |
| `GET` | `/api/auth/profile-photo.php?user_id=&photo=` | Session | Read a profile photo only when the authenticated user's role/unit scope allows viewing that profile. |
| `POST` | `/api/auth/verify-training-code.php` | Public | Validates `{ secret_code }`, returns `{ session_id, session_name, prefix_code }` |
| `POST` | `/api/auth/register.php` | Public | Self-register with `{ secret_code, military_id (10 digits), full_name, rank, unit_name, position, phone, address?, username?, password, csrf_token }`. If omitted, `username` defaults to the lowercase `personnel_id`. Forces role `PERSONNEL`. |
| `POST` | `/api/auth/update-profile.php` | Session | Personnel updates own `{ full_name, unit_name, rank, position, phone, address? }` |

## Live Tracking, GPS Sync & Heartbeat
| Method | Endpoint | Auth | Description |
|---|---|---|---|
| `POST` | `/api/tracking/start.php` | Session | Starts/resumes `ACTIVE` tracking session |
| `POST` | `/api/tracking/stop.php` | Session | Stops active tracking session |
| `POST` | `/api/tracking/heartbeat.php` | Session | Updates `live_locations.heartbeat_at` |
| `POST` | `/api/tracking/log-event.php` | Session | Records client event (`GPS_PERMISSION_DENIED`, `GPS_GRANTED`, etc.) |
| `POST` | `/api/v1/gps/sync.php` | Session | Batch offline-first GPS ingestion `{ batch_idempotency_key, sync_source, records[] }` |

The Tracker PWA is for a signed-in personnel phone (`PERSONNEL`, plus legacy `TRAINEE` accounts), not a standalone hardware-device registry. It displays the authenticated person's assigned active training session and starts only when that session exists. Browsers do not expose a phone's hardware serial number; the page can show only device/browser information the browser provides. GPS records are created only from fresh browser geolocation fixes, stored locally under the current user and training session, and never fabricated for display or upload. Legacy pending records without matching account/session ownership are not uploaded automatically.
| `GET` | `/api/v1/tracking/live-locations.php` | Officer+ and PERSONNEL | SUPER_ADMIN may query all units; every other role is server-scoped to its own unit, ignoring a supplied `unit_id`. SUPER_ADMIN and UNIT_COMMANDER receive full live-map fields; other roles receive only marker coordinates, name, address, and phone (no status summary). `include_viewer_location=1` additively includes the authenticated user's profile and latest server location; otherwise `viewer_location` is `null`. Timestamp fields are serialized as ISO 8601 UTC; `recorded_at` is the device-reported GPS time, while `received_at` and `heartbeat_at` are server-side times. |
| `GET` | `/api/tracking/history.php` | Session | Route history (`?user_id=&start_date=&end_date=&format=csv`). PERSONNEL and TRAINEE are restricted to their own history; SUPER_ADMIN, COMMANDER, and OFFICER may request another user's history. |

## Personnel Search & Activity Logs
| Method | Endpoint | Auth | Description |
|---|---|---|---|
| `GET` | `/api/v1/personnel/search.php` | Officer+ | Navbar autocomplete search (`?q=`); non-SUPER_ADMIN results are scoped to the authenticated user's unit. |
| `GET` | `/api/v1/personnel/activity-logs.php` | Officer+ | Paginated activity logs (`?user_id=&event_type=&from=&to=&search=&page=&export=csv`); non-SUPER_ADMIN requests cannot access users outside the authenticated user's unit. |

## Geofences
| Method | Endpoint | Auth | Description |
|---|---|---|---|
| `GET` | `/api/geofences/list.php` | Session | Active geofences for `?session_id=`; non-SUPER_ADMIN users can only query sessions with members in their own unit. |
| `POST` | `/api/geofences/create.php` | Officer+ | Create `CIRCLE` or `POLYGON` geofence |
| `POST` | `/api/geofences/delete.php` | Officer+ | Soft-delete geofence (`status = 'INACTIVE'`) |
| `GET` | `/api/geofences/events.php?limit=50` | Officer+ | Recent geofence events. `data` remains an array of objects with `id`, `geofence_id`, `geofence_name`, `user_id`, `tracking_session_id`, `full_name`, `personnel_id`, `unit_name`, `event_type`, `latitude`, `longitude`, and ISO 8601 UTC `occurred_at`. IDs are integers, coordinates are numbers, and `limit` is clamped to 1–100. |
| `GET` | `/api/v1/tracking/geofence-summary.php?start_time=...&end_time=...` | Officer+ | Summary for an RFC 3339 time range (maximum 90 days). Optional positive `session_id` and `geofence_id` filters. Returns `{ range, totals, geofences[] }`; each geofence row includes event type counts, distinct personnel count, and first/last event timestamps. |

Geofence transitions are evaluated inside the location-ingestion transaction. Batch sync evaluates accepted points in recorded-time order and returns event transitions only when the persisted state changes; repeated heartbeats within the same state do not create events. The `audit_logs.context` JSON field stores event context, including location, evaluation mode, and client-reported battery level when available.

Before deploying this behavior, apply `database/migration_geofence_intelligence.sql` to add audit context and reporting/state lookup indexes. The migration is transactional and safe to rerun.

Before deploying the personnel address field, apply `database/migration_personnel_address.sql`. Existing addresses remain NULL until supplied by the profile, registration, or Admin form.

Before deploying profile-photo support, apply `database/migration_personnel_profile_photo.sql`. Uploaded images are stored outside the web root; only the authenticated user can upload or replace their own photo.

## Admin Management (`/api/v1/admin/`)
| Endpoint | Methods & Actions |
|---|---|
| `/api/v1/admin/dashboard-stats.php` | `GET` KPI summary |
| `/api/v1/admin/users.php` | `GET` paginated list; `POST` actions: `create`, `update`, `reset_password`, `revoke_sessions`, `delete` |
| `/api/v1/admin/units.php` | `GET` list; `POST` actions: `create`, `update`, `delete` |
| `/api/v1/admin/sessions.php` | `GET` list / `?action=members&session_id=`; `POST` actions: `create`, `update`, `toggle_status`, `bulk_assign`, `delete`. Create requires explicit RFC 3339 `start_datetime` and `end_datetime`; update may change either date. The end must be later than the start. |
| `/api/v1/admin/areas.php` | `GET` list / `?format=geojson`; `POST` actions: `create`, `delete` |
| `/api/v1/admin/alerts.php` | `GET` events/rules; `POST` actions: `create_rule`, `update_rule`, `delete_rule`, `acknowledge`, `resolve` |
| `/api/v1/admin/roles.php` | `GET` roles & permissions; `POST` update role permissions |
| `/api/v1/admin/settings.php` | `GET` all settings; `POST` update `{ key, value }` |
| `/api/v1/admin/audit-logs.php` | `GET` paginated audit logs |
| `/api/v1/admin/maintenance.php` | `POST` actions: `retention_prune`, `vacuum_analyze` |
| `/api/v1/admin/personnel-csv.php` | `GET` export CSV; `POST` import CSV |
| `/api/v1/system/config.php` | `GET` runtime settings for client |
| `/api/v1/system/health.php` | `GET` reachability & DB health check |
