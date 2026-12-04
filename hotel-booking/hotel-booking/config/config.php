<?php
// Edit these values to match your XAMPP / hosting setup.
return [
    'db' => [
        // On Railway these come from the MySQL service's variables (MYSQLHOST, ...). On XAMPP the fallbacks after ?: are used.
        'host'    => getenv('MYSQLHOST') ?: '127.0.0.1',
        'port'    => (int)(getenv('MYSQLPORT') ?: 3306),
        'name'    => getenv('MYSQLDATABASE') ?: 'conchita_booking',
        'user'    => getenv('MYSQLUSER') ?: 'root',
        'pass'    => getenv('MYSQLPASSWORD') !== false ? getenv('MYSQLPASSWORD') : '',   // XAMPP default is an empty password
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'name'     => 'Doña Conchita Hotel',
        'timezone' => 'Asia/Manila',
        'base_url' => null,         // null = detect automatically (e.g. /hotel-booking). Set manually if needed.
        'debug'    => getenv('APP_DEBUG') === '1',   // set APP_DEBUG=1 to show errors; true shows error details; keep false for demos/production
    ],
    'upload' => [
        'max_bytes'  => 5 * 1024 * 1024,                 // 5 MB
        'extensions' => ['jpg', 'jpeg', 'png'],
        'mimes'      => ['image/jpeg', 'image/png'],
        'dir'        => dirname(__DIR__) . '/storage/ids', // not publicly reachable (see storage/.htaccess)
    ],
    'accounts' => [
        'require_login_to_book' => true,    // true = guests must sign in (or register) before they can book; false = guests can book without an account
        'min_password_length'   => 8,
    ],
    'security' => [
        'max_failed_logins' => 5,
        'lockout_minutes'   => 15,
        'idle_timeout_min'  => 30,
    ],
];
