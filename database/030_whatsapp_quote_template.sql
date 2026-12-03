-- =========================================================
-- 030 — WhatsApp template for "your quote is ready"
--
-- Sent (Cloud API only, to customers who opted in to WhatsApp) when the team
-- sets the price on a quote-request booking. Create and get this template
-- approved in Meta Business Manager with 4 body parameters, in this order:
--   {{1}} first name   {{2}} booking reference   {{3}} vehicle   {{4}} quoted total
-- Clear the value in Admin -> Settings -> Notifications to stop sending it.
-- =========================================================

INSERT IGNORE INTO settings (setting_group, setting_key, setting_value) VALUES
('notifications', 'whatsapp_template_quote_ready', 'quote_ready');

SELECT 'WhatsApp quote_ready template setting added.' AS status;
