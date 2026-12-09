-- Team alerts: several admin emails/SMS numbers + a Telegram group.
-- Configure in Admin -> Settings -> Notifications.
ALTER TABLE notification_logs MODIFY channel ENUM('email','sms','whatsapp','telegram') NOT NULL;

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value) VALUES
('notifications', 'telegram_enabled', '0'),
('notifications', 'telegram_chat_id', '');

-- The seeded placeholder number is not a real phone; clear it so no SMS
-- is attempted to it.
UPDATE settings SET setting_value = ''
 WHERE setting_group = 'notifications' AND setting_key = 'admin_notification_phone' AND setting_value = '254700000000';
