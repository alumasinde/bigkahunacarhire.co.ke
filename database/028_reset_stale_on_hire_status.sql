-- =========================================================
-- 028 — Reset stale "booked" (on hire) car statuses
--
-- cars.status = 'booked' means the car is physically out on hire. It is set
-- by the handover checkout and cleared by the handover return. Cars marked
-- 'booked' by hand or by seed data, with no rental in progress, would
-- otherwise show as booked forever. Only cars with no 'ongoing' booking
-- are reset.
-- =========================================================

UPDATE cars c
SET c.status = 'available'
WHERE c.status = 'booked'
  AND NOT EXISTS (
      SELECT 1 FROM bookings b
      WHERE b.car_id = c.id AND b.status = 'ongoing'
  );

SELECT 'Stale on-hire statuses reset.' AS status;
