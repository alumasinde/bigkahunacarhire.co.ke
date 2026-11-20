-- Content cleanup for fleet copy.
-- Fixes the two shortest search snippets, a stray space in a car name,
-- and a missing space in the LC200 meta title.

UPDATE cars
SET description = 'Rugged, comfortable 4x4 with seven seats and automatic transmission — ideal for safaris, upcountry roads and family trips across Kenya.',
    meta_description = 'Hire a Toyota Land Cruiser Prado 4x4 in Kenya for safaris, upcountry travel and family trips. Seven seats, automatic transmission and diesel power.'
WHERE slug = 'toyota-land-cruiser-prado';

UPDATE cars
SET name = 'Nissan X-Trail',
    meta_description = 'Hire a Nissan X-Trail SUV in Nairobi for city runs and upcountry trips. Five seats, automatic transmission and a spacious, comfortable cabin.'
WHERE slug = 'nissan-x-trail';

UPDATE cars
SET meta_title = 'Toyota Land Cruiser V8 | Big Kahuna Car Hire'
WHERE slug = 'toyota-land-cruiser-v8-lc200';
