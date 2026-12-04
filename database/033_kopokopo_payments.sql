-- =========================================================
-- 033 — Kopo Kopo replaces Paystack
--
-- Customers now pay by M-Pesa STK Push through Kopo Kopo (K2 Connect).
-- The payment settings move from the old "paystack" group to a new
-- "payments" group, keeping the deposit percentage and the on/off switch
-- you had. The Paystack-only settings (channels, label) are removed.
--
-- Existing payment rows, including completed Paystack payments, are kept
-- unchanged for your records; they show as "Paystack (old)" in the admin.
--
-- Safe to re-run: INSERT IGNORE + DELETE.
-- =========================================================

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value)
SELECT 'payments', 'enabled', COALESCE(
    (SELECT setting_value FROM (SELECT setting_value FROM settings WHERE setting_group = 'paystack' AND setting_key = 'enabled' LIMIT 1) AS p), '1');

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value)
SELECT 'payments', 'deposit_percentage', COALESCE(
    (SELECT setting_value FROM (SELECT setting_value FROM settings WHERE setting_group = 'paystack' AND setting_key = 'deposit_percentage' LIMIT 1) AS p), '30');

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value)
VALUES ('payments', 'checkout_description', 'Pay with M-Pesa: we send a payment prompt to your phone and you enter your M-Pesa PIN to confirm.');

DELETE FROM settings WHERE setting_group = 'paystack';

-- Privacy policy and terms: name the new payment provider. Only the exact
-- default sentences are replaced; edited wording is left alone.
UPDATE settings
SET setting_value = REPLACE(setting_value,
    'Online payments are processed through Paystack. Big Kahuna Car Hire does not store your full card number or payment authentication credentials on our own servers.',
    'Online payments are made by M-Pesa through our payment provider, Kopo Kopo. You enter your M-Pesa PIN only on your own phone; Big Kahuna Car Hire never sees or stores it. We receive the payment confirmation (M-Pesa receipt number, amount, phone number and name) to match the payment to your booking.')
WHERE setting_group = 'legal' AND setting_key = 'privacy_policy';

UPDATE settings
SET setting_value = REPLACE(setting_value,
    'Where online payment is available, payments are processed through Paystack.',
    'Where online payment is available, payments are made by M-Pesa through our payment provider, Kopo Kopo.')
WHERE setting_group = 'legal' AND setting_key = 'terms_of_service';

SELECT 'Payment settings moved to Kopo Kopo (M-Pesa).' AS status;
