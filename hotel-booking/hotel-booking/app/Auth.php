<?php
declare(strict_types=1);

class Auth
{
    public static function user(): ?array
    {
        if (empty($_SESSION['uid'])) return null;
        // idle timeout
        $limit = (int)$GLOBALS['CONFIG']['security']['idle_timeout_min'] * 60;
        if (!empty($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > $limit) {
            self::logout();
            return null;
        }
        $_SESSION['last_seen'] = time();
        static $cached = null;
        if ($cached === null || (int)$cached['user_id'] !== (int)$_SESSION['uid']) {
            $cached = Database::one('SELECT user_id, full_name, email, role, is_active FROM users WHERE user_id = ?', [$_SESSION['uid']]);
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
        return $u ? (int)$u['user_id'] : null;
    }

    public static function isAdmin(): bool
    {
        $u = self::user();
        return $u !== null && $u['role'] === 'admin';
    }

    /** Returns null on success, or an error message (deliberately generic). */
    public static function attempt(string $email, string $password): ?string
    {
        $sec = $GLOBALS['CONFIG']['security'];
        $u = Database::one('SELECT * FROM users WHERE email = ?', [$email]);
        $generic = 'Wrong email or password, or the account is disabled.';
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
                Database::run('UPDATE users SET failed_attempts = 0, locked_until = DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE user_id = ?',
                    [(int)$sec['lockout_minutes'], $u['user_id']]);
                Log::add((int)$u['user_id'], 'login_locked', 'user', (int)$u['user_id'], 'Account locked after repeated failures');
            } else {
                Database::run('UPDATE users SET failed_attempts = ? WHERE user_id = ?', [$fails, $u['user_id']]);
            }
            return $generic;
        }
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            Database::run('UPDATE users SET password_hash = ? WHERE user_id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['user_id']]);
        }
        Database::run('UPDATE users SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE user_id = ?', [$u['user_id']]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['user_id'];
        $_SESSION['last_seen'] = time();
        Log::add((int)$u['user_id'], 'login', 'user', (int)$u['user_id'], 'Signed in');
        return null;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']);
        }
        session_destroy();
        session_start();
    }

    public static function needLogin(): array
    {
        $u = self::user();
        if (!$u) {
            flash('warn', 'Please sign in to continue.');
            redirect('admin/login.php');
        }
        return $u;
    }

    public static function needAdmin(): array
    {
        $u = self::needLogin();
        if ($u['role'] !== 'admin') {
            http_response_code(403);
            exit('Only administrators can open this page.');
        }
        return $u;
    }
}
