-- Partner cars: owners whose cars Big Kahuna rents out for a commission.
-- Admin -> Partners. Each car can belong to a partner with Big Kahuna's
-- commission %. Every booking stores the partner, the commission and the
-- chauffeur part of the price at the time, so changing a car's deal later
-- never changes what is owed on past bookings. A payout links the exact
-- bookings it covers, so a booking can never be paid out twice.

CREATE TABLE IF NOT EXISTS car_partners (
    id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    email VARCHAR(150) NULL,
    payout_method ENUM('mpesa','bank','cash') NOT NULL DEFAULT 'mpesa',
    payout_details VARCHAR(255) NULL,
    default_commission_pct DECIMAL(5,2) NOT NULL DEFAULT 30.00,
    notes TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_car_partners_active (is_active, last_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS partner_payouts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    partner_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    bookings_count INT NOT NULL DEFAULT 0,
    method ENUM('mpesa','bank','cash') NOT NULL DEFAULT 'mpesa',
    reference VARCHAR(60) NULL,
    notes VARCHAR(255) NULL,
    paid_at DATETIME NOT NULL,
    created_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_partner_payouts_partner FOREIGN KEY (partner_id) REFERENCES car_partners(id),
    CONSTRAINT fk_partner_payouts_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    KEY idx_partner_payouts_partner (partner_id, paid_at)
) ENGINE=InnoDB;

SET @db := DATABASE();

-- cars.partner_id / cars.partner_commission_pct
SET @sql := IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='cars' AND COLUMN_NAME='partner_id'),
  'SELECT 1',
  'ALTER TABLE cars ADD COLUMN partner_id INT NULL AFTER category_id, ADD COLUMN partner_commission_pct DECIMAL(5,2) NULL AFTER partner_id, ADD CONSTRAINT fk_cars_partner FOREIGN KEY (partner_id) REFERENCES car_partners(id) ON DELETE SET NULL');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- bookings snapshot columns
SET @sql := IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='bookings' AND COLUMN_NAME='partner_id'),
  'SELECT 1',
  'ALTER TABLE bookings ADD COLUMN partner_id INT NULL AFTER car_id, ADD COLUMN partner_commission_pct DECIMAL(5,2) NULL AFTER partner_id, ADD COLUMN chauffeur_amount DECIMAL(10,2) NULL AFTER total_price, ADD COLUMN partner_payout_id INT NULL AFTER partner_commission_pct, ADD CONSTRAINT fk_bookings_partner FOREIGN KEY (partner_id) REFERENCES car_partners(id), ADD CONSTRAINT fk_bookings_partner_payout FOREIGN KEY (partner_payout_id) REFERENCES partner_payouts(id), ADD INDEX idx_bookings_partner_status (partner_id, status, partner_payout_id)');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Permission: only owners by default (grant it to other roles in Admin -> Team -> Roles)
INSERT IGNORE INTO permissions (name, description) VALUES ('partners.manage', 'Manage partner cars and payouts');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.name = 'super_admin' AND p.name = 'partners.manage';
