-- Keyword targeting pass (Dec 2026), based on the Ahrefs keyword list and the
-- AIOSEO audit. Targets: "car hire nairobi", "car hire mombasa",
-- "self drive car hire nairobi", "car hire kenya", "4x4 car hire nairobi
-- (airport)", "car hire services nairobi". Titles kept under 60 characters.
--
-- NOTE: the UPDATEs overwrite any wording edited in Admin -> SEO Pages /
-- Settings for these rows. Everything stays editable from Admin afterwards.

-- Home page: title was 64 chars and did not contain "car hire nairobi".
UPDATE settings SET setting_value = 'Car Hire Nairobi & Mombasa | Self Drive Kenya | Big Kahuna'
 WHERE setting_group = 'seo' AND setting_key = 'home_title';
UPDATE settings SET setting_value = 'Car hire in Nairobi and Mombasa from Big Kahuna. Self-drive and chauffeur cars, SUVs and 4x4s, JKIA pickup, M-Pesa payment. Book online in minutes.'
 WHERE setting_group = 'seo' AND setting_key = 'home_description';

-- Home H1 was "Drive your journey. Explore Kenya." (no keyword at all).
UPDATE settings SET setting_value = 'Car Hire in Nairobi & Mombasa.'
 WHERE setting_group = 'website' AND setting_key = 'hero_title';
UPDATE settings SET setting_value = 'Self-drive or with a driver.'
 WHERE setting_group = 'website' AND setting_key = 'hero_title_accent';
UPDATE settings SET setting_value = 'Affordable self-drive and chauffeur car hire across Kenya, from Nairobi city trips and JKIA pickups to Coast holidays and upcountry road trips.'
 WHERE setting_group = 'website' AND setting_key = 'hero_lead';

-- Nairobi: the money page ("car hire nairobi", Medium KD, >1000/mo).
UPDATE seo_pages SET
  title = 'Car Hire Nairobi | Self Drive & Chauffeur Hire | Big Kahuna',
  meta_description = 'Car hire in Nairobi for business, holidays and JKIA airport trips. Self-drive and chauffeur cars, SUVs and 4x4s. Pay by M-Pesa and book online today.',
  h1 = 'Car Hire in Nairobi',
  intro = 'Looking for car hire in Nairobi? Big Kahuna offers self-drive car hire and chauffeur-driven car hire services in Nairobi, with pickup around the CBD, Westlands, Kilimani, Karen and JKIA. Compare cars, SUVs and 4x4s, check daily rates and book online.'
WHERE page_key = 'locations/nairobi';

UPDATE seo_pages SET
  title = 'Car Hire Mombasa | Self Drive & Airport Pickup | Big Kahuna',
  meta_description = 'Car hire in Mombasa for beach holidays, business and Moi Airport arrivals. Self-drive and chauffeur cars, SUVs and vans. Pay by M-Pesa, book online.',
  h1 = 'Car Hire in Mombasa',
  intro = 'Planning a trip to the Coast? Big Kahuna offers car hire in Mombasa, including self-drive car hire and chauffeur-driven hire, with pickup in Mombasa CBD, Nyali, Bamburi and at Moi International Airport by arrangement.'
WHERE page_key = 'locations/mombasa';

UPDATE seo_pages SET
  title = 'Self Drive Car Hire Nairobi & Mombasa | Big Kahuna',
  meta_description = 'Self-drive car hire in Nairobi and Mombasa. Economy cars, SUVs and 4x4s with clear daily rates, M-Pesa payment and 24/7 support. Book online.',
  h1 = 'Self Drive Car Hire in Nairobi & Mombasa'
WHERE page_key = 'services/self-drive';

UPDATE seo_pages SET
  title = '4x4 Car Hire Nairobi & JKIA | Safari Vehicles | Big Kahuna',
  meta_description = '4x4 car hire in Nairobi with JKIA airport pickup by arrangement. SUVs and 4x4s for safari, upcountry and road trips. Self-drive or with a driver.',
  h1 = '4x4 Car Hire in Nairobi'
WHERE page_key = 'services/4x4-hire';

UPDATE seo_pages SET
  title = 'Car Hire JKIA | Nairobi Airport Car Rental | Big Kahuna'
WHERE page_key = 'airports/jkia';

-- New towns from the keyword list. Created INACTIVE on purpose: switch each
-- on in Admin -> SEO Pages only if you really deliver/collect there, and add
-- a local paragraph first. Thin "doorway" pages for towns you don't serve
-- hurt rankings instead of helping.
INSERT IGNORE INTO seo_pages
(page_key,page_type,name,slug,title,meta_description,h1,intro,areas_json,is_active,is_indexable,sort_order)
VALUES
('locations/thika','location','Thika','thika','Car Hire Thika | Self Drive & Chauffeur | Big Kahuna','Car hire in Thika for business, family and upcountry travel. Self-drive and chauffeur-driven cars, SUVs and 4x4s from Big Kahuna. Book online.','Car Hire in Thika','Need car hire in Thika? Arrange a self-drive or chauffeur-driven vehicle for Thika town, Juja, Ruiru and trips along the Thika Superhighway.','["Thika","Juja","Ruiru","Kenol"]',0,1,30),
('locations/nakuru','location','Nakuru','nakuru','Car Hire Nakuru | Self Drive & Chauffeur | Big Kahuna','Car hire in Nakuru for business, Lake Nakuru trips and Rift Valley travel. Self-drive and chauffeur cars, SUVs and 4x4s. Book online with Big Kahuna.','Car Hire in Nakuru','Travelling to Nakuru or the Rift Valley? Arrange self-drive or chauffeur-driven car hire for Nakuru town, Naivasha and Lake Nakuru National Park.','["Nakuru","Naivasha","Lake Nakuru"]',0,1,40),
('locations/kisumu','location','Kisumu','kisumu','Car Hire Kisumu | Self Drive & Chauffeur | Big Kahuna','Car hire in Kisumu for business, Lake Victoria trips and Western Kenya travel. Self-drive and chauffeur cars, SUVs and 4x4s. Book with Big Kahuna.','Car Hire in Kisumu','Heading to Kisumu? Arrange self-drive or chauffeur-driven car hire for Kisumu city, Kisumu Airport arrivals and travel around Western Kenya.','["Kisumu","Kisumu Airport","Kakamega"]',0,1,50);
