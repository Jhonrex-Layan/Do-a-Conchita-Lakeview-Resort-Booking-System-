<?php
declare(strict_types=1);

/** Guest accounts (table `customers`). Staff sign in through Auth; guests sign in through here. Both use the same hardened session. */
class Account
{
    public static function user(): ?array
    {
        if (empty($_SESSION['cid'])) return null;
        $limit = (int)$GLOBALS['CONFIG']['security']['idle_timeout_min'] * 60 * 4;   // guests get a longer idle window than staff
        if (!empty($_SESSION['c_seen']) && time() - $_SESSION['c_seen'] > $limit) {
            self::logout();
            return null;
        }
        $_SESSION['c_seen'] = time();
        static $cached = null;
        if ($cached === null || (int)$cached['customer_id'] !== (int)$_SESSION['cid']) {
            $cached = Database::one('SELECT customer_id, full_name, email, phone, is_active FROM customers WHERE customer_id = ?', [$_SESSION['cid']]);
        }
        if (!$cached || !(int)$cached['is_active']) {
            self::logout();
            return null;
        }
        return $cached;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int)$u['customer_id'] : null;
    }

    public static function need(string $next = ''): array
    {
        $u = self::user();
        if (!$u) {
            flash('warn', 'Please sign in to see your account.');
            redirect('login.php' . ($next !== '' ? '?next=' . rawurlencode($next) : ''));
        }
        return $u;
    }

    /** Only lets the guest go back to a page inside this site (never to another website or the admin area). */
    public static function safeNext(string $next): string
    {
        $next = ltrim(trim($next), '/');
        if ($next === '' || str_starts_with($next, 'admin/')) return '';
        return preg_match('#^[A-Za-z0-9_\-/]+\.php(\?[A-Za-z0-9_=&%.\-]*)?$#', $next) ? $next : '';
    }

    public static function passwordProblem(string $pw): ?string
    {
        $min = (int)($GLOBALS['CONFIG']['accounts']['min_password_length'] ?? 8);
        if (strlen($pw) < $min || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) {
            return "Password needs at least $min characters with letters and numbers.";
        }
        return null;
    }

    /** @return array{ok:bool,errors:string[],id?:int} */
    public static function register(string $name, string $email, string $phone, string $password, string $confirm): array
    {
        $errors = [];
        $email = strtolower(trim($email));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $errors[] = 'Enter your full name.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) $errors[] = 'Enter a valid email address.';
        if (!BookingService::validatePhone($phone)) $errors[] = 'Enter an active phone number (7 to 15 digits).';
        if ($p = self::passwordProblem($password)) $errors[] = $p;
        elseif ($password !== $confirm) $errors[] = 'The two passwords do not match.';
        if (!$errors) {
            $taken = Database::value('SELECT 1 FROM customers WHERE email = ?', [$email])
                  || Database::value('SELECT 1 FROM users WHERE email = ?', [$email]);
            if ($taken) $errors[] = 'An account with this email already exists. Try signing in instead.';
        }
        if ($errors) return ['ok' => false, 'errors' => $errors];

        $id = Database::insert('INSERT INTO customers (full_name, email, phone, password_hash) VALUES (?,?,?,?)',
            [$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT)]);
        Log::add(null, 'guest_registered', 'customer', $id, 'New guest account');
        return ['ok' => true, 'errors' => [], 'id' => $id];
    }

    public static function start(int $customerId): void
    {
        session_regenerate_id(true);
        $_SESSION['cid'] = $customerId;
        $_SESSION['c_seen'] = time();
    }

    /** Returns null on success, or a deliberately generic error message. */
    public static function attempt(string $email, string $password): ?string
    {
        $sec = $GLOBALS['CONFIG']['security'];
        $u = Database::one('SELECT * FROM customers WHERE email = ?', [strtolower(trim($email))]);
        $generic = 'Wrong email or password.';
        if (!$u) {
            password_verify($password, '$2y$10$usesomesillystringforsalt.usesomesillystringfore'); // keep timing similar
            return $generic;
        }
        if ($u['locked_until'] && strtotime($u['locked_until']) > time()) {
            return 'Too many failed attempts. Try again in a few minutes.';
        }
        if (!(int)$u['is_active'] || !password_verify($password, $u['password_hash'])) {
            $fails = (int)$u['failed_attempts'] + 1;
            if ($fails >= (int)$sec['max_failed_logins']) {
                Database::run('UPDATE customers SET failed_attempts = 0, locked_until = DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE customer_id = ?',
                    [(int)$sec['lockout_minutes'], $u['customer_id']]);
            } else {
                Database::run('UPDATE customers SET failed_attempts = ? WHERE customer_id = ?', [$fails, $u['customer_id']]);
            }
            return $generic;
        }
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            Database::run('UPDATE customers SET password_hash = ? WHERE customer_id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['customer_id']]);
        }
        Database::run('UPDATE customers SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE customer_id = ?', [$u['customer_id']]);
        self::start((int)$u['customer_id']);
        return null;
    }

    public static function logout(): void
    {
        unset($_SESSION['cid'], $_SESSION['c_seen'], $_SESSION['last_booking'], $_SESSION['guest_ok']);
        session_regenerate_id(true);
    }

    /** Bookings that belong to this account, newest first. */
    public static function bookings(int $customerId): array
    {
        return Database::all('SELECT b.booking_id, b.booking_ref, b.check_in, b.check_out, b.nights, b.num_guests, b.status, b.total_amount, b.payment_status, b.created_at, b.breakfast_charge,
                                     r.room_number, r.floor, c.name AS category_name, COALESCE(eb.quantity, 0) AS extra_beds
                              FROM bookings b JOIN rooms r ON r.room_id = b.room_id JOIN room_categories c ON c.category_id = r.category_id
                              LEFT JOIN extra_bed_requests eb ON eb.booking_id = b.booking_id AND eb.status <> \'Rejected\'
                              WHERE b.customer_id = ? ORDER BY b.check_in DESC, b.booking_id DESC', [$customerId]);
    }
}
