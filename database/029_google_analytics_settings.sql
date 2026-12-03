-- =========================================================
-- 029 — Google Analytics 4 settings (Admin -> Settings -> Google Analytics)
--
-- analytics.analytics_enabled          '1' to turn GA4 on
-- analytics.ga4_measurement_id         G-XXXXXXXXXX from Google Analytics
-- analytics.analytics_consent_required '1' = nothing loads until the visitor accepts
--
-- Carries over any ID already saved in the old seo.google_analytics_id field.
-- Safe to re-run.
-- =========================================================

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value)
SELECT 'analytics', 'ga4_measurement_id', COALESCE(
    (SELECT s.setting_value FROM settings s WHERE s.setting_group = 'seo' AND s.setting_key = 'google_analytics_id' LIMIT 1),
    ''
);

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value)
SELECT 'analytics', 'analytics_enabled', IF(
    COALESCE((SELECT s.setting_value FROM settings s WHERE s.setting_group = 'seo' AND s.setting_key = 'google_analytics_id' LIMIT 1), '') <> '',
    '1', '0'
);

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value) VALUES
('analytics', 'analytics_consent_required', '1');

SELECT 'Google Analytics settings ready. Add your G- Measurement ID in Admin -> Settings.' AS status;
