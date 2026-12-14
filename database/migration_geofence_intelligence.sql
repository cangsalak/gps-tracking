BEGIN;

ALTER TABLE audit_logs
    ADD COLUMN IF NOT EXISTS context JSONB;

CREATE INDEX IF NOT EXISTS idx_gfevent_transition_state
    ON geofence_events(tracking_session_id, user_id, geofence_id, occurred_at DESC, id DESC)
    INCLUDE (event_type);

CREATE INDEX IF NOT EXISTS idx_gfevent_occurred_geofence
    ON geofence_events(occurred_at, geofence_id)
    INCLUDE (tracking_session_id, user_id, event_type);

CREATE INDEX IF NOT EXISTS idx_geofences_active_circle_geog
    ON geofences USING GIST ((geom::geography))
    WHERE status = 'ACTIVE' AND geometry_type = 'CIRCLE';

COMMIT;
