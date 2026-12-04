-- =========================================================
-- 031 — "Draft" status for cars
--
-- A draft car is visible only in the admin (with a preview of its page).
-- It is hidden from the fleet, homepage, booking form, search results,
-- sitemap and its public page returns "not found" until it is set to
-- Available. Existing cars are unchanged.
-- =========================================================

ALTER TABLE cars
    MODIFY status ENUM('available','booked','maintenance','retired','draft') NOT NULL DEFAULT 'available';

SELECT 'Draft status added for cars.' AS status;
