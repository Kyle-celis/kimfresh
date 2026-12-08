-- ============================================================
--  KimFresh — sample cold-chain readings
-- ============================================================
--  Fills sensor_data for three existing deliveries so the
--  Cold-Chain Performance report (Analytics) and the per-order
--  "IoT Temperature Log" have something to show:
--
--    order #200 (delivered)  - clean trip with one warm spell
--    order #197 (delivered)  - clean trip, all readings in range
--    order #198 (in transit) - cooling down during the current trip
--
--  Temperatures sit in the 3-7 °C range, humidity in the 60s-70s.
--  The 10 °C warning limit (Analytics::TEMP_THRESHOLD) is only
--  crossed by two consecutive readings on #200, which the report
--  counts as a single violation event.
--
--  Safe to re-run: the sample rows are keyed with a
--  'sample-cold-%' client_dedup_key and deleted first.
--  Deliveries are looked up by order_id, never by hardcoded id.
-- ============================================================

SET @del_200 := (SELECT delivery_id FROM delivery WHERE order_id = 200 ORDER BY delivery_id DESC LIMIT 1);
SET @del_197 := (SELECT delivery_id FROM delivery WHERE order_id = 197 ORDER BY delivery_id DESC LIMIT 1);
SET @del_198 := (SELECT delivery_id FROM delivery WHERE order_id = 198 ORDER BY delivery_id DESC LIMIT 1);

DELETE FROM sensor_data WHERE client_dedup_key LIKE 'sample-cold-%';

-- ------------------------------------------------------------
--  Delivered trip, 3 days ago: steady, with a short warm spell
-- ------------------------------------------------------------
INSERT INTO sensor_data (delivery_id, temperature, humidity, is_alert, reading_timestamp, client_dedup_key) VALUES
(@del_200, 4.80, 68.20, 0, NOW() - INTERVAL 3 DAY + INTERVAL 2 MINUTE,  'sample-cold-200-01'),
(@del_200, 4.60, 68.40, 0, NOW() - INTERVAL 3 DAY + INTERVAL 6 MINUTE,  'sample-cold-200-02'),
(@del_200, 4.40, 68.90, 0, NOW() - INTERVAL 3 DAY + INTERVAL 10 MINUTE, 'sample-cold-200-03'),
(@del_200, 4.20, 69.30, 0, NOW() - INTERVAL 3 DAY + INTERVAL 14 MINUTE, 'sample-cold-200-04'),
(@del_200, 5.10, 70.10, 0, NOW() - INTERVAL 3 DAY + INTERVAL 18 MINUTE, 'sample-cold-200-05'),
(@del_200, 7.40, 71.60, 0, NOW() - INTERVAL 3 DAY + INTERVAL 21 MINUTE, 'sample-cold-200-06'),
(@del_200, 10.80, 72.90, 1, NOW() - INTERVAL 3 DAY + INTERVAL 23 MINUTE, 'sample-cold-200-07'),
(@del_200, 11.30, 73.40, 1, NOW() - INTERVAL 3 DAY + INTERVAL 26 MINUTE, 'sample-cold-200-08'),
(@del_200, 6.90, 71.20, 0, NOW() - INTERVAL 3 DAY + INTERVAL 30 MINUTE, 'sample-cold-200-09'),
(@del_200, 5.20, 69.80, 0, NOW() - INTERVAL 3 DAY + INTERVAL 34 MINUTE, 'sample-cold-200-10'),
(@del_200, 4.70, 68.70, 0, NOW() - INTERVAL 3 DAY + INTERVAL 38 MINUTE, 'sample-cold-200-11'),
(@del_200, 4.50, 68.30, 0, NOW() - INTERVAL 3 DAY + INTERVAL 42 MINUTE, 'sample-cold-200-12');

-- ------------------------------------------------------------
--  Delivered trip, yesterday: stayed comfortably in range
-- ------------------------------------------------------------
INSERT INTO sensor_data (delivery_id, temperature, humidity, is_alert, reading_timestamp, client_dedup_key) VALUES
(@del_197, 5.60, 66.80, 0, NOW() - INTERVAL 1 DAY + INTERVAL 3 MINUTE,  'sample-cold-197-01'),
(@del_197, 5.40, 67.00, 0, NOW() - INTERVAL 1 DAY + INTERVAL 7 MINUTE,  'sample-cold-197-02'),
(@del_197, 5.20, 67.40, 0, NOW() - INTERVAL 1 DAY + INTERVAL 11 MINUTE, 'sample-cold-197-03'),
(@del_197, 5.00, 67.90, 0, NOW() - INTERVAL 1 DAY + INTERVAL 15 MINUTE, 'sample-cold-197-04'),
(@del_197, 4.80, 68.10, 0, NOW() - INTERVAL 1 DAY + INTERVAL 19 MINUTE, 'sample-cold-197-05'),
(@del_197, 4.70, 68.60, 0, NOW() - INTERVAL 1 DAY + INTERVAL 23 MINUTE, 'sample-cold-197-06'),
(@del_197, 4.60, 68.90, 0, NOW() - INTERVAL 1 DAY + INTERVAL 27 MINUTE, 'sample-cold-197-07'),
(@del_197, 4.50, 69.20, 0, NOW() - INTERVAL 1 DAY + INTERVAL 31 MINUTE, 'sample-cold-197-08'),
(@del_197, 4.40, 69.50, 0, NOW() - INTERVAL 1 DAY + INTERVAL 35 MINUTE, 'sample-cold-197-09'),
(@del_197, 4.50, 69.30, 0, NOW() - INTERVAL 1 DAY + INTERVAL 39 MINUTE, 'sample-cold-197-10');

-- ------------------------------------------------------------
--  Current in-transit trip: cooling down over the last hour
-- ------------------------------------------------------------
INSERT INTO sensor_data (delivery_id, temperature, humidity, is_alert, reading_timestamp, client_dedup_key) VALUES
(@del_198, 6.80, 71.00, 0, NOW() - INTERVAL 58 MINUTE, 'sample-cold-198-01'),
(@del_198, 6.50, 70.60, 0, NOW() - INTERVAL 51 MINUTE, 'sample-cold-198-02'),
(@del_198, 6.10, 70.20, 0, NOW() - INTERVAL 44 MINUTE, 'sample-cold-198-03'),
(@del_198, 5.70, 69.80, 0, NOW() - INTERVAL 37 MINUTE, 'sample-cold-198-04'),
(@del_198, 5.40, 69.40, 0, NOW() - INTERVAL 30 MINUTE, 'sample-cold-198-05'),
(@del_198, 5.10, 69.00, 0, NOW() - INTERVAL 23 MINUTE, 'sample-cold-198-06'),
(@del_198, 4.80, 68.70, 0, NOW() - INTERVAL 16 MINUTE, 'sample-cold-198-07'),
(@del_198, 4.60, 68.40, 0, NOW() - INTERVAL 9 MINUTE,  'sample-cold-198-08'),
(@del_198, 4.40, 68.20, 0, NOW() - INTERVAL 2 MINUTE,  'sample-cold-198-09');

-- ============================================================
--  Expected result
--  Analytics > Cold-Chain Performance:
--    31 valid readings, avg ~5.4 °C, max 11.3 °C,
--    1 violation event (the two warm readings on #200),
--    2 hardware alerts, 0 excluded readings.
--  Orders #200, #197 and #198 show an IoT Temperature Log.
-- ============================================================
