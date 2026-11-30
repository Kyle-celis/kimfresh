-- ============================================================
--  KimFresh — sample / demo data
-- ------------------------------------------------------------
--  Run this AFTER the tables exist (schema.sql or kimfresh.sql).
--  The web app's ensureSchema() adds the newer columns on first run;
--  the guarded ALTERs below add them too, so this file also works on a
--  freshly imported dump.
--
--    mysql -u root kimfresh < database/sample_data.sql
--
--  Every demo row uses an @sample.kimfresh.test email or an SMP- SKU,
--  they are deleted at the top of the file, so it is safe to re-run.
--
--  Demo logins (mobile app), password: sample123
--    Retailers : nena@sample.kimfresh.test, kimchi@sample.kimfresh.test,
--                lahug@sample.kimfresh.test
--    Drivers   : andres@sample.kimfresh.test, carla@sample.kimfresh.test,
--                dio@sample.kimfresh.test, elena@sample.kimfresh.test,
--                rico@sample.kimfresh.test
-- ============================================================

SET @schema := DATABASE();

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

-- order_item_id has no AUTO_INCREMENT in older dumps, so every insert would
-- try to write id 0 and collide. Fix it before inserting demo rows.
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
        WHERE r.email LIKE '%@sample.kimfresh.test'
    ) AS old_deliveries
);

DELETE FROM driver_locations WHERE driver_id IN (
    SELECT driver_id FROM (
        SELECT driver_id FROM driver WHERE email LIKE '%@sample.kimfresh.test'
    ) AS old_drivers
);

DELETE FROM delivery WHERE order_id IN (
    SELECT order_id FROM (
        SELECT o.order_id
        FROM `order` o
        JOIN retailer r ON r.retailer_id = o.retailer_id
        WHERE r.email LIKE '%@sample.kimfresh.test'
    ) AS old_orders
);

DELETE FROM order_item WHERE order_id IN (
    SELECT order_id FROM (
        SELECT o.order_id
        FROM `order` o
        JOIN retailer r ON r.retailer_id = o.retailer_id
        WHERE r.email LIKE '%@sample.kimfresh.test'
    ) AS old_orders
);

DELETE FROM `order` WHERE retailer_id IN (
    SELECT retailer_id FROM (
        SELECT retailer_id FROM retailer WHERE email LIKE '%@sample.kimfresh.test'
    ) AS old_retailers
);

DELETE FROM driver WHERE email LIKE '%@sample.kimfresh.test';
DELETE FROM retailer WHERE email LIKE '%@sample.kimfresh.test';
DELETE FROM product WHERE sku LIKE 'SMP-%';

-- bcrypt hash of "sample123"
SET @pw := '$2y$10$F78KtQgtcKR4SmzDeIjGn.2t880d2LiXeAhih7EpxojqbQabD8iuu';

-- ============================================================
--  Retailers (all inside Cebu City, close enough to group)
-- ============================================================
INSERT INTO retailer (name, store_name, email, phone, password_hash, address, customer_code, lat, lng, account_status) VALUES
('Nena Villamor',  'Nena Sari-Sari Store', 'nena@sample.kimfresh.test',   '09171234501', @pw, '12 Osmeña Blvd, Cebu City',  'SMP0001', 10.3175000, 123.8890000, 'approved');
SET @r1 := LAST_INSERT_ID();

INSERT INTO retailer (name, store_name, email, phone, password_hash, address, customer_code, lat, lng, account_status) VALUES
('Kim Min-su',     'Kimchi Mart Cebu',     'kimchi@sample.kimfresh.test', '09171234502', @pw, '88 Colon St, Cebu City',     'SMP0002', 10.3120000, 123.8810000, 'approved');
SET @r2 := LAST_INSERT_ID();

INSERT INTO retailer (name, store_name, email, phone, password_hash, address, customer_code, lat, lng, account_status) VALUES
('Jose Abella',    'Fresh Mart Lahug',     'lahug@sample.kimfresh.test',  '09171234503', @pw, '5 Salinas Dr, Lahug, Cebu',  'SMP0003', 10.3300000, 123.8980000, 'approved');
SET @r3 := LAST_INSERT_ID();

-- ============================================================
--  Drivers
--    andres : available, heartbeat ~70 m from r1  -> nearest, should win
--    carla  : available, heartbeat ~1 km from r1  -> second choice
--    dio    : available, no GPS at all            -> first-come-first-served
--    elena  : on_delivery, already has order 4    -> not a candidate
--    rico   : available, heartbeat 45 min old     -> position ignored (>15 min)
-- ============================================================
INSERT INTO driver (name, email, phone, password_hash, license_number, status, online_since, account_status, last_lat, last_lng, last_seen_at) VALUES
('Andres Bautista', 'andres@sample.kimfresh.test', '09181234501', @pw, 'N01-11-000001', 'available',   NOW() - INTERVAL 25 MINUTE, 'approved', 10.3180000, 123.8895000, NOW() - INTERVAL 1 MINUTE);
SET @d1 := LAST_INSERT_ID();

INSERT INTO driver (name, email, phone, password_hash, license_number, status, online_since, account_status, last_lat, last_lng, last_seen_at) VALUES
('Carla Mendoza',   'carla@sample.kimfresh.test',  '09181234502', @pw, 'N01-11-000002', 'available',   NOW() - INTERVAL 50 MINUTE, 'approved', 10.3123000, 123.8815000, NOW() - INTERVAL 3 MINUTE);
SET @d2 := LAST_INSERT_ID();

INSERT INTO driver (name, email, phone, password_hash, license_number, status, online_since, account_status, last_lat, last_lng, last_seen_at) VALUES
('Dio Santos',      'dio@sample.kimfresh.test',    '09181234503', @pw, 'N01-11-000003', 'available',   NOW() - INTERVAL 6 HOUR,    'approved', NULL, NULL, NULL);
SET @d3 := LAST_INSERT_ID();

INSERT INTO driver (name, email, phone, password_hash, license_number, status, online_since, account_status, last_lat, last_lng, last_seen_at) VALUES
('Elena Reyes',     'elena@sample.kimfresh.test',  '09181234504', @pw, 'N01-11-000004', 'on_delivery', NOW() - INTERVAL 2 HOUR,    'approved', 10.3260000, 123.8930000, NOW() - INTERVAL 1 MINUTE);
SET @d4 := LAST_INSERT_ID();

INSERT INTO driver (name, email, phone, password_hash, license_number, status, online_since, account_status, last_lat, last_lng, last_seen_at) VALUES
('Rico Dela Cruz',  'rico@sample.kimfresh.test',   '09181234505', @pw, 'N01-11-000005', 'available',   NOW() - INTERVAL 3 HOUR,    'approved', 10.3298000, 123.8975000, NOW() - INTERVAL 45 MINUTE);
SET @d5 := LAST_INSERT_ID();

-- ============================================================
--  Products
-- ============================================================
INSERT INTO product (name, description, sku, unit_price, stock_quantity, reorder_level, status) VALUES
('Kimchi Classic 500g', 'Mild fermented napa cabbage kimchi', 'SMP-KC500', 180.00, 40, 10, 'available');
SET @p1 := LAST_INSERT_ID();

INSERT INTO product (name, description, sku, unit_price, stock_quantity, reorder_level, status) VALUES
('Kimchi Spicy 500g',   'Extra chili fermented napa cabbage', 'SMP-KS500', 195.00, 25, 10, 'available');
SET @p2 := LAST_INSERT_ID();

INSERT INTO product (name, description, sku, unit_price, stock_quantity, reorder_level, status) VALUES
('Radish Kimchi 500g',  'Kkakdugi, cubed radish kimchi',      'SMP-KK500', 210.00, 12,  5, 'available');
SET @p3 := LAST_INSERT_ID();

-- ============================================================
--  Approved orders waiting for a driver
--    #A1 at r1 (oldest)  -> candidate for auto-assign
--    #A2 at r2 (~1.0 km from r1) -> gets grouped into the same trip
--    #A3 at r3 (~1.9 km from r1) -> stays a separate trip
-- ============================================================
INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r1, NOW() - INTERVAL 20 MINUTE, 375.00, 'cash_on_hand', 'approved', 10.3175000, 123.8890000);
SET @o1 := LAST_INSERT_ID();

INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r2, NOW() - INTERVAL 15 MINUTE, 390.00, 'cash_on_hand', 'approved', 10.3120000, 123.8810000);
SET @o2 := LAST_INSERT_ID();

INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r3, NOW() - INTERVAL 5 MINUTE, 210.00, 'cash_on_hand', 'approved', 10.3300000, 123.8980000);
SET @o3 := LAST_INSERT_ID();

INSERT INTO order_item (order_id, product_id, quantity, unit_price, subtotal) VALUES
(@o1, @p1, 1, 180.00, 180.00),
(@o1, @p2, 1, 195.00, 195.00),
(@o2, @p2, 2, 195.00, 390.00),
(@o3, @p3, 1, 210.00, 210.00);

-- One order still waiting for admin approval. Automatic assignment must not
-- touch it until an admin approves it on the Orders page; approving is what
-- runs autoAssignDriver() and turns it into a delivery.
INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r1, NOW() - INTERVAL 2 MINUTE, 195.00, 'cash_on_hand', 'pending', 10.3175000, 123.8890000);
SET @o5 := LAST_INSERT_ID();

INSERT INTO order_item (order_id, product_id, quantity, unit_price, subtotal) VALUES
(@o5, @p2, 1, 195.00, 195.00);

-- ============================================================
--  One live delivery (elena) so the tracking map and sensor
--  history screens have something to show.
-- ============================================================
INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, driver_lat, driver_lng, retailer_lat, retailer_lng) VALUES
(@r1, NOW() - INTERVAL 30 MINUTE, 180.00, 'cash_on_hand', 'in_transit', 10.3260000, 123.8930000, 10.3175000, 123.8890000);
SET @o4 := LAST_INSERT_ID();

INSERT INTO order_item (order_id, product_id, quantity, unit_price, subtotal) VALUES
(@o4, @p1, 1, 180.00, 180.00);

INSERT INTO delivery (order_id, driver_id, delivery_date, delivery_status, picked_up_at) VALUES
(@o4, @d4, NOW() - INTERVAL 25 MINUTE, 'in_transit', NOW() - INTERVAL 20 MINUTE);
SET @del4 := LAST_INSERT_ID();

INSERT INTO driver_locations (order_id, driver_id, lat, lng, created_at) VALUES
(@o4, @d4, 10.3178000, 123.8892000, NOW() - INTERVAL 18 MINUTE),
(@o4, @d4, 10.3215000, 123.8908000, NOW() - INTERVAL 9 MINUTE),
(@o4, @d4, 10.3260000, 123.8930000, NOW() - INTERVAL 1 MINUTE);

INSERT INTO sensor_data (delivery_id, temperature, humidity, is_alert, reading_timestamp, client_dedup_key) VALUES
(@del4, 4.20, 68.50, 0, NOW() - INTERVAL 18 MINUTE, 'sample-o4-1'),
(@del4, 4.60, 69.10, 0, NOW() - INTERVAL 12 MINUTE, 'sample-o4-2'),
(@del4, 5.10, 70.30, 0, NOW() - INTERVAL 6 MINUTE,  'sample-o4-3'),
(@del4, 7.80, 72.40, 1, NOW() - INTERVAL 1 MINUTE,  'sample-o4-4');

-- ============================================================
--  Result you should see:
--  driver.last_seen_at : andres/carla/elena fresh, rico 45 min old, dio NULL
--  3 approved orders   : #A1 #A2 #A3 with no delivery row
--  1 pending order     : #A5, not approved, so no delivery row
--  1 in_transit order  : #A4 with delivery, 3 GPS points, 4 sensor rows
-- ============================================================

-- ============================================================
--  ADDITIONAL HISTORY: completed & rejected orders for analytics
-- ============================================================

-- A completed delivery from 3 days ago (for delivery performance reports)
SET @hist_date := NOW() - INTERVAL 3 DAY;

INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng) VALUES
(@r1, @hist_date, 375.00, 'cash_on_hand', 'completed', 10.3175000, 123.8890000);
SET @o_history := LAST_INSERT_ID();

INSERT INTO order_item (order_id, product_id, quantity, unit_price, subtotal) VALUES
(@o_history, @p1, 1, 180.00, 180.00),
(@o_history, @p2, 1, 195.00, 195.00);

INSERT INTO delivery (order_id, driver_id, delivery_date, delivery_status, picked_up_at, delivered_at) VALUES
(@o_history, @d1, @hist_date, 'delivered', @hist_date + INTERVAL 5 MINUTE, @hist_date + INTERVAL 25 MINUTE);

-- A rejected order from yesterday (for rejection analysis)
INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, retailer_lat, retailer_lng, rejection_reason) VALUES
(@r2, NOW() - INTERVAL 1 DAY, 195.00, 'cash_on_hand', 'rejected', 10.3120000, 123.8810000, 'Store closed during delivery window');
SET @o_rejected := LAST_INSERT_ID();

INSERT INTO order_item (order_id, product_id, quantity, unit_price, subtotal) VALUES
(@o_rejected, @p2, 1, 195.00, 195.00);

-- An older in_transit order from 2 days ago still active (for edge case testing)
INSERT INTO `order` (retailer_id, order_date, total_amount, payment_method, order_status, driver_lat, driver_lng, retailer_lat, retailer_lng) VALUES
(@r3, NOW() - INTERVAL 2 DAY, 405.00, 'cash_on_hand', 'in_transit', 10.3250000, 123.8920000, 10.3300000, 123.8980000);
SET @o_old_transit := LAST_INSERT_ID();

INSERT INTO order_item (order_id, product_id, quantity, unit_price, subtotal) VALUES
(@o_old_transit, @p1, 1, 180.00, 180.00),
(@o_old_transit, @p3, 1, 210.00, 210.00);

INSERT INTO delivery (order_id, driver_id, delivery_date, delivery_status, picked_up_at) VALUES
(@o_old_transit, @d2, NOW() - INTERVAL 2 DAY + INTERVAL 10 MINUTE, 'in_transit', NOW() - INTERVAL 2 DAY + INTERVAL 15 MINUTE);

INSERT INTO driver_locations (order_id, driver_id, lat, lng, created_at) VALUES
(@o_old_transit, @d2, 10.3300000, 123.8980000, NOW() - INTERVAL 2 DAY + INTERVAL 15 MINUTE),
(@o_old_transit, @d2, 10.3280000, 123.8960000, NOW() - INTERVAL 2 DAY + INTERVAL 10 MINUTE),
(@o_old_transit, @d2, 10.3250000, 123.8920000, NOW() - INTERVAL 2 DAY + INTERVAL 1 MINUTE);

INSERT INTO sensor_data (delivery_id, temperature, humidity, is_alert, reading_timestamp, client_dedup_key) VALUES
(LAST_INSERT_ID(), 3.50, 65.00, 0, NOW() - INTERVAL 2 DAY + INTERVAL 15 MINUTE, 'hist-old-1'),
(LAST_INSERT_ID(), 3.80, 66.20, 0, NOW() - INTERVAL 2 DAY + INTERVAL 10 MINUTE, 'hist-old-2'),
(LAST_INSERT_ID(), 4.20, 68.50, 0, NOW() - INTERVAL 2 DAY + INTERVAL 5 MINUTE, 'hist-old-3'),
(LAST_INSERT_ID(), 5.10, 70.30, 1, NOW() - INTERVAL 2 DAY + INTERVAL 1 MINUTE, 'hist-old-4');

-- ============================================================
--  Extended sensor history for the current in_transit delivery
--  (10 readings spanning 20 minutes for chart testing)
-- ============================================================
INSERT INTO sensor_data (delivery_id, temperature, humidity, is_alert, reading_timestamp, client_dedup_key) VALUES
(@del4, 4.00, 68.00, 0, NOW() - INTERVAL 20 MINUTE, 'sample-o4-0'),
(@del4, 4.10, 68.20, 0, NOW() - INTERVAL 19 MINUTE, 'sample-o4-5'),
(@del4, 4.30, 68.80, 0, NOW() - INTERVAL 17 MINUTE, 'sample-o4-6'),
(@del4, 4.50, 69.50, 0, NOW() - INTERVAL 15 MINUTE, 'sample-o4-7'),
(@del4, 4.70, 70.00, 0, NOW() - INTERVAL 13 MINUTE, 'sample-o4-8'),
(@del4, 4.90, 70.80, 0, NOW() - INTERVAL 11 MINUTE, 'sample-o4-9'),
(@del4, 5.20, 71.20, 0, NOW() - INTERVAL 9 MINUTE,  'sample-o4-10'),
(@del4, 5.50, 71.80, 0, NOW() - INTERVAL 7 MINUTE,  'sample-o4-11'),
(@del4, 5.80, 72.00, 0, NOW() - INTERVAL 5 MINUTE,  'sample-o4-12'),
(@del4, 6.20, 72.20, 0, NOW() - INTERVAL 3 MINUTE,  'sample-o4-13');

-- ============================================================
--  Additional retailers for scale testing (outside Cebu City)
-- ============================================================
INSERT INTO retailer (name, store_name, email, phone, password_hash, address, customer_code, lat, lng, account_status) VALUES
('Miguel Reyes', 'Cebu Downtown Mart', 'miguel@sample.kimfresh.test', '09171234506', @pw, '200 Dangul MD, Cebu City', 'SMP0006', 10.3090000, 123.8840000, 'approved');
