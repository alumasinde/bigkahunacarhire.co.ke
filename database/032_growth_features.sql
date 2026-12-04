-- =========================================================
-- 032 — Growth features
--
-- 1. Long-rental discounts and promo codes: bookings keep the price
--    breakdown (subtotal, long-rental discount, promo discount) next to
--    total_price, which stays the amount the customer pays.
-- 2. promo_codes: admin-managed discount codes with limits and expiry.
-- 3. booking_documents: ID / driving licence uploads made at booking,
--    stored outside the web root (storage/private/booking-documents).
-- 4. guides: travel guides (blog) with draft / published status.
-- 5. Default settings for discounts, follow-ups, review requests,
--    document uploads and the car availability calendar.
--
-- Safe to re-run: information_schema guards, IF NOT EXISTS, INSERT IGNORE.
-- =========================================================

SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'subtotal_price');
SET @sql := IF(@has_col = 0,
    'ALTER TABLE bookings
        ADD COLUMN subtotal_price DECIMAL(12,2) NULL AFTER total_price,
        ADD COLUMN discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER subtotal_price,
        ADD COLUMN discount_label VARCHAR(120) NULL AFTER discount_amount,
        ADD COLUMN promo_code_id INT NULL AFTER discount_label,
        ADD COLUMN promo_code VARCHAR(40) NULL AFTER promo_code_id,
        ADD COLUMN promo_discount DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER promo_code',
    'SELECT "bookings price breakdown columns already exist, skipping" AS notice');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Second link token, used only by the unfinished-booking follow-up so the
-- link in that message works without changing the customer's original link.
SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'followup_token_hash');
SET @sql := IF(@has_col = 0,
    'ALTER TABLE bookings ADD COLUMN followup_token_hash CHAR(64) NULL AFTER public_token_created_at',
    'SELECT "bookings.followup_token_hash already exists, skipping" AS notice');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS promo_codes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL,
    description VARCHAR(190) NULL,
    discount_type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
    discount_value DECIMAL(10,2) NOT NULL,
    min_days INT NOT NULL DEFAULT 1,
    max_discount DECIMAL(10,2) NULL,
    max_uses INT NULL,
    used_count INT NOT NULL DEFAULT 0,
    starts_at DATETIME NULL,
    expires_at DATETIME NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_promo_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS booking_documents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    doc_type ENUM('id_document','driving_licence') NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(190) NULL,
    mime_type VARCHAR(60) NOT NULL,
    file_size INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_booking_documents_booking (booking_id),
    CONSTRAINT fk_booking_documents_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS guides (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(190) NOT NULL,
    slug VARCHAR(190) NOT NULL,
    excerpt VARCHAR(300) NULL,
    body MEDIUMTEXT NOT NULL,
    cover_image VARCHAR(255) NULL,
    meta_title VARCHAR(190) NULL,
    meta_description VARCHAR(300) NULL,
    related_car_ids VARCHAR(255) NULL,
    status ENUM('draft','published') NOT NULL DEFAULT 'draft',
    published_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_guides_slug (slug),
    KEY idx_guides_status (status, published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value) VALUES
('pricing','long_rental_enabled','1'),
('pricing','weekly_min_days','7'),
('pricing','weekly_discount_percent','10'),
('pricing','monthly_min_days','30'),
('pricing','monthly_discount_percent','20'),
('pricing','promo_codes_enabled','1'),
('notifications','unfinished_followup_enabled','1'),
('notifications','unfinished_followup_minutes','60'),
('reviews','review_request_enabled','1'),
('reviews','review_request_delay_hours','24'),
('booking','documents_upload_enabled','1'),
('booking','documents_required','0'),
('booking','car_calendar_enabled','1');

SELECT 'Growth features ready: discounts, promo codes, booking documents, guides.' AS status;
