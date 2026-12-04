-- OPTIONAL manual upgrade for an existing install (the app also does this automatically the first time any page loads).
-- Run in phpMyAdmin against the conchita_booking database.
CREATE TABLE IF NOT EXISTS customers (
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
ALTER TABLE bookings ADD COLUMN customer_id INT UNSIGNED NULL AFTER guest_id, ADD KEY idx_booking_customer (customer_id);
ALTER TABLE bookings ADD CONSTRAINT fk_booking_customer FOREIGN KEY (customer_id) REFERENCES customers (customer_id) ON DELETE SET NULL;
