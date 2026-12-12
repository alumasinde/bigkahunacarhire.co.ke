-- 039 — Safaricom Daraja STK Push as a selectable prompt provider
--
-- The site can now send the M-Pesa PIN prompt straight through Daraja
-- (your own shortcode) instead of only through Kopo Kopo. The admin picks
-- under Settings > Payments > "Send M-Pesa prompts through":
--   auto     - Kopo Kopo when configured, otherwise Daraja (old behaviour)
--   kopokopo - always Kopo Kopo
--   daraja   - always Safaricom Daraja
--
-- mpesa.enabled + mpesa.stk_enabled gate the Daraja prompt box; both are
-- flipped together by the "Daraja STK prompts" toggle in Settings.
--
-- Safe to re-run: INSERT IGNORE only.
-- =========================================================

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value) VALUES
('payments', 'stk_provider', 'auto'),
('mpesa', 'enabled', '0'),
('mpesa', 'stk_enabled', '0');

SELECT 'Daraja STK provider settings added.' AS status;
