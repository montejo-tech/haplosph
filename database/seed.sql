-- Starter data: settings, service list and service areas. Safe to re-run (INSERT IGNORE).
-- No user accounts are created here: the first admin is made at /setup.

INSERT IGNORE INTO settings (name, value) VALUES
  ('commission_rate', '20'),          -- % of the service price kept by HaplosPH
  ('travel_base_fee', '50'),          -- ₱ added to every home-service booking
  ('travel_fee_per_km', '15'),        -- ₱ per km after the first 2 km
  ('min_booking_lead_minutes', '30'), -- earliest a booking can start, from now
  ('accept_timeout_minutes', '15'),   -- pending bookings auto-expire after this
  ('auto_resting_after_missed', '3'), -- technician set to Resting after this many missed requests in a row
  ('first_booking_discount', '100'),  -- ₱ off a customer's first completed booking
  ('support_email', 'support@haplosph.com');

INSERT IGNORE INTO service_categories (id, name, group_name, sort_order) VALUES
  (1, 'Spa & Massage', 'wellness', 1),
  (2, 'Nail', 'beauty', 2),
  (3, 'Hair Removal', 'beauty', 3);

INSERT IGNORE INTO services (category_id, name, description, min_price, max_price, sort_order) VALUES
  (1, 'Oil Massage', 'Full body massage with oil', 400, 2500, 1),
  (1, 'Massage Without Oil', 'Dry full body massage', 400, 2500, 2),
  (1, 'Aroma Massage', 'Relaxing massage with essential oils', 500, 3000, 3),
  (1, 'Thai Massage', 'Stretching and pressure-point massage', 500, 3000, 4),
  (1, 'Foot Massage', 'Foot and lower-leg reflexology', 300, 1500, 5),
  (1, 'Neck Shoulder Massage', 'Focused neck, shoulder and upper back', 250, 1500, 6),
  (2, 'Gel Manicure', NULL, 300, 1500, 1),
  (2, 'Gel Pedicure', NULL, 300, 1500, 2),
  (2, 'Nail Extensions', NULL, 500, 3000, 3),
  (3, 'Underarm Waxing', NULL, 200, 1000, 1),
  (3, 'Bikini Waxing', NULL, 400, 2000, 2),
  (3, 'Chest Waxing', NULL, 300, 1500, 3),
  (3, 'Stomach Waxing', NULL, 300, 1500, 4),
  (3, 'Full Leg Waxing', NULL, 500, 2500, 5),
  (3, 'Full Arm Waxing', NULL, 400, 2000, 6),
  (3, 'Korean Full Body Scrub', NULL, 800, 3500, 7);

INSERT IGNORE INTO areas (province, district, lat, lng) VALUES
  ('Batangas', 'Batangas City', 13.756500, 121.058300),
  ('Batangas', 'Bauan', 13.791700, 121.008300),
  ('Batangas', 'Calaca City', 13.930000, 120.813100),
  ('Batangas', 'Lemery', 13.881700, 120.913100),
  ('Batangas', 'Lipa City', 13.941100, 121.163100),
  ('Batangas', 'Mabini', 13.750000, 120.933300),
  ('Batangas', 'Nasugbu', 14.072200, 120.632800),
  ('Batangas', 'San Juan', 13.826400, 121.395600),
  ('Batangas', 'Santo Tomas City', 14.107800, 121.141400),
  ('Batangas', 'Taal', 13.879700, 120.923600),
  ('Batangas', 'Tanauan City', 14.086300, 121.150000),
  ('Cavite', 'Bacoor', 14.459000, 120.929000),
  ('Cavite', 'Dasmariñas', 14.329400, 120.936700),
  ('Cavite', 'Imus', 14.429700, 120.936700),
  ('Laguna', 'Calamba', 14.211700, 121.165300),
  ('Laguna', 'San Pedro', 14.359500, 121.047300),
  ('Laguna', 'Santa Rosa', 14.312200, 121.111400),
  ('Metro Manila', 'Makati', 14.554700, 121.024400),
  ('Metro Manila', 'Mandaluyong', 14.579400, 121.035900),
  ('Metro Manila', 'Manila', 14.599500, 120.984200),
  ('Metro Manila', 'Pasig', 14.576400, 121.085100),
  ('Metro Manila', 'Quezon City', 14.676000, 121.043700),
  ('Metro Manila', 'Taguig', 14.517600, 121.050900);
