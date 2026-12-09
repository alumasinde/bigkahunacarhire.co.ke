-- Partner agreement details: the owner's ID, KRA PIN and address, plus the
-- agreement start date and payout cycle. Admin -> Partners -> Agreement
-- fills the printable agreement from these and the partner's cars.

SET @db := DATABASE();

SET @sql := IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='car_partners' AND COLUMN_NAME='id_number'),
  'SELECT 1',
  'ALTER TABLE car_partners ADD COLUMN id_number VARCHAR(30) NULL AFTER email, ADD COLUMN kra_pin VARCHAR(20) NULL AFTER id_number, ADD COLUMN address VARCHAR(255) NULL AFTER kra_pin, ADD COLUMN agreement_start DATE NULL AFTER default_commission_pct, ADD COLUMN payout_cycle ENUM(''weekly'',''biweekly'',''monthly'') NOT NULL DEFAULT ''monthly'' AFTER agreement_start');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
