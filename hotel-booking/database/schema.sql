-- Doña Conchita Hotel - Hotel Room Booking System
-- MySQL 5.7+/8.x or MariaDB 10.4+ (XAMPP).  Engine: InnoDB (transactions + row locking)
-- Import with phpMyAdmin or:  mysql -u root < database/schema.sql
-- (The admin account is created by install.php, which hashes the password with password_hash().)

CREATE DATABASE IF NOT EXISTS conchita_booking CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE conchita_booking;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS activity_logs, settings, rates, stay_records, payments, booking_charges, breakfast_requests,
  extra_bed_requests, guest_ids, booking_status_history, bookings, room_blocks, rooms, room_categories, guests, customers, users;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------- users (administrators and front desk staff)
CREATE TABLE users (
  user_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name       VARCHAR(100) NOT NULL,
  email           VARCHAR(120) NOT NULL,
  password_hash   VARCHAR(255) NOT NULL,
  role            ENUM('admin','staff') NOT NULL DEFAULT 'staff',
  is_active       TINYINT(1) NOT NULL DEFAULT 1,
  failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until    DATETIME NULL,
  last_login_at   DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- customers (guest accounts: sign in to book faster and see your bookings)
CREATE TABLE customers (
  customer_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name       VARCHAR(100) NOT NULL,
  email           VARCHAR(120) NOT NULL,
  phone           VARCHAR(30) NOT NULL,
  password_hash   VARCHAR(255) NOT NULL,
  is_active       TINYINT(1) NOT NULL DEFAULT 1,
  failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until    DATETIME NULL,
  last_login_at   DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (customer_id),
  UNIQUE KEY uq_customers_email (email)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- room categories
CREATE TABLE room_categories (
  category_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name            VARCHAR(50) NOT NULL,
  description     TEXT NULL,
  rate            DECIMAL(10,2) NOT NULL,
  capacity_min    TINYINT UNSIGNED NOT NULL,
  capacity_max    TINYINT UNSIGNED NOT NULL,
  free_breakfast  TINYINT UNSIGNED NOT NULL,
  has_balcony     TINYINT(1) NOT NULL DEFAULT 0,
  amenities       VARCHAR(255) NULL,
  photo_url       VARCHAR(255) NULL,
  PRIMARY KEY (category_id),
  UNIQUE KEY uq_category_name (name)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- rooms
CREATE TABLE rooms (
  room_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  room_number     VARCHAR(10) NOT NULL,
  category_id     INT UNSIGNED NOT NULL,
  floor           TINYINT UNSIGNED NOT NULL,
  is_active       TINYINT(1) NOT NULL DEFAULT 1,
  notes           VARCHAR(255) NULL,
  photo_url       VARCHAR(255) NULL,                         -- this room's own photo (falls back to its category photo)
  PRIMARY KEY (room_id),
  UNIQUE KEY uq_room_number (room_number),
  KEY idx_rooms_floor (floor),
  CONSTRAINT fk_rooms_category FOREIGN KEY (category_id) REFERENCES room_categories (category_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- maintenance blocks (room under maintenance)
CREATE TABLE room_blocks (
  block_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  room_id         INT UNSIGNED NOT NULL,
  start_date      DATE NOT NULL,
  end_date        DATE NOT NULL,           -- last blocked night (inclusive)
  reason          VARCHAR(255) NULL,
  created_by      INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (block_id),
  KEY idx_blocks_room_dates (room_id, start_date, end_date),
  CONSTRAINT fk_blocks_room FOREIGN KEY (room_id) REFERENCES rooms (room_id),
  CONSTRAINT fk_blocks_user FOREIGN KEY (created_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- guests
CREATE TABLE guests (
  guest_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name       VARCHAR(100) NOT NULL,
  phone           VARCHAR(30) NOT NULL,
  email           VARCHAR(120) NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (guest_id),
  KEY idx_guests_phone (phone),
  KEY idx_guests_name (full_name)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- bookings
CREATE TABLE bookings (
  booking_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_ref     VARCHAR(20) NOT NULL,                      -- HB-YYYYMMDD-XXXX
  guest_id        INT UNSIGNED NOT NULL,
  customer_id     INT UNSIGNED NULL,                         -- set when a signed-in guest made the booking
  room_id         INT UNSIGNED NOT NULL,
  check_in        DATE NOT NULL,
  check_out       DATE NOT NULL,
  nights          SMALLINT UNSIGNED NOT NULL,
  num_guests      TINYINT UNSIGNED NOT NULL,
  status          ENUM('Pending','Confirmed','Rejected','Checked-in','Checked-out','Cancelled','No-show') NOT NULL DEFAULT 'Pending',
  payment_status  ENUM('Unpaid','Partially Paid','Fully Paid') NOT NULL DEFAULT 'Unpaid',
  source          ENUM('online','walk_in','phone') NOT NULL DEFAULT 'online',
  special_requests TEXT NULL,
  cancel_reason   VARCHAR(255) NULL,                         -- required when a guest cancels online
  room_charge     DECIMAL(10,2) NOT NULL DEFAULT 0,
  extra_bed_charge DECIMAL(10,2) NOT NULL DEFAULT 0,
  breakfast_charge DECIMAL(10,2) NOT NULL DEFAULT 0,
  other_charges   DECIMAL(10,2) NOT NULL DEFAULT 0,
  tax_amount      DECIMAL(10,2) NOT NULL DEFAULT 0,
  total_amount    DECIMAL(10,2) NOT NULL DEFAULT 0,
  amount_paid     DECIMAL(10,2) NOT NULL DEFAULT 0,
  created_by      INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (booking_id),
  UNIQUE KEY uq_booking_ref (booking_ref),
  KEY idx_booking_room_dates (room_id, check_in, check_out),
  KEY idx_booking_status (status),
  KEY idx_booking_customer (customer_id),
  KEY idx_booking_dates (check_in, check_out),
  CONSTRAINT fk_booking_guest FOREIGN KEY (guest_id) REFERENCES guests (guest_id),
  CONSTRAINT fk_booking_room  FOREIGN KEY (room_id)  REFERENCES rooms (room_id),
  CONSTRAINT fk_booking_user  FOREIGN KEY (created_by) REFERENCES users (user_id) ON DELETE SET NULL,
  CONSTRAINT fk_booking_customer FOREIGN KEY (customer_id) REFERENCES customers (customer_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE booking_status_history (
  history_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_id      INT UNSIGNED NOT NULL,
  old_status      VARCHAR(20) NULL,
  new_status      VARCHAR(20) NOT NULL,
  changed_by      INT UNSIGNED NULL,
  changed_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  note            VARCHAR(255) NULL,
  PRIMARY KEY (history_id),
  KEY idx_hist_booking (booking_id),
  CONSTRAINT fk_hist_booking FOREIGN KEY (booking_id) REFERENCES bookings (booking_id) ON DELETE CASCADE,
  CONSTRAINT fk_hist_user FOREIGN KEY (changed_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- guest identification documents (files live outside public access)
CREATE TABLE guest_ids (
  id_doc_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  guest_id        INT UNSIGNED NOT NULL,
  booking_id      INT UNSIGNED NOT NULL,
  stored_name     VARCHAR(80) NOT NULL,          -- random file name inside /storage/ids
  original_name   VARCHAR(255) NULL,
  mime_type       VARCHAR(50) NOT NULL,
  file_size       INT UNSIGNED NOT NULL,
  verification    ENUM('Pending','Verified','Rejected') NOT NULL DEFAULT 'Pending',
  verified_by     INT UNSIGNED NULL,
  verified_at     DATETIME NULL,
  remarks         VARCHAR(255) NULL,
  uploaded_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_doc_id),
  UNIQUE KEY uq_idfile (stored_name),
  KEY idx_ids_booking (booking_id),
  CONSTRAINT fk_ids_guest   FOREIGN KEY (guest_id)   REFERENCES guests (guest_id),
  CONSTRAINT fk_ids_booking FOREIGN KEY (booking_id) REFERENCES bookings (booking_id) ON DELETE CASCADE,
  CONSTRAINT fk_ids_user    FOREIGN KEY (verified_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- extra bed and breakfast requests
CREATE TABLE extra_bed_requests (
  request_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_id      INT UNSIGNED NOT NULL,
  quantity        TINYINT UNSIGNED NOT NULL,
  unit_price      DECIMAL(10,2) NOT NULL,
  amount          DECIMAL(10,2) NOT NULL,
  status          ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  reviewed_by     INT UNSIGNED NULL,
  reviewed_at     DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (request_id),
  UNIQUE KEY uq_bed_booking (booking_id),
  CONSTRAINT fk_bed_booking FOREIGN KEY (booking_id) REFERENCES bookings (booking_id) ON DELETE CASCADE,
  CONSTRAINT fk_bed_user FOREIGN KEY (reviewed_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE breakfast_requests (
  request_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_id      INT UNSIGNED NOT NULL,
  persons         TINYINT UNSIGNED NOT NULL,      -- persons who want breakfast each day
  free_allowance  TINYINT UNSIGNED NOT NULL,
  extra_persons   TINYINT UNSIGNED NOT NULL,      -- persons beyond the free allowance
  nights          SMALLINT UNSIGNED NOT NULL,
  unit_price      DECIMAL(10,2) NOT NULL,
  amount          DECIMAL(10,2) NOT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (request_id),
  UNIQUE KEY uq_bf_booking (booking_id),
  CONSTRAINT fk_bf_booking FOREIGN KEY (booking_id) REFERENCES bookings (booking_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- additional service charges, payments, stay records
CREATE TABLE booking_charges (
  charge_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_id      INT UNSIGNED NOT NULL,
  description     VARCHAR(150) NOT NULL,
  amount          DECIMAL(10,2) NOT NULL,
  added_by        INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (charge_id),
  KEY idx_charge_booking (booking_id),
  CONSTRAINT fk_charge_booking FOREIGN KEY (booking_id) REFERENCES bookings (booking_id) ON DELETE CASCADE,
  CONSTRAINT fk_charge_user FOREIGN KEY (added_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE payments (
  payment_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_id      INT UNSIGNED NOT NULL,
  amount          DECIMAL(10,2) NOT NULL,
  method          ENUM('Cash','GCash','Bank Transfer','Card','Other') NOT NULL DEFAULT 'Cash',
  reference_no    VARCHAR(60) NULL,
  note            VARCHAR(255) NULL,
  received_by     INT UNSIGNED NULL,
  paid_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (payment_id),
  KEY idx_pay_booking (booking_id),
  KEY idx_pay_date (paid_at),
  CONSTRAINT fk_pay_booking FOREIGN KEY (booking_id) REFERENCES bookings (booking_id) ON DELETE CASCADE,
  CONSTRAINT fk_pay_user FOREIGN KEY (received_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE stay_records (
  stay_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_id      INT UNSIGNED NOT NULL,
  checked_in_at   DATETIME NOT NULL,
  checked_in_by   INT UNSIGNED NULL,
  id_checked      TINYINT(1) NOT NULL DEFAULT 0,
  checked_out_at  DATETIME NULL,
  checked_out_by  INT UNSIGNED NULL,
  PRIMARY KEY (stay_id),
  UNIQUE KEY uq_stay_booking (booking_id),
  CONSTRAINT fk_stay_booking FOREIGN KEY (booking_id) REFERENCES bookings (booking_id) ON DELETE CASCADE,
  CONSTRAINT fk_stay_in_user FOREIGN KEY (checked_in_by) REFERENCES users (user_id) ON DELETE SET NULL,
  CONSTRAINT fk_stay_out_user FOREIGN KEY (checked_out_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- weekend / seasonal rate rules and settings
CREATE TABLE rates (
  rate_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  category_id     INT UNSIGNED NOT NULL,
  rate_name       VARCHAR(50) NOT NULL,
  rate_type       ENUM('weekend','seasonal') NOT NULL,
  start_date      DATE NULL,
  end_date        DATE NULL,
  rate_amount     DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (rate_id),
  KEY idx_rates_cat (category_id),
  CONSTRAINT fk_rates_cat FOREIGN KEY (category_id) REFERENCES room_categories (category_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE settings (
  setting_key     VARCHAR(50) NOT NULL,
  setting_value   VARCHAR(255) NOT NULL,
  description     VARCHAR(255) NULL,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB;

CREATE TABLE activity_logs (
  log_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         INT UNSIGNED NULL,
  action          VARCHAR(60) NOT NULL,
  entity          VARCHAR(40) NULL,
  entity_id       INT UNSIGNED NULL,
  details         VARCHAR(500) NULL,
  ip_address      VARCHAR(45) NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (log_id),
  KEY idx_log_created (created_at),
  CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ================================================================ SEED DATA
INSERT INTO room_categories (category_id, name, description, rate, capacity_min, capacity_max, free_breakfast, has_balcony, amenities, photo_url) VALUES
 (1, 'Matrimonial', 'A comfortable room with a matrimonial bed, good for couples and small families.', 1500.00, 2, 4, 2, 0,
     'Matrimonial bed, Free breakfast for 2 persons, Extra bed available', 'assets/img/rooms/room-matrimonial.jpg'),
 (2, 'Superior Room', 'A spacious room with its own private balcony.', 2500.00, 2, 4, 2, 1,
     'Private balcony, Free breakfast for 2 persons, Extra bed available', 'assets/img/rooms/room-superior.jpg'),
 (3, 'Presidential Suite', 'Our largest room, made for big families and groups of up to ten.', 5500.00, 4, 10, 4, 0,
     'Free breakfast for 4 persons, Extra beds available, Room for groups', 'assets/img/rooms/room-presidential.jpg');

INSERT INTO rooms (room_id, room_number, category_id, floor) VALUES
 (1,  '1',  2, 2),
 (2,  '2',  1, 2),
 (3,  '3',  1, 2),
 (4,  '4',  2, 2),
 (5,  '5',  1, 2),
 (6,  '6',  3, 2),
 (7,  '7',  2, 3),
 (8,  '8',  1, 3),
 (9,  '9',  1, 3),
 (10, '10', 2, 3),
 (11, '11', 1, 3),
 (12, '12', 3, 3);

INSERT INTO settings (setting_key, setting_value, description) VALUES
 ('extra_bed_price',    '150',      'Price of one extra bed (PHP)'),
 ('extra_bed_mode',     'per_stay', 'How the extra bed is charged: per_stay (once per booking) or per_night'),
 ('breakfast_price',    '150',      'Price of one additional breakfast per person per day (PHP)'),
 ('tax_rate',           '0',        'Tax in percent, added to the booking subtotal (0 = none)'),
 ('service_charge',     '0',        'Service charge in percent, added to the booking subtotal (0 = none)'),
 ('pending_hold_hours', '48',       'Hours a Pending Verification booking keeps its room before it expires (0 = never expire)'),
 ('max_advance_days',   '365',      'How far ahead guests may book (days)'),
 ('hotel_phone',        '',         'Phone number shown on confirmations'),
 ('hotel_address',      'Doña Conchita Hotel', 'Address line shown on confirmations and receipts');
