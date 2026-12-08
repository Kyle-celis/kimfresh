-- ============================================================
--  KimFresh - grouped-delivery demo data
-- ------------------------------------------------------------
--  One driver holding THREE active orders that sit in the same
--  area (~Cebu IT Park / Apahap St, Lahug), i.e. a single
--  grouped trip. The driver stays "on_delivery" until the last
--  of the three deliveries is completed.
--
--  Run after the tables exist (schema.sql or kimfresh.sql):
--    mysql -u root kimfresh < database/sample_data_grouped.sql
--
--  Safe to re-run: every row is tagged @grouped.kimfresh.test or
--  SMPG- and is deleted at the top of the file. It does not touch
--  the rows created by sample_data.sql.
--
--  Demo login (mobile app), password: sample123
--    Driver: marco@grouped.kimfresh.test
-- ============================================================

SET @schema := DATABASE();

-- Extra: populate additional demo rows for richer reporting
-- These rows supplement sample_data.sql, not replace it.

-- ---- Make sure the newer columns exist (no-op if already added) ----
SET @ddl := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `order` ADD COLUMN `driver_lat` DECIMAL(10,7) NULL, ADD COLUMN `driver_lng` DECIMAL(10,7) NULL',
    'SELECT 1')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'order' AND COLUMN_NAME = 'driver_lat');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---- Make sure the newer columns exist (no-op if already added) ----
SET @ddl := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `driver` ADD COLUMN `last_lat` DECIMAL(10,7) NULL, ADD COLUMN `last_lng` DECIMAL(10,7) NULL, ADD COLUMN `last_seen_at` DATETIME NULL',
    'SELECT 1')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'driver' AND COLUMN_NAME = 'last_lat');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `driver_locations` ADD COLUMN `driver_id` INT NULL AFTER `order_id`',
    'SELECT 1')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'driver_locations' AND COLUMN_NAME = 'driver_id');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `retailer` ADD COLUMN `lat` DECIMAL(10,7) NULL, ADD COLUMN `lng` DECIMAL(10,7) NULL',
    'SELECT 1')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'retailer' AND COLUMN_NAME = 'lat');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `order_item` MODIFY `order_item_id` INT NOT NULL AUTO_INCREMENT',
    'SELECT 1')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'order_item'
    AND COLUMN_NAME = 'order_item_id' AND EXTRA LIKE '%auto_increment%');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---- Remove a previous run (children first, foreign keys) ----
DELETE FROM sensor_data WHERE delivery_id IN (
    SELECT delivery_id FROM (
        SELECT d.delivery_id
        FROM delivery d
        JOIN `order` o ON o.order_id = d.order_id
        JOIN retailer r ON r.retailer_id = o.retailer_id
        WHERE r.email LIKE '%@grouped.kimfresh.test'
    ) AS old_deliveries
);

DELETE FROM driver_locations WHERE driver_id IN (
    SELECT driver_id FROM (
        SELECT driver_id FROM driver WHERE email LIKE '%@grouped.kimfresh.test'
    ) AS old_drivers
);

DELETE FROM delivery WHERE order_id IN (
    SELECT order_id FROM (
        SELECT o.order_id
        FROM `order` o
        JOIN retailer r ON r.retailer_id = o.retailer_id
        WHERE r.email LIKE '%@grouped.kimfresh.test'
    ) AS old_orders
);

DELETE FROM order_item WHERE order_id IN (
    SELECT order_id FROM (
        SELECT o.order_id
        FROM `order` o
        JOIN retailer r ON r.retailer_id = o.retailer_id
        WHERE r.email LIKE '%@grouped.kimfresh.test'
    ) AS old_orders
);

DELETE FROM `order` WHERE retailer_id IN (
    SELECT retailer_id FROM (
        SELECT retailer_id FROM retailer WHERE email LIKE '%@grouped.kimfresh.test'
    ) AS old_retailers
);

DELETE FROM driver WHERE email LIKE '%@grouped.kimfresh.test';
DELETE FROM retailer WHERE email LIKE '%@grouped.kimfresh.test';
DELETE FROM product WHERE sku LIKE 'SMPG-%';

-- bcrypt hash of "sample123"
SET @pw := '$2y$10$F78KtQgtcKR4SmzDeIjGn.2t880d2LiXeAhih7EpxojqbQabD8iuu';

-- ============================================================
--  Three retailers within ~300 m of each other
-- ============================================================
INSERT INTO retailer (name, store_name, email, phone, password_hash, address, customer_code, lat, lng, account_status) VALUES
('Mira Fuentes', 'IT Park Mini Mart',     'area1@grouped.kimfresh.test', '09172234501', @pw, 'Unit 3, Apahap St, IT Park, Cebu City', 'SMPG01', 10.3292000, 123.9070000, 'approved');
SET @r1 := LAST_INSERT_ID();

INSERT INTO retailer (name, store_name, email, phone, password_hash, address, customer_code, lat, lng, account_status) VALUES
('Paolo Tan',    'Apas Corner Store',     'area2@grouped.kimfresh.test', '09172234502', @pw, '21 Apahap St, Lahug, Cebu City',       'SMPG02', 10.3308000, 123.9062000, 'approved');
SET @r2 := LAST_INSERT_ID();

INSERT INTO retailer (name, store_name, email, phone, password_hash, address, customer_code, lat, lng, account_status) VALUES
('Liza Go',      'Lahug Fresh Corner',    'area3@grouped.kimfresh.test', '09172234503', @pw, '8 Salinas Dr, Lahug, Cebu City',       'SMPG03', 10.3286000, 123.9055000, 'approved');
SET @r3 := LAST_INSERT_ID();

-- ============================================================
--  One driver, on a grouped trip
-- ============================================================
INSERT INTO driver (name, email, phone, password_hash, license_number, status, online_since, account_status, last_lat, last_lng, last_seen_at) VALUES
('Marco Diaz', 'marco@grouped.kimfresh.test', '09182234501', @pw, 'N01-11-000006', 'on_delivery', NOW() - INTERVAL 40 MINUTE, 'approved', 10.3295000, 123.9063000, NOW() - INTERVAL 1 MINUTE);
SET @d1 := LAST_INSERT_ID();

-- ============================================================
--  Products used by the three orders
-- ============================================================
INSERT INTO product (name, description, sku, unit_price, stock_quantity, reorder_level, status) VALUES
('Kimchi Classic 1kg',  'Family-size mild napa cabbage kimchi', 'SMPG-KC1000', 340.00, 20, 5, 'available');
SET @p1 := LAST_INSERT_ID();

INSERT INTO product (name, description, sku, unit_price, stock_quantity, reorder_level, status) VALUES
('Kimchi Spicy 1kg',    'Family-size extra chili kimchi',       'SMPG-KS1000', 360.00, 15, 5, 'available');
SET @p2 := LAST_INSERT_ID();

INSERT INTO product (name, description, sku, unit_price, stock_quantity, reorder_level, status) VALUES
('Radish Kimchi 1kg',   'Kkakdugi, cubed radish kimchi',        'SMPG-KK1000', 390.00, 10, 5, 'available');
SET @p3 := LAST_INSERT_ID();

-- ============================================================
--  Three approved orders, all assigned to Marco
-- ============================================================
INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r1, NOW() - INTERVAL 12 MINUTE, 340.00, 'cash_on_hand', 'in_transit', 10.3292000, 123.9070000);
SET @o1 := LAST_INSERT_ID();

INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r2, NOW() - INTERVAL 9 MINUTE, 360.00, 'cash_on_hand', 'approved', 10.3308000, 123.9062000);
SET @o2 := LAST_INSERT_ID();

INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r3, NOW() - INTERVAL 6 MINUTE, 350.00, 'cash_on_hand', 'approved', 10.3286000, 123.9055000);
SET @o3 := LAST_INSERT_ID();

INSERT INTO order_item (order_id, product_id, quantity, unit_price, subtotal) VALUES
(@o1, @p1, 1, 340.00, 340.00),
(@o2, @p2, 1, 360.00, 360.00),
(@o3, @p3, 1, 350.00, 350.00);

-- All three deliveries belong to the same driver and are still active, so
-- the mobile app shows them as one grouped trip. The first stop is already in
-- transit so the group-trip page has a clear "next order to deliver".
-- update_delivery_status.php only marks the driver available again after the
-- third is completed.
INSERT INTO delivery (order_id, driver_id, delivery_date, delivery_status, picked_up_at) VALUES
(@o1, @d1, NOW() - INTERVAL 5 MINUTE, 'in_transit', NOW() - INTERVAL 3 MINUTE),
(@o2, @d1, NOW() - INTERVAL 5 MINUTE, 'assigned', NULL),
(@o3, @d1, NOW() - INTERVAL 5 MINUTE, 'assigned', NULL);

-- A short trail between the three stops.
INSERT INTO driver_locations (order_id, driver_id, lat, lng, created_at) VALUES
(@o1, @d1, 10.3295000, 123.9064000, NOW() - INTERVAL 4 MINUTE),
(@o2, @d1, 10.3301000, 123.9059000, NOW() - INTERVAL 3 MINUTE),
(@o3, @d1, 10.3295000, 123.9063000, NOW() - INTERVAL 1 MINUTE);

-- ============================================================
--  Result you should see:
--  driver "Marco Diaz": status on_delivery, 3 active orders
--  orders               : 3 x approved, same IT Park / Lahug area
--  deliveries           : 3 x assigned to Marco (1 grouped trip)
--  admin Drivers page   : "Active Orders: 3" on Marco's card
-- ============================================================
