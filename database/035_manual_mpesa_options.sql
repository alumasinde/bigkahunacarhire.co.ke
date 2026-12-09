-- Manual M-Pesa without any API: customers pay a Till, Paybill or phone
-- number and submit the M-Pesa code for staff to verify.
-- Configure in Admin -> Settings -> Payments -> Manual M-Pesa.
INSERT IGNORE INTO settings (setting_group, setting_key, setting_value) VALUES
('mpesa', 'manual_type', 'phone'),
('mpesa', 'manual_account', '');
