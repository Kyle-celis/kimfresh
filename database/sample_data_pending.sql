-- ============================================================
--  KimFresh — fresh demo data, orders waiting for approval
-- ------------------------------------------------------------
--  Clears the previous demo/transactional rows, then creates a
--  new set of retailers, drivers, products and orders that are
--  ALL still 'pending' (nothing is approved or assigned).
--
--    mysql -u root kimfresh < database/sample_data_pending.sql
--
--  Safe to re-run: it deletes demo accounts (@sample.kimfresh.test,
--  @grouped.kimfresh.test) and clears all order/delivery rows.
--
--  Demo logins (mobile app), password: sample123
--    Retailers : nena@sample.kimfresh.test, kimchi@sample.kimfresh.test,
--                lahug@sample.kimfresh.test, itpark@sample.kimfresh.test,
--                apas@sample.kimfresh.test
--    Drivers   : andres@sample.kimfresh.test, carla@sample.kimfresh.test,
--                dio@sample.kimfresh.test, elena@sample.kimfresh.test,
--                rico@sample.kimfresh.test
-- ============================================================

SET NAMES utf8mb4;
SET @schema := DATABASE();

-- ---- Make sure the newer columns exist (no-op if already added) ----
SET @ddl := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `driver` ADD COLUMN `last_lat` DECIMAL(10,7) NULL, ADD COLUMN `last_lng` DECIMAL(10,7) NULL, ADD COLUMN `last_seen_at` DATETIME NULL',
    'SELECT 1')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'driver' AND COLUMN_NAME = 'last_lat');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `driver` ADD COLUMN `order_preference` VARCHAR(10) NOT NULL DEFAULT ''both''',
    'SELECT 1')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'driver' AND COLUMN_NAME = 'order_preference');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `retailer` ADD COLUMN `lat` DECIMAL(10,7) NULL, ADD COLUMN `lng` DECIMAL(10,7) NULL',
    'SELECT 1')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'retailer' AND COLUMN_NAME = 'lat');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `order` ADD COLUMN `retailer_lat` DECIMAL(10,7) NULL, ADD COLUMN `retailer_lng` DECIMAL(10,7) NULL',
    'SELECT 1')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'order' AND COLUMN_NAME = 'retailer_lat');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `order_item` MODIFY `order_item_id` INT NOT NULL AUTO_INCREMENT',
    'SELECT 1')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'order_item'
    AND COLUMN_NAME = 'order_item_id' AND EXTRA LIKE '%auto_increment%');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---- Clear everything transactional (children first) ----
DELETE FROM sensor_data;
DELETE FROM driver_locations;
DELETE FROM delivery;
DELETE FROM order_item;
DELETE FROM `order`;

DELETE FROM driver   WHERE email LIKE '%@sample.kimfresh.test' OR email LIKE '%@grouped.kimfresh.test';
DELETE FROM retailer WHERE email LIKE '%@sample.kimfresh.test' OR email LIKE '%@grouped.kimfresh.test';
DELETE FROM product  WHERE sku LIKE 'SMP-%' OR sku LIKE 'SMPG-%';

-- bcrypt hash of "sample123"
SET @pw := '$2y$10$F78KtQgtcKR4SmzDeIjGn.2t880d2LiXeAhih7EpxojqbQabD8iuu';

-- ============================================================
--  Retailers (Cebu City — pairs are close enough to group)
-- ============================================================
INSERT INTO retailer (name, store_name, email, phone, password_hash, address, customer_code, lat, lng, account_status) VALUES
('Nena Villamor', 'Nena Sari-Sari Store', 'nena@sample.kimfresh.test',   '09171234501', @pw, '12 Osmeña Blvd, Cebu City',        'SMP0001', 10.3175000, 123.8890000, 'approved');
SET @r1 := LAST_INSERT_ID();

INSERT INTO retailer (name, store_name, email, phone, password_hash, address, customer_code, lat, lng, account_status) VALUES
('Kim Min-su',    'Kimchi Mart Cebu',     'kimchi@sample.kimfresh.test', '09171234502', @pw, '88 Colon St, Cebu City',           'SMP0002', 10.3120000, 123.8810000, 'approved');
SET @r2 := LAST_INSERT_ID();

INSERT INTO retailer (name, store_name, email, phone, password_hash, address, customer_code, lat, lng, account_status) VALUES
('Jose Abella',   'Fresh Mart Lahug',     'lahug@sample.kimfresh.test',  '09171234503', @pw, '5 Salinas Dr, Lahug, Cebu',        'SMP0003', 10.3300000, 123.8980000, 'approved');
SET @r3 := LAST_INSERT_ID();

INSERT INTO retailer (name, store_name, email, phone, password_hash, address, customer_code, lat, lng, account_status) VALUES
('Mira Fuentes',  'IT Park Mini Mart',    'itpark@sample.kimfresh.test', '09171234504', @pw, 'Unit 3, Apahap St, IT Park, Cebu', 'SMP0004', 10.3292000, 123.9070000, 'approved');
SET @r4 := LAST_INSERT_ID();

INSERT INTO retailer (name, store_name, email, phone, password_hash, address, customer_code, lat, lng, account_status) VALUES
('Paolo Tan',     'Apas Corner Store',    'apas@sample.kimfresh.test',   '09171234505', @pw, '21 Apahap St, Lahug, Cebu City',   'SMP0005', 10.3308000, 123.9062000, 'approved');
SET @r5 := LAST_INSERT_ID();

-- ============================================================
--  Drivers (all free, so approving an order still auto-assigns)
-- ============================================================
INSERT INTO driver (name, email, phone, password_hash, license_number, status, online_since, account_status, last_lat, last_lng, last_seen_at) VALUES
('Andres Bautista', 'andres@sample.kimfresh.test', '09181234501', @pw, 'N01-11-000001', 'available', NOW() - INTERVAL 25 MINUTE, 'approved', 10.3180000, 123.8895000, NOW() - INTERVAL 1 MINUTE);
INSERT INTO driver (name, email, phone, password_hash, license_number, status, online_since, account_status, order_preference, last_lat, last_lng, last_seen_at) VALUES
('Carla Mendoza',   'carla@sample.kimfresh.test',  '09181234502', @pw, 'N01-11-000002', 'available', NOW() - INTERVAL 50 MINUTE, 'approved', 'solo', 10.3123000, 123.8815000, NOW() - INTERVAL 3 MINUTE);
INSERT INTO driver (name, email, phone, password_hash, license_number, status, online_since, account_status, last_lat, last_lng, last_seen_at) VALUES
('Dio Santos',      'dio@sample.kimfresh.test',    '09181234503', @pw, 'N01-11-000003', 'available', NOW() - INTERVAL 6 HOUR,    'approved', NULL, NULL, NULL);
INSERT INTO driver (name, email, phone, password_hash, license_number, status, online_since, account_status, last_lat, last_lng, last_seen_at) VALUES
('Elena Reyes',     'elena@sample.kimfresh.test',  '09181234504', @pw, 'N01-11-000004', 'available', NOW() - INTERVAL 2 HOUR,    'approved', 10.3260000, 123.8930000, NOW() - INTERVAL 1 MINUTE);
INSERT INTO driver (name, email, phone, password_hash, license_number, status, online_since, account_status, last_lat, last_lng, last_seen_at) VALUES
('Rico Dela Cruz',  'rico@sample.kimfresh.test',   '09181234505', @pw, 'N01-11-000005', 'offline',   NOW() - INTERVAL 3 HOUR,    'approved', 10.3298000, 123.8975000, NOW() - INTERVAL 45 MINUTE);

-- ============================================================
--  Products
-- ============================================================
INSERT INTO product (name, description, sku, unit_price, stock_quantity, reorder_level, status) VALUES
('Kimchi Classic 500g', 'Mild fermented napa cabbage kimchi', 'SMP-KC500', 180.00, 40, 10, 'available');
SET @p1 := LAST_INSERT_ID();
INSERT INTO product (name, description, sku, unit_price, stock_quantity, reorder_level, status) VALUES
('Kimchi Spicy 500g',   'Extra chili fermented napa cabbage', 'SMP-KS500', 195.00, 50, 10, 'available');
SET @p2 := LAST_INSERT_ID();
INSERT INTO product (name, description, sku, unit_price, stock_quantity, reorder_level, status) VALUES
('Radish Kimchi 500g',  'Kkakdugi, cubed radish kimchi',      'SMP-KK500', 210.00, 30,  5, 'available');
SET @p3 := LAST_INSERT_ID();
INSERT INTO product (name, description, sku, unit_price, stock_quantity, reorder_level, status) VALUES
('Kimchi Classic 1kg',  'Family-size mild napa cabbage kimchi', 'SMP-KC1000', 340.00, 25, 5, 'available');
SET @p4 := LAST_INSERT_ID();
INSERT INTO product (name, description, sku, unit_price, stock_quantity, reorder_level, status) VALUES
('Kimchi Spicy 1kg',    'Family-size extra chili kimchi',     'SMP-KS1000', 360.00, 20,  5, 'available');
SET @p5 := LAST_INSERT_ID();

-- ============================================================
--  Orders — every one is PENDING (not approved yet).
--  Overlapping products + nearby stores make good group
--  recommendations once they are approved.
--
--    #1  r1  Classic 500 + Spicy 500
--    #2  r2  Spicy 500 x2          (same product as #1, ~1.0 km)
--    #3  r3  Radish 500
--    #4  r4  Classic 1kg + Radish  (same products as #5, ~0.2 km)
--    #5  r5  Classic 1kg
--    #6  r4  Spicy 500 + Classic 500 (matches #1/#2)
--    #7  r1  Classic 500 x2        (same store as #1)
--    #8  r3  Radish 500 + Spicy 1kg
--    #9  r2  Spicy 500
--    #10 r5  Classic 1kg x2
-- ============================================================
INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r1, NOW() - INTERVAL 52 MINUTE, 375.00, 'cash_on_hand', 'pending', 10.3175000, 123.8890000);
SET @o1 := LAST_INSERT_ID();
INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r2, NOW() - INTERVAL 47 MINUTE, 390.00, 'cash_on_hand', 'pending', 10.3120000, 123.8810000);
SET @o2 := LAST_INSERT_ID();
INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r3, NOW() - INTERVAL 41 MINUTE, 210.00, 'cash_on_hand', 'pending', 10.3300000, 123.8980000);
SET @o3 := LAST_INSERT_ID();
INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r4, NOW() - INTERVAL 36 MINUTE, 550.00, 'cash_on_hand', 'pending', 10.3292000, 123.9070000);
SET @o4 := LAST_INSERT_ID();
INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r5, NOW() - INTERVAL 30 MINUTE, 340.00, 'cash_on_hand', 'pending', 10.3308000, 123.9062000);
SET @o5 := LAST_INSERT_ID();
INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r4, NOW() - INTERVAL 24 MINUTE, 375.00, 'cash_on_hand', 'pending', 10.3292000, 123.9070000);
SET @o6 := LAST_INSERT_ID();
INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r1, NOW() - INTERVAL 18 MINUTE, 360.00, 'cash_on_hand', 'pending', 10.3175000, 123.8890000);
SET @o7 := LAST_INSERT_ID();
INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r3, NOW() - INTERVAL 12 MINUTE, 570.00, 'cash_on_hand', 'pending', 10.3300000, 123.8980000);
SET @o8 := LAST_INSERT_ID();
INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r2, NOW() - INTERVAL 7 MINUTE, 195.00, 'cash_on_hand', 'pending', 10.3120000, 123.8810000);
SET @o9 := LAST_INSERT_ID();
INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r5, NOW() - INTERVAL 2 MINUTE, 680.00, 'cash_on_hand', 'pending', 10.3308000, 123.9062000);
SET @o10 := LAST_INSERT_ID();

INSERT INTO order_item (order_id, product_id, quantity, unit_price, subtotal) VALUES
(@o1,  @p1, 1, 180.00, 180.00),
(@o1,  @p2, 1, 195.00, 195.00),
(@o2,  @p2, 2, 195.00, 390.00),
(@o3,  @p3, 1, 210.00, 210.00),
(@o4,  @p4, 1, 340.00, 340.00),
(@o4,  @p3, 1, 210.00, 210.00),
(@o5,  @p4, 1, 340.00, 340.00),
(@o6,  @p2, 1, 195.00, 195.00),
(@o6,  @p1, 1, 180.00, 180.00),
(@o7,  @p1, 2, 180.00, 360.00),
(@o8,  @p3, 1, 210.00, 210.00),
(@o8,  @p5, 1, 360.00, 360.00),
(@o9,  @p2, 1, 195.00, 195.00),
(@o10, @p4, 2, 340.00, 680.00);

-- ============================================================
--  Result: 10 pending orders, 5 free drivers, no deliveries.
--  Approve orders on the Orders page to move them forward.
-- ============================================================
