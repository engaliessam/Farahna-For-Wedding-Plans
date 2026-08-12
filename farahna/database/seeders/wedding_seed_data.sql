-- =====================================================================
-- Farahna — Wedding Services Marketplace · Test / Seed Data (MySQL 8.0+)
-- Deliverable 5 of 7 · Egypt market (EGP)
-- ---------------------------------------------------------------------
-- Assumes the schema defined in Deliverable 2 has already been migrated
-- (Laravel migrations). This script populates every core entity with
-- realistic data and deliberate edge cases for QA. Safe to re-run:
-- it clears the seeded tables first.
--
-- Passwords below are bcrypt hashes of the literal: password
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
START TRANSACTION;

-- Clear (child-first not required while FK checks are off)
TRUNCATE TABLE notifications;
TRUNCATE TABLE vendor_status_logs;
TRUNCATE TABLE campaigns;
TRUNCATE TABLE payout_invoices;
TRUNCATE TABLE commission_records;
TRUNCATE TABLE commission_agreements;
TRUNCATE TABLE favorites;
TRUNCATE TABLE reviews;
TRUNCATE TABLE bookings;
TRUNCATE TABLE inquiries;
TRUNCATE TABLE availability_slots;
TRUNCATE TABLE media;
TRUNCATE TABLE package_services;
TRUNCATE TABLE packages;
TRUNCATE TABLE services;
TRUNCATE TABLE food_beverage_packages;
TRUNCATE TABLE venue_amenities;
TRUNCATE TABLE amenities;
TRUNCATE TABLE venues;
TRUNCATE TABLE vendors;
TRUNCATE TABLE vendor_categories;
TRUNCATE TABLE users;
TRUNCATE TABLE areas;
TRUNCATE TABLE cities;
TRUNCATE TABLE governorates;

-- =====================================================================
-- GEOGRAPHY
-- =====================================================================
INSERT INTO governorates (id, name_en, name_ar, slug, is_active) VALUES
(1,'Cairo','القاهرة','cairo',1),
(2,'Giza','الجيزة','giza',1),
(3,'Alexandria','الإسكندرية','alexandria',1),
(4,'Matrouh','مطروح','matrouh',1);

INSERT INTO cities (id, governorate_id, name_en, name_ar, slug, is_active) VALUES
(1,1,'Cairo','القاهرة','cairo-city',1),
(2,2,'Giza','الجيزة','giza-city',1),
(3,3,'Alexandria','الإسكندرية','alexandria-city',1),
(4,4,'Sidi Abdel Rahman','سيدي عبد الرحمن','sidi-abdel-rahman',1);

INSERT INTO areas (id, city_id, name_en, name_ar, slug, latitude, longitude, is_active) VALUES
(1,1,'Zamalek','الزمالك','zamalek',30.0610000,31.2190000,1),
(2,1,'Maadi','المعادي','maadi',29.9600000,31.2590000,1),
(3,1,'Heliopolis','مصر الجديدة','heliopolis',30.0900000,31.3230000,1),
(4,1,'Nasr City','مدينة نصر','nasr-city',30.0560000,31.3300000,1),
(5,1,'New Cairo — Fifth Settlement','التجمع الخامس','new-cairo-fifth-settlement',30.0074000,31.4913000,1),
(6,2,'Sheikh Zayed','الشيخ زايد','sheikh-zayed',30.0411000,30.9760000,1),
(7,2,'6th of October','السادس من أكتوبر','6th-of-october',29.9390000,30.9140000,1),
(8,2,'Mohandessin','المهندسين','mohandessin',30.0540000,31.2000000,1),
(9,3,'Smouha','سموحة','smouha',31.2130000,29.9450000,1),
(10,3,'Sidi Bishr','سيدي بشر','sidi-bishr',31.2620000,30.0130000,1),
(11,4,'Marassi','مراسي','marassi',30.9712000,28.7160000,1),
(12,4,'Marina','مارينا','marina',30.8300000,28.9500000,1);

-- =====================================================================
-- CATEGORIES
-- =====================================================================
INSERT INTO vendor_categories (id, slug, name_en, name_ar, icon, sort_order) VALUES
(1,'hall','Wedding Halls','قاعات أفراح','venue',1),
(2,'makeup','Makeup Artists','خبراء مكياج','makeup',2),
(3,'photography','Photographers','مصورون','camera',3),
(4,'dress','Dress Stores','محلات فساتين','dress',4);

-- =====================================================================
-- USERS  (1-2 staff, 10-14 customers, 20-33 vendor owners)
-- =====================================================================
INSERT INTO users (id, name, email, phone, password, role, locale, phone_verified_at, email_verified_at, status, created_at) VALUES
(1,'Platform Admin','admin@farahna.eg','+201000000001','$2y$10$abcdefghijklmnopqrstuv','admin','en','2026-01-01 09:00:00','2026-01-01 09:00:00','active','2026-01-01 09:00:00'),
(2,'Salma PR','pr@farahna.eg','+201000000002','$2y$10$abcdefghijklmnopqrstuv','pr_agent','ar','2026-01-01 09:00:00','2026-01-01 09:00:00','active','2026-01-01 09:00:00'),
-- Customers
(10,'Mariam Hassan','mariam@example.com','+201001234567','$2y$10$abcdefghijklmnopqrstuv','customer','ar','2026-05-02 12:00:00',NULL,'active','2026-05-02 12:00:00'),
(11,'Omar Khaled','omar.k@example.com','+201007654321','$2y$10$abcdefghijklmnopqrstuv','customer','en','2026-05-10 18:30:00','2026-05-10 18:35:00','active','2026-05-10 18:30:00'),
(12,'Nourhan Adel','nourhan@example.com','+201112223334','$2y$10$abcdefghijklmnopqrstuv','customer','ar','2026-05-15 10:00:00',NULL,'active','2026-05-15 10:00:00'),
(13,'Youssef Tarek',NULL,'+201224445556','$2y$10$abcdefghijklmnopqrstuv','customer','ar',NULL,NULL,'active','2026-06-01 20:00:00'), -- edge: phone-only, unverified
(14,'Habiba Sherif','habiba.s@example.com','+201335556667','$2y$10$abcdefghijklmnopqrstuv','customer','en','2026-06-05 14:00:00','2026-06-05 14:05:00','active','2026-06-05 14:00:00'),
-- Vendor owners
(20,'Karim Fouad','karim@marassivenue.eg','+201450000020','$2y$10$abcdefghijklmnopqrstuv','vendor','en','2026-02-01 09:00:00','2026-02-01 09:00:00','active','2026-02-01 09:00:00'),
(21,'Dina Samir','dina@royalgarden.eg','+201450000021','$2y$10$abcdefghijklmnopqrstuv','vendor','ar','2026-02-03 09:00:00',NULL,'active','2026-02-03 09:00:00'),
(22,'Hany Naguib','hany@nilepearl.eg','+201450000022','$2y$10$abcdefghijklmnopqrstuv','vendor','en','2026-02-04 09:00:00',NULL,'active','2026-02-04 09:00:00'),
(23,'Mona Adel','mona@crystalballroom.eg','+201450000023','$2y$10$abcdefghijklmnopqrstuv','vendor','ar','2026-01-20 09:00:00',NULL,'active','2026-01-20 09:00:00'),
(24,'Tamer Lotfy','tamer@palacehall.eg','+201450000024','$2y$10$abcdefghijklmnopqrstuv','vendor','ar',NULL,NULL,'active','2026-06-08 09:00:00'),
(25,'Lamsa Studio','lamsa@makeup.eg','+201450000025','$2y$10$abcdefghijklmnopqrstuv','vendor','ar','2026-02-10 09:00:00',NULL,'active','2026-02-10 09:00:00'),
(26,'Nour Galal','nour@glow.eg','+201450000026','$2y$10$abcdefghijklmnopqrstuv','vendor','ar','2026-02-12 09:00:00',NULL,'active','2026-02-12 09:00:00'),
(27,'Mariam Adel','mariam@adelmakeup.eg','+201450000027','$2y$10$abcdefghijklmnopqrstuv','vendor','ar','2026-06-09 09:00:00',NULL,'active','2026-06-09 09:00:00'),
(28,'Seif Mansour','seif@lumiere.eg','+201450000028','$2y$10$abcdefghijklmnopqrstuv','vendor','en','2026-02-15 09:00:00','2026-02-15 09:00:00','active','2026-02-15 09:00:00'),
(29,'Aya Hassan','aya@cadre.eg','+201450000029','$2y$10$abcdefghijklmnopqrstuv','vendor','ar','2026-02-18 09:00:00',NULL,'active','2026-02-18 09:00:00'),
(30,'Studio Noor','noor@studionoor.eg','+201450000030','$2y$10$abcdefghijklmnopqrstuv','vendor','ar','2026-02-20 09:00:00',NULL,'suspended','2026-02-20 09:00:00'),
(31,'Yasmine Adly','yasmine@atelier.eg','+201450000031','$2y$10$abcdefghijklmnopqrstuv','vendor','en','2026-02-22 09:00:00',NULL,'active','2026-02-22 09:00:00'),
(32,'Laila Mostafa','laila@lasposa.eg','+201450000032','$2y$10$abcdefghijklmnopqrstuv','vendor','ar','2026-02-25 09:00:00',NULL,'active','2026-02-25 09:00:00'),
(33,'Bella Rentals','bella@bellabridal.eg','+201450000033','$2y$10$abcdefghijklmnopqrstuv','vendor','ar','2026-03-01 09:00:00',NULL,'active','2026-03-01 09:00:00');

-- =====================================================================
-- VENDORS  (halls 100-104, makeup 110-112, photo 120-122, dress 130-132)
-- =====================================================================
INSERT INTO vendors (id,user_id,category_id,area_id,business_name,slug,tagline,description,logo_url,cover_image_url,address_line,latitude,longitude,phone,whatsapp,email,instagram,established_year,experience_years,status,verification_status,is_featured,min_price,max_price,currency,avg_rating,reviews_count,profile_completeness,published_at,created_at) VALUES
(100,20,1,11,'Marassi Beach Venue','marassi-beach-venue','Beachfront weddings on the North Coast','A premium beachfront venue at Marassi with sunset ceremonies and indoor ballroom backup.',NULL,'https://cdn.farahna.eg/v/100/cover.jpg','Marassi, Sidi Abdel Rahman',30.9712000,28.7160000,'+20453200111','+201007654321','book@marassivenue.eg','marassivenue',2018,8,'active','verified',1,180000.00,650000.00,'EGP',4.70,3,95,'2026-02-05 10:00:00','2026-02-01 09:00:00'),
(101,21,1,5,'Royal Garden Hall','royal-garden-hall','Garden ceremonies in New Cairo','Lush garden venue with indoor backup hall, ideal for 100-350 guests.',NULL,'https://cdn.farahna.eg/v/101/cover.jpg','South 90th St, Fifth Settlement',30.0074000,31.4913000,'+20226180222','+201450000021','events@royalgarden.eg','royalgardenhall',2015,11,'active','verified',0,120000.00,480000.00,'EGP',4.50,2,90,'2026-02-06 10:00:00','2026-02-03 09:00:00'),
(102,22,1,1,'Nile Pearl Ballroom','nile-pearl-ballroom','Nile-view evening weddings in Zamalek','An elegant Nile-view ballroom for refined evening receptions.',NULL,'https://cdn.farahna.eg/v/102/cover.jpg','Corniche El Nil, Zamalek',30.0610000,31.2190000,'+20227350333','+201450000022','reserve@nilepearl.eg','nilepearl',2012,14,'active','verified',1,150000.00,600000.00,'EGP',4.80,2,92,'2026-02-07 10:00:00','2026-02-04 09:00:00'),
(103,23,1,7,'Crystal Ballroom October','crystal-ballroom-october','Grand indoor ballroom for 600+','Large pillarless ballroom in 6th of October for grand weddings.',NULL,'https://cdn.farahna.eg/v/103/cover.jpg','Central Axis, 6th of October',29.9390000,30.9140000,'+20238200444','+201450000023','sales@crystalballroom.eg','crystalballroom',2010,16,'active','verified',0,200000.00,720000.00,'EGP',4.30,2,88,'2026-01-25 10:00:00','2026-01-20 09:00:00'),
(104,24,1,4,'Palace Hall Nasr City','palace-hall-nasr-city','Classic hotel ballroom','Classic mid-size hotel ballroom — awaiting verification.',NULL,'https://cdn.farahna.eg/v/104/cover.jpg','Abbas El Akkad, Nasr City',30.0560000,31.3300000,'+20226700555','+201450000024','info@palacehall.eg','palacehall',2009,17,'pending','unverified',0,90000.00,300000.00,'EGP',0.00,0,55,NULL,'2026-06-08 09:00:00'),
-- Makeup
(110,25,2,5,'Lamsa Makeup','lamsa-makeup','Bridal & engagement makeup, home service','Soft-glam bridal specialist offering studio and at-home service across Cairo.',NULL,'https://cdn.farahna.eg/v/110/cover.jpg','Fifth Settlement, New Cairo',30.0074000,31.4913000,'+201450000025','+201450000025','book@lamsa.eg','lamsa.makeup',2019,7,'active','verified',1,5000.00,30000.00,'EGP',4.90,2,93,'2026-02-12 10:00:00','2026-02-10 09:00:00'),
(111,26,2,8,'Glow by Nour','glow-by-nour','Modern bridal artistry','Contemporary bridal and party makeup in Mohandessin.',NULL,'https://cdn.farahna.eg/v/111/cover.jpg','Gameat El Dewal, Mohandessin',30.0540000,31.2000000,'+201450000026','+201450000026','hello@glow.eg','glow.bynour',2020,6,'active','verified',0,4000.00,22000.00,'EGP',4.40,1,85,'2026-02-14 10:00:00','2026-02-12 09:00:00'),
(112,27,2,9,'Mariam Adel Makeup','mariam-adel-makeup','Alexandria bridal makeup','New Alexandria-based bridal artist building a portfolio.',NULL,'https://cdn.farahna.eg/v/112/cover.jpg','Smouha, Alexandria',31.2130000,29.9450000,'+201450000027','+201450000027','mariam@adelmakeup.eg','mariamadel.mua',2024,2,'active','unverified',0,3500.00,15000.00,'EGP',0.00,0,60,'2026-06-10 10:00:00','2026-06-09 09:00:00'),
-- Photography
(120,28,3,5,'Lumière Studio','lumiere-studio','Cinematic wedding photography & film','Cinematic stills, video, and drone coverage with same-day edits.',NULL,'https://cdn.farahna.eg/v/120/cover.jpg','Fifth Settlement, New Cairo',30.0074000,31.4913000,'+201450000028','+201450000028','book@lumiere.eg','lumiere.studio',2017,9,'active','verified',1,25000.00,150000.00,'EGP',4.80,2,96,'2026-02-16 10:00:00','2026-02-15 09:00:00'),
(121,29,3,6,'Cadre Photography','cadre-photography','Documentary wedding storytelling','Candid, documentary-style coverage of your day.',NULL,'https://cdn.farahna.eg/v/121/cover.jpg','Sheikh Zayed',30.0411000,30.9760000,'+201450000029','+201450000029','aya@cadre.eg','cadre.photo',2019,7,'active','verified',0,18000.00,90000.00,'EGP',4.60,1,88,'2026-02-19 10:00:00','2026-02-18 09:00:00'),
(122,30,3,3,'Studio Noor','studio-noor','Classic portraiture','Suspended pending content review.',NULL,'https://cdn.farahna.eg/v/122/cover.jpg','Heliopolis',30.0900000,31.3230000,'+201450000030','+201450000030','noor@studionoor.eg','studio.noor',2016,10,'suspended','verified',0,15000.00,70000.00,'EGP',3.90,1,80,'2026-02-22 10:00:00','2026-02-20 09:00:00'),
-- Dress stores
(130,31,4,1,'Atelier Yasmine','atelier-yasmine','Couture rental & purchase','Designer wedding dresses for rent or purchase, in-house alterations.',NULL,'https://cdn.farahna.eg/v/130/cover.jpg','26th July St, Zamalek',30.0610000,31.2190000,'+201450000031','+201450000031','atelier@yasmine.eg','atelier.yasmine',2014,12,'active','verified',1,10000.00,180000.00,'EGP',4.70,1,94,'2026-02-24 10:00:00','2026-02-22 09:00:00'),
(131,32,4,5,'La Sposa Cairo','la-sposa-cairo','Imported couture gowns (purchase)','Curated imported couture gowns for purchase.',NULL,'https://cdn.farahna.eg/v/131/cover.jpg','Cairo Festival City, New Cairo',30.0074000,31.4913000,'+201450000032','+201450000032','hello@lasposa.eg','lasposa.cairo',2018,8,'active','verified',0,40000.00,250000.00,'EGP',4.50,1,90,'2026-02-27 10:00:00','2026-02-25 09:00:00'),
(132,33,4,9,'Bella Bridal Rentals','bella-bridal-rentals','Affordable dress rentals — Alexandria','Budget-friendly bridal rentals with a wide size range.',NULL,'https://cdn.farahna.eg/v/132/cover.jpg','Smouha, Alexandria',31.2130000,29.9450000,'+201450000033','+201450000033','rent@bellabridal.eg','bella.bridal',2021,5,'active','verified',0,8000.00,45000.00,'EGP',4.20,1,82,'2026-03-03 10:00:00','2026-03-01 09:00:00');

-- =====================================================================
-- VENUES (hall detail)
-- =====================================================================
INSERT INTO venues (id,vendor_id,total_area_sqm,indoor_area_sqm,outdoor_area_sqm,seated_capacity,standing_capacity,min_capacity,setting_type,has_indoor,has_outdoor,daytime_available,evening_available,availability_status,chairs_count,tables_count,furniture_style,lighting_options,has_stage,has_sound_system,has_bridal_suite,air_conditioned,generator_backup,parking_capacity,valet_parking,catering_type,serves_alcohol) VALUES
(1,100,1800,600,1200,450,700,150,'beachfront',1,1,1,1,'limited',500,60,'Chiavari white','chandelier,uplighting,led_dancefloor,fairy_lights',1,1,1,1,1,200,1,'in_house',0),
(2,101,1200,300,900,350,500,100,'garden',1,1,1,1,'available',400,45,'Tiffany gold','chandelier,uplighting,fairy_lights',1,1,1,1,1,120,1,'both',0),
(3,102,800,800,0,250,350,80,'nile_view',1,0,0,1,'available',300,30,'Royal upholstered','chandelier,uplighting,spotlights',1,1,1,1,1,40,1,'in_house',1), -- edge: evening only, serves alcohol
(4,103,1500,1500,0,600,900,200,'indoor_ballroom',1,0,1,1,'limited',700,80,'Chiavari gold','chandelier,uplighting,led_dancefloor,stage_lighting',1,1,1,1,1,250,1,'in_house',0),
(5,104,1000,700,300,300,450,100,'hotel',1,1,1,1,'available',350,40,'Classic banquet','chandelier,uplighting',0,1,1,1,0,80,0,'in_house',0); -- edge: no stage, no generator, no valet (pending vendor)

-- =====================================================================
-- AMENITIES + venue pivot
-- =====================================================================
INSERT INTO amenities (id,name_en,name_ar,`group`,applies_to,icon) VALUES
(1,'Wheelchair access','وصول لذوي الاحتياجات','accessibility','all','wheelchair'),
(2,'Prayer room','مصلى','facility','hall','prayer'),
(3,'Kids area','منطقة أطفال','facility','hall','kids'),
(4,'Outdoor terrace','تراس خارجي','facility','hall','terrace'),
(5,'Smoking area','منطقة تدخين','facility','hall','smoking'),
(6,'In-house DJ','دي جي','service','hall','dj'),
(7,'Wi-Fi','واي فاي','technology','all','wifi'),
(8,'Fireworks allowed','مسموح بالألعاب النارية','service','hall','fireworks');

INSERT INTO venue_amenities (venue_id,amenity_id,value) VALUES
(1,1,NULL),(1,4,NULL),(1,6,NULL),(1,7,NULL),(1,8,'Beach only'),
(2,1,NULL),(2,3,NULL),(2,4,NULL),(2,6,NULL),(2,7,NULL),
(3,1,NULL),(3,6,NULL),(3,7,NULL),
(4,1,NULL),(4,2,NULL),(4,3,NULL),(4,6,NULL),(4,7,NULL),
(5,1,NULL),(5,2,NULL),(5,7,NULL);

-- =====================================================================
-- FOOD & BEVERAGE PACKAGES (halls)
-- =====================================================================
INSERT INTO food_beverage_packages (id,venue_id,name,type,price_per_person,min_persons,menu_description,includes_soft_drinks,includes_service,is_active) VALUES
(1,1,'Silver Buffet','buffet',950.00,150,'International buffet, 5 mains, dessert station',1,1,1),
(2,1,'Gold Plated','plated',1450.00,100,'3-course plated dinner with premium mains',1,1,1),
(3,2,'Garden Buffet','buffet',800.00,100,'Egyptian & international buffet',1,1,1),
(4,2,'Cocktail Reception','cocktail',600.00,80,'Standing cocktail with canapés',1,1,1),
(5,3,'Nile Plated Dinner','plated',1800.00,80,'Fine-dining 4-course menu',1,1,1),
(6,4,'Grand Buffet','buffet',1100.00,200,'Extensive buffet for large weddings',1,1,1),
(7,4,'Soft Drinks Only','soft_drinks_only',180.00,200,'Beverages only; external catering allowed via package',1,0,1),
(8,5,'Classic Buffet','buffet',700.00,100,'Standard hotel buffet',1,1,1);

-- =====================================================================
-- SERVICES (atomic offerings)
-- =====================================================================
INSERT INTO services (id,vendor_id,name,description,base_price,price_type,duration_minutes,is_addon,is_active,sort_order) VALUES
-- Makeup
(1,110,'Bridal Makeup (studio)','Full bridal soft glam at studio',12000.00,'fixed',120,0,1,1),
(2,110,'Bridal Makeup (home service)','At-home bridal makeup within Cairo',16000.00,'fixed',150,0,1,2),
(3,110,'Engagement Makeup','Engagement / katb el-kitab look',7000.00,'fixed',90,0,1,3),
(4,110,'Hair styling add-on','Updo or blowout',3000.00,'fixed',60,1,1,4),
(5,111,'Bridal Makeup','Modern bridal look',9000.00,'fixed',120,0,1,1),
(6,111,'Henna Night Makeup','Henna celebration glam',5000.00,'fixed',75,0,1,2),
(7,112,'Bridal Makeup','Bridal trial + day-of',6000.00,'fixed',120,0,1,1),
-- Photography
(8,120,'Wedding Day Coverage','10 hours, 2 photographers',60000.00,'fixed',600,0,1,1),
(9,120,'Cinematic Film','Highlight + full film',45000.00,'fixed',NULL,0,1,2),
(10,120,'Drone Coverage','Aerial stills & video',12000.00,'fixed',NULL,1,1,3),
(11,120,'Same-day Edit','Reception-night reel',15000.00,'fixed',NULL,1,1,4),
(12,121,'Documentary Coverage','8 hours candid coverage',35000.00,'fixed',480,0,1,1),
(13,121,'Engagement Session','2-hour pre-wedding shoot',8000.00,'per_session',120,0,1,2),
(14,122,'Classic Coverage','Studio + event coverage',30000.00,'fixed',480,0,1,1),
-- Dress
(15,130,'Couture Rental — Premium','3-day rental, premium gown',45000.00,'rent',NULL,0,1,1),
(16,130,'Couture Purchase','Made-to-measure couture',150000.00,'buy',NULL,0,1,2),
(17,130,'Alterations','In-house alteration package',5000.00,'fixed',NULL,1,1,3),
(18,131,'Imported Gown Purchase','Designer imported gown',95000.00,'buy',NULL,0,1,1),
(19,132,'Standard Rental','2-day rental',15000.00,'rent',NULL,0,1,1),
(20,132,'Premium Rental','2-day premium rental',28000.00,'rent',NULL,0,1,2);

-- =====================================================================
-- PACKAGES (reservation tiers / bundles)
-- =====================================================================
INSERT INTO packages (id,vendor_id,name,tier_level,description,price,price_type,currency,capacity_included,duration_hours,time_slot,day_type,inclusions,is_active,sort_order) VALUES
-- Marassi (100)
(1,100,'Daytime Beach Ceremony',1,'Daytime beachfront ceremony',180000.00,'fixed','EGP',200,5.0,'daytime','weekday','["Beach setup 5h","Basic sound","Seating 200"]',1,1),
(2,100,'Evening Beachfront',2,'Evening reception on the beach',320000.00,'fixed','EGP',300,6.0,'evening','weekend','["Venue 6h","Stage & lighting","Bridal suite","Seating 300"]',1,2),
(3,100,'Full-day Royal',3,'Full-day exclusive use',650000.00,'fixed','EGP',450,12.0,'full_day','weekend','["Exclusive venue 12h","Premium lighting","Bridal suite","Valet"]',1,3),
-- Royal Garden (101)
(4,101,'Garden Daytime',1,'Daytime garden ceremony',120000.00,'fixed','EGP',150,5.0,'daytime','weekday','["Garden 5h","Sound","Seating 150"]',1,1),
(5,101,'Garden Evening',2,'Evening garden reception',280000.00,'fixed','EGP',300,6.0,'evening','any','["Garden + hall backup","Lighting","Bridal suite"]',1,2),
(6,101,'Premium Weekend',3,'Premium weekend package',480000.00,'fixed','EGP',350,8.0,'evening','weekend','["Full venue 8h","Premium lighting","Valet","Fireworks"]',1,3),
-- Nile Pearl (102) — evening only
(7,102,'Intimate Evening',1,'Intimate Nile-view reception',150000.00,'fixed','EGP',120,5.0,'evening','weekday','["Ballroom 5h","Nile terrace","Sound"]',1,1),
(8,102,'Signature Evening',2,'Signature evening wedding',360000.00,'fixed','EGP',220,6.0,'evening','weekend','["Ballroom 6h","Premium lighting","Bridal suite","Bar service"]',1,2),
(9,102,'Grand Nile',3,'Grand Nile-view celebration',600000.00,'fixed','EGP',250,8.0,'evening','weekend','["Exclusive 8h","Full bar","Premium decor allowance"]',1,3),
-- Crystal (103)
(10,103,'Standard Ballroom',1,'Mid-size ballroom package',200000.00,'fixed','EGP',300,5.0,'any','weekday','["Ballroom 5h","Stage","Seating 300"]',1,1),
(11,103,'Grand Ballroom',2,'Large ballroom for 500',420000.00,'fixed','EGP',500,6.0,'evening','any','["Ballroom 6h","LED dancefloor","Bridal suite"]',1,2),
(12,103,'Royal 600',3,'Maximum-capacity package',720000.00,'fixed','EGP',600,8.0,'evening','weekend','["Full ballroom 8h","Premium lighting","Valet 250"]',1,3),
-- Palace (104, pending)
(13,104,'Classic Daytime',1,'Daytime classic package',90000.00,'fixed','EGP',150,5.0,'daytime','weekday','["Hall 5h","Sound","Seating 150"]',1,1),
(14,104,'Classic Evening',2,'Evening classic package',300000.00,'fixed','EGP',300,6.0,'evening','any','["Hall 6h","Lighting","Bridal suite"]',1,2),
-- Service-vendor bundles
(15,120,'Essential Wedding Film+Photo',1,'Photo + film bundle',95000.00,'fixed','EGP',NULL,10.0,'any','any','["Day coverage","Cinematic film","Online gallery"]',1,1),
(16,120,'Premium Cinematic',2,'Full premium bundle',150000.00,'fixed','EGP',NULL,12.0,'any','any','["Day coverage","Cinematic film","Drone","Same-day edit","Album"]',1,2),
(17,121,'Documentary Bundle',1,'Documentary + engagement',40000.00,'fixed','EGP',NULL,8.0,'any','any','["8h coverage","Engagement session","Gallery"]',1,1),
(18,110,'Bride Complete',1,'Bridal + engagement + hair',20000.00,'fixed','EGP',NULL,NULL,'any','any','["Bridal makeup","Engagement makeup","Hair styling"]',1,1);

INSERT INTO package_services (package_id,service_id,quantity) VALUES
(15,8,1),(15,9,1),
(16,8,1),(16,9,1),(16,10,1),(16,11,1),
(17,12,1),(17,13,1),
(18,1,1),(18,3,1),(18,4,1);

-- =====================================================================
-- MEDIA (polymorphic; subset per vendor)
-- =====================================================================
INSERT INTO media (id,mediable_type,mediable_id,type,url,thumbnail_url,caption,tag,is_cover,sort_order,width,height,moderation_status,created_at) VALUES
(1,'App\\\\Models\\\\Vendor',100,'image','https://cdn.farahna.eg/v/100/1.jpg','https://cdn.farahna.eg/v/100/1_t.jpg','Sunset beach setup','beachfront',1,1,1600,1067,'approved','2026-02-05 10:00:00'),
(2,'App\\\\Models\\\\Vendor',100,'image','https://cdn.farahna.eg/v/100/2.jpg','https://cdn.farahna.eg/v/100/2_t.jpg','Indoor ballroom','indoor',0,2,1600,1067,'approved','2026-02-05 10:00:00'),
(3,'App\\\\Models\\\\Vendor',100,'video','https://cdn.farahna.eg/v/100/tour.mp4',NULL,'Venue tour',NULL,0,3,NULL,NULL,'approved','2026-02-05 10:00:00'),
(4,'App\\\\Models\\\\Vendor',102,'image','https://cdn.farahna.eg/v/102/1.jpg','https://cdn.farahna.eg/v/102/1_t.jpg','Nile-view ballroom','nile_view',1,1,1600,1067,'approved','2026-02-07 10:00:00'),
(5,'App\\\\Models\\\\Vendor',120,'image','https://cdn.farahna.eg/v/120/1.jpg','https://cdn.farahna.eg/v/120/1_t.jpg','Cinematic bridal portrait','cinematic',1,1,1200,1500,'approved','2026-02-16 10:00:00'),
(6,'App\\\\Models\\\\Vendor',120,'video','https://cdn.farahna.eg/v/120/reel.mp4',NULL,'Highlight reel',NULL,0,2,NULL,NULL,'approved','2026-02-16 10:00:00'),
(7,'App\\\\Models\\\\Vendor',110,'image','https://cdn.farahna.eg/v/110/1.jpg','https://cdn.farahna.eg/v/110/1_t.jpg','Soft glam bridal','bridal',1,1,1200,1500,'approved','2026-02-12 10:00:00'),
(8,'App\\\\Models\\\\Vendor',130,'image','https://cdn.farahna.eg/v/130/1.jpg','https://cdn.farahna.eg/v/130/1_t.jpg','Couture gown','couture',1,1,1200,1600,'approved','2026-02-24 10:00:00'),
(9,'App\\\\Models\\\\Vendor',112,'image','https://cdn.farahna.eg/v/112/1.jpg','https://cdn.farahna.eg/v/112/1_t.jpg','Portfolio in progress','bridal',1,1,1200,1500,'pending','2026-06-09 10:00:00'); -- edge: pending moderation

-- =====================================================================
-- AVAILABILITY SLOTS (edge cases: booked, blocked, price overrides)
-- =====================================================================
INSERT INTO availability_slots (id,vendor_id,date,time_slot,status,price_override,note,created_at) VALUES
(1,100,'2026-09-10','evening','booked',NULL,NULL,'2026-06-01 09:00:00'),
(2,100,'2026-09-11','evening','available',360000.00,'Peak weekend','2026-06-01 09:00:00'),
(3,100,'2026-09-12','daytime','blocked',NULL,'Maintenance','2026-06-01 09:00:00'),
(4,100,'2026-09-12','evening','held',NULL,'Tentative hold','2026-06-01 09:00:00'),
(5,100,'2026-11-14','evening','available',NULL,NULL,'2026-06-01 09:00:00'),
(6,101,'2026-10-03','evening','available',300000.00,'Holiday surcharge','2026-06-02 09:00:00'),
(7,102,'2026-12-19','evening','booked',NULL,NULL,'2026-06-02 09:00:00'),
(8,103,'2026-11-14','evening','available',NULL,NULL,'2026-06-02 09:00:00'),
(9,120,'2026-11-14','full_day','booked',NULL,NULL,'2026-06-02 09:00:00'),
(10,110,'2026-11-14','full_day','available',NULL,NULL,'2026-06-02 09:00:00');

-- =====================================================================
-- INQUIRIES (various statuses)
-- =====================================================================
INSERT INTO inquiries (id,reference,user_id,vendor_id,package_id,event_type,event_date,time_slot,guest_count,budget_min,budget_max,message,contact_phone,status,assigned_admin_id,source,created_at) VALUES
(9001,'INQ-2026-09001',10,100,2,'wedding','2026-11-14','evening',300,250000.00,350000.00,'Beachfront evening wedding for ~300 guests.','+201001234567','converted',2,'web','2026-06-03 11:00:00'),
(9002,'INQ-2026-09002',11,120,16,'wedding','2026-11-14','full_day',300,90000.00,150000.00,'Full premium cinematic coverage.','+201007654321','converted',2,'web','2026-06-03 12:00:00'),
(9003,'INQ-2026-09003',12,101,5,'engagement','2026-10-03','evening',200,200000.00,300000.00,'Evening garden engagement.','+201112223334','quoted',2,'web','2026-06-05 09:30:00'),
(9004,'INQ-2026-09004',14,110,18,'wedding','2026-11-14','full_day',NULL,15000.00,25000.00,'Bridal + engagement makeup bundle.','+201335556667','accepted',NULL,'mobile','2026-06-06 15:00:00'),
(9005,'INQ-2026-09005',13,102,8,'wedding','2026-12-19','evening',220,300000.00,400000.00,'Nile-view signature evening.','+201224445556','declined',2,'web','2026-06-07 18:00:00'),
(9006,'INQ-2026-09006',10,130,15,'wedding','2026-11-01','flexible',NULL,40000.00,50000.00,'Couture rental for the day.','+201001234567','contacted',NULL,'web','2026-06-08 10:00:00'),
(9007,'INQ-2026-09007',11,103,11,'wedding','2026-11-14','evening',500,400000.00,500000.00,'Grand ballroom for 500.','+201007654321','new',NULL,'web','2026-06-10 14:00:00'),
(9008,'INQ-2026-09008',14,121,17,'engagement','2026-09-20','evening',NULL,30000.00,45000.00,'Documentary engagement coverage.','+201335556667','closed',NULL,'campaign','2026-05-20 16:00:00');

-- =====================================================================
-- BOOKINGS (various statuses incl. cancelled/refunded)
-- =====================================================================
INSERT INTO bookings (id,reference,inquiry_id,user_id,vendor_id,package_id,event_type,event_date,time_slot,guest_count,total_amount,deposit_amount,currency,status,payment_status,commission_rate,commission_amount,confirmed_at,cancelled_at,cancellation_reason,created_at) VALUES
(4001,'BKG-2026-04001',9001,10,100,2,'wedding','2026-11-14','evening',300,320000.00,64000.00,'EGP','confirmed','partial',3.00,9600.00,'2026-06-04 10:00:00',NULL,NULL,'2026-06-04 09:00:00'),
(4002,'BKG-2026-04002',9002,11,120,16,'wedding','2026-11-14','full_day',300,150000.00,30000.00,'EGP','confirmed','partial',3.00,4500.00,'2026-06-04 13:00:00',NULL,NULL,'2026-06-04 12:30:00'),
(4003,'BKG-2026-04003',9004,14,110,18,'wedding','2026-11-14','full_day',NULL,20000.00,5000.00,'EGP','deposit_paid','partial',3.00,600.00,'2026-06-06 16:00:00',NULL,NULL,'2026-06-06 15:30:00'),
(4004,'BKG-2026-04004',NULL,12,103,10,'wedding','2026-05-30','evening',280,200000.00,40000.00,'EGP','completed','paid',3.00,6000.00,'2026-03-01 10:00:00',NULL,NULL,'2026-02-28 10:00:00'),
(4005,'BKG-2026-04005',NULL,11,103,11,'wedding','2026-04-18','evening',450,420000.00,84000.00,'EGP','completed','paid',3.00,12600.00,'2026-02-10 10:00:00',NULL,NULL,'2026-02-09 10:00:00'),
(4006,'BKG-2026-04006',NULL,10,101,5,'wedding','2026-12-05','evening',300,280000.00,0.00,'EGP','cancelled','refunded',3.00,0.00,'2026-05-01 10:00:00','2026-05-20 12:00:00','Couple changed venue','2026-04-30 10:00:00'); -- edge: cancelled & refunded

-- =====================================================================
-- REVIEWS (aspect ratings, vendor replies, edge: unpublished)
-- =====================================================================
INSERT INTO reviews (id,user_id,vendor_id,booking_id,rating,rating_service,rating_value,rating_quality,rating_punctuality,title,comment,response,responded_at,is_verified,is_published,helpful_count,created_at) VALUES
(7001,12,103,4004,4,4,4,5,4,'Beautiful grand ballroom','Spacious and elegant; service was great. Parking filled up fast.','Thank you Nourhan! We have added overflow parking.','2026-06-02 09:00:00',1,1,12,'2026-06-01 10:00:00'),
(7002,11,103,4005,5,5,4,5,5,'Flawless','Everything ran perfectly for 450 guests.',NULL,NULL,1,1,20,'2026-04-25 10:00:00'),
(7003,10,100,NULL,5,5,4,5,5,'Dream beach wedding','Sunset setup was stunning and the team flawless.','We are so happy for you!','2026-06-05 10:00:00',0,1,8,'2026-06-05 09:00:00'),
(7004,11,100,NULL,4,4,4,4,5,'Great venue, premium price','Gorgeous location, worth it but pricey.',NULL,NULL,0,1,5,'2026-05-28 10:00:00'),
(7005,14,100,NULL,5,5,5,5,5,'Highly recommend','Best beachfront option on Sahel.',NULL,NULL,0,1,3,'2026-05-15 10:00:00'),
(7006,10,120,4002,5,5,5,5,5,'Cinematic perfection','The same-day edit made everyone cry.',NULL,NULL,1,1,15,'2026-06-10 10:00:00'),
(7007,14,120,NULL,5,5,4,5,5,'Amazing storytelling','Beautiful film and stills.',NULL,NULL,0,1,7,'2026-05-12 10:00:00'),
(7008,12,110,NULL,5,5,5,5,5,'Best bridal makeup','Long-lasting and exactly my vision.',NULL,NULL,0,1,9,'2026-05-09 10:00:00'),
(7009,11,110,NULL,5,5,4,5,5,'Loved it','Home service was so convenient.',NULL,NULL,0,1,4,'2026-05-03 10:00:00'),
(7010,13,122,NULL,2,2,3,2,1,'Late and rushed','Photographer arrived late.',NULL,NULL,0,0,1,'2026-05-25 10:00:00'); -- edge: low rating, unpublished (under moderation)

-- =====================================================================
-- FAVORITES
-- =====================================================================
INSERT INTO favorites (id,user_id,vendor_id,created_at) VALUES
(1,10,100,'2026-06-01 10:00:00'),
(2,10,102,'2026-06-01 10:05:00'),
(3,10,120,'2026-06-01 10:06:00'),
(4,11,103,'2026-06-02 10:00:00'),
(5,11,120,'2026-06-02 10:01:00'),
(6,12,101,'2026-06-05 09:00:00'),
(7,14,110,'2026-06-06 14:30:00');

-- =====================================================================
-- COMMISSION AGREEMENTS (edge: 103 has reached ROI, others not)
-- =====================================================================
INSERT INTO commission_agreements (id,vendor_id,commission_rate,roi_threshold,roi_basis,cumulative_revenue,roi_reached,roi_reached_at,billing_active,effective_from,created_at) VALUES
(1,100,3.00,500000.00,'attributed_revenue',320000.00,0,NULL,0,'2026-02-05','2026-02-05 10:00:00'),
(2,101,3.00,400000.00,'attributed_revenue',0.00,0,NULL,0,'2026-02-06','2026-02-06 10:00:00'),
(3,102,3.00,500000.00,'attributed_revenue',0.00,0,NULL,0,'2026-02-07','2026-02-07 10:00:00'),
(4,103,3.00,500000.00,'attributed_revenue',620000.00,1,'2026-04-18 23:00:00',1,'2026-01-25','2026-01-25 10:00:00'), -- ROI reached
(5,110,3.00,100000.00,'marketing_spend_recovered',20000.00,0,NULL,0,'2026-02-12','2026-02-12 10:00:00'),
(6,120,3.00,250000.00,'attributed_revenue',150000.00,0,NULL,0,'2026-02-16','2026-02-16 10:00:00');

-- =====================================================================
-- COMMISSION RECORDS (billable only after ROI met -> vendor 103)
-- =====================================================================
INSERT INTO commission_records (id,booking_id,vendor_id,booking_amount,commission_rate,commission_amount,is_billable,roi_applied,status,billing_month,invoice_id,created_at) VALUES
(1,4001,100,320000.00,3.00,9600.00,0,0,'pending','2026-11',NULL,'2026-06-04 10:00:00'),     -- not billable (ROI not met)
(2,4002,120,150000.00,3.00,4500.00,0,0,'pending','2026-11',NULL,'2026-06-04 13:00:00'),     -- not billable
(3,4003,110,20000.00,3.00,600.00,0,0,'pending','2026-11',NULL,'2026-06-06 16:00:00'),       -- not billable
(4,4004,103,200000.00,3.00,6000.00,1,1,'collected','2026-05',1,'2026-05-30 23:00:00'),       -- billable, collected
(5,4005,103,420000.00,3.00,12600.00,1,1,'collected','2026-04',1,'2026-04-18 23:00:00');       -- billable, collected

-- =====================================================================
-- PAYOUT INVOICES (commission invoice to vendor 103)
-- =====================================================================
INSERT INTO payout_invoices (id,vendor_id,reference,period_start,period_end,total_commission,currency,status,issued_at,paid_at,created_at) VALUES
(1,103,'CINV-2026-05-0001','2026-04-01','2026-05-31',18600.00,'EGP','paid','2026-06-01 09:00:00','2026-06-03 12:00:00','2026-06-01 09:00:00');

-- =====================================================================
-- CAMPAIGNS (PR-run marketing support)
-- =====================================================================
INSERT INTO campaigns (id,vendor_id,managed_by,type,title,description,status,start_date,end_date,cost,result_metric,created_at) VALUES
(1,100,2,'spotlight','Sahel Summer Spotlight','Homepage feature + social spotlight for North Coast season.','active','2026-06-01','2026-08-31',25000.00,'{"views":18400,"leads":36}','2026-05-25 10:00:00'),
(2,110,2,'photoshoot','Portfolio Photoshoot','Professional portfolio shoot to recover onboarding marketing spend.','completed','2026-03-01','2026-03-05',20000.00,'{"assets":40}','2026-02-25 10:00:00');

-- =====================================================================
-- VENDOR STATUS LOGS (onboarding/audit)
-- =====================================================================
INSERT INTO vendor_status_logs (id,vendor_id,changed_by,from_status,to_status,reason,created_at) VALUES
(1,100,2,'pending','active','Approved after KYC + photoshoot','2026-02-05 10:00:00'),
(2,103,2,'pending','active','Approved','2026-01-25 10:00:00'),
(3,122,1,'active','suspended','Reported portfolio content under review','2026-05-26 09:00:00'),
(4,104,NULL,NULL,'pending','Application submitted','2026-06-08 09:00:00');

-- =====================================================================
-- NOTIFICATIONS (Laravel UUID format; sample)
-- =====================================================================
INSERT INTO notifications (id,type,notifiable_type,notifiable_id,data,read_at,created_at) VALUES
('11111111-1111-4111-8111-111111111111','App\\\\Notifications\\\\NewInquiry','App\\\\Models\\\\User',20,'{"inquiry_id":9001,"vendor":"Marassi Beach Venue"}',NULL,'2026-06-03 11:00:05'),
('22222222-2222-4222-8222-222222222222','App\\\\Notifications\\\\InquiryQuoted','App\\\\Models\\\\User',12,'{"inquiry_id":9003,"amount":"280000.00"}','2026-06-05 12:00:00','2026-06-05 10:00:00');

COMMIT;
SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- QUICK VERIFICATION QUERIES (optional)
-- =====================================================================
-- SELECT c.name_en, COUNT(*) FROM vendors v JOIN vendor_categories c ON c.id=v.category_id GROUP BY c.id;
-- SELECT business_name, avg_rating, reviews_count, status FROM vendors ORDER BY avg_rating DESC;
-- SELECT v.business_name, ca.roi_reached, ca.cumulative_revenue, ca.roi_threshold FROM commission_agreements ca JOIN vendors v ON v.id=ca.vendor_id;
-- SELECT reference, status, payment_status, total_amount FROM bookings;
