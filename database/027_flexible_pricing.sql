-- =========================================================
-- 027 — Flexible per-vehicle pricing ("Request a Quote")
--
-- 1. cars.pricing_mode     'fixed' = publish the daily rate (previous behaviour)
--                          'quote' = hide the price, customers request a quote
-- 2. bookings.quote_status 'none'    = priced at booking time
--                          'pending' = quote requested, price not set yet
--                          'quoted'  = admin has set the quoted price
-- 3. Editable website copy for the quote wording.
--
-- Safe to re-run: information_schema guards + INSERT IGNORE.
-- =========================================================

SET @has_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cars' AND COLUMN_NAME = 'pricing_mode'
);
SET @sql := IF(@has_col = 0,
    'ALTER TABLE cars ADD COLUMN pricing_mode ENUM(''fixed'',''quote'') NOT NULL DEFAULT ''fixed'' AFTER price_per_day',
    'SELECT "cars.pricing_mode already exists, skipping" AS notice'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- A quote-only vehicle does not need a published rate.
ALTER TABLE cars MODIFY price_per_day DECIMAL(10,2) NOT NULL DEFAULT 0.00;

SET @has_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'quote_status'
);
SET @sql := IF(@has_col = 0,
    'ALTER TABLE bookings ADD COLUMN quote_status ENUM(''none'',''pending'',''quoted'') NOT NULL DEFAULT ''none'' AFTER total_price',
    'SELECT "bookings.quote_status already exists, skipping" AS notice'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value) VALUES
('website','price_quote_label','Request a Quote'),
('website','price_quote_hint','Available for hire'),
('website','vehicle_quote_title','Pricing on request'),
('website','vehicle_quote_text','Rates depend on your dates, route and whether you need a chauffeur. Send your trip details and we will reply with a quotation.'),
('website','vehicle_request_booking_button','Request a Booking'),
('website','vehicle_quote_button','Get a Quote'),
('website','vehicle_quote_whatsapp_text','Hi, please send me a quote for the'),
('website','booking_quote_summary_note','This vehicle is priced on request. We will send your quotation before any payment is due.');

SELECT 'Flexible pricing configured. Set a car to "Request a Quote" in Admin -> Cars -> Edit.' AS status;
