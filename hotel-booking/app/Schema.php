<?php
declare(strict_types=1);

/**
 * Brings an older install up to date without the person having to re-import anything.
 * Adds the guest-accounts table and bookings.customer_id the first time any page runs. Safe to run again.
 */
class Schema
{
    private const VERSION = 5;

    public static function ensure(): void
    {
        if (($_SESSION['schema_v'] ?? 0) >= self::VERSION) return;

        Database::run('CREATE TABLE IF NOT EXISTS customers (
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
        ) ENGINE=InnoDB');

        $has = (int)Database::value("SELECT COUNT(*) FROM information_schema.COLUMNS
                                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'customer_id'");
        if (!$has) {
            Database::run('ALTER TABLE bookings ADD COLUMN customer_id INT UNSIGNED NULL AFTER guest_id, ADD KEY idx_booking_customer (customer_id)');
            try {
                Database::run('ALTER TABLE bookings ADD CONSTRAINT fk_booking_customer FOREIGN KEY (customer_id) REFERENCES customers (customer_id) ON DELETE SET NULL');
            } catch (Throwable $ex) {
                error_log('Optional foreign key skipped: ' . $ex->getMessage());   // the column works fine without it
            }
        }
        // per-room photos (the real room pictures; admins can still change rooms.photo_url later)
        $hasPhoto = (int)Database::value("SELECT COUNT(*) FROM information_schema.COLUMNS
                                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'photo_url'");
        if (!$hasPhoto) Database::run('ALTER TABLE rooms ADD COLUMN photo_url VARCHAR(255) NULL AFTER notes');
        // category renames: Standard -> Superior Room, Residential -> Presidential Suite
        Database::run("UPDATE room_categories SET name = 'Superior Room' WHERE name = 'Standard'");
        Database::run("UPDATE room_categories SET name = 'Presidential Suite' WHERE name = 'Residential'");
        // room pictures: the three category pictures; replaces the older default pictures, keeps any custom one an admin set
        $catPhotos = ['Presidential Suite' => 'room-presidential.jpg', 'Matrimonial' => 'room-matrimonial.jpg', 'Superior Room' => 'room-superior.jpg'];
        foreach ($catPhotos as $name => $file) {
            Database::run("UPDATE room_categories SET photo_url = ? WHERE name = ?", ['assets/img/rooms/' . $file, $name]);
            Database::run("UPDATE rooms r JOIN room_categories c ON c.category_id = r.category_id
                           SET r.photo_url = c.photo_url
                           WHERE c.name = ? AND (r.photo_url IS NULL OR r.photo_url = '' OR r.photo_url LIKE 'assets/img/rooms/room-%')", [$name]);
        }
        // why a guest cancelled (required for online cancellations)
        $hasReason = (int)Database::value("SELECT COUNT(*) FROM information_schema.COLUMNS
                                           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'cancel_reason'");
        if (!$hasReason) Database::run('ALTER TABLE bookings ADD COLUMN cancel_reason VARCHAR(255) NULL AFTER special_requests');
        $_SESSION['schema_v'] = self::VERSION;
    }
}
