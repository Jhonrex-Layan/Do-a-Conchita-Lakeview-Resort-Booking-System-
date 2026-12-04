<?php
/**
 * One-time installer: creates the database, the 12 rooms, and the first administrator.
 * Open http://localhost/hotel-booking/install.php once. It locks itself afterwards.
 */
declare(strict_types=1);
$cfg = require __DIR__ . '/config/config.php';
$lock = __DIR__ . '/storage/installed.lock';
$msg = ''; $ok = false;
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
if (is_file($lock)) { http_response_code(403); exit('Already installed. Delete storage/installed.lock only if you want to reinstall (this ERASES all data).'); }
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $name = trim($_POST['full_name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? '')); $pw = (string)($_POST['password'] ?? '');
    if (strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) $msg = 'Enter a name and a valid email.';
    elseif (strlen($pw) < 8 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) $msg = 'Password needs 8+ characters with letters and numbers.';
    elseif (($_POST['confirm'] ?? '') !== '1') $msg = 'Tick the box: installing creates the database and erases tables with the same names.';
    else {
        try {
            $d = $cfg['db'];
            $pdo = new PDO("mysql:host={$d['host']};port={$d['port']};charset={$d['charset']}", $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $sql = file_get_contents(__DIR__ . '/database/schema.sql');
            $sql = str_replace('conchita_booking', $d['name'], $sql);
            $pdo->exec($sql);
            $pdo->exec('USE `' . str_replace('`', '', $d['name']) . '`');
            $st = $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role) VALUES (?,?,?, 'admin')");
            $st->execute([$name, $email, password_hash($pw, PASSWORD_DEFAULT)]);
            file_put_contents($lock, date('c'));
            $ok = true;
        } catch (Throwable $e) { $msg = 'Install failed: ' . $e->getMessage() . ' (Is MySQL running? Check config/config.php.)'; }
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Install | Doña Conchita Booking</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body style="background:#2a170e;min-height:100vh"><div class="container py-5" style="max-width:520px">
<div class="card p-4 shadow"><div class="text-center"><img src="assets/img/logo-160.png" width="110" alt="Doña Conchita logo"></div>
<h1 class="h4 text-center mt-2">Install the booking system</h1>
<?php if ($ok): ?><div class="alert alert-success">Done. The database and all 12 rooms were created.</div>
<a class="btn btn-dark w-100" href="admin/login.php">Go to staff sign in</a>
<?php else: ?>
<?php if ($msg): ?><div class="alert alert-danger"><?= h($msg) ?></div><?php endif; ?>
<form method="post"><p class="small text-muted">Database: <code><?= h($cfg['db']['name']) ?></code> on <?= h($cfg['db']['host']) ?> (edit <code>config/config.php</code> to change).</p>
<label class="form-label">Administrator name</label><input class="form-control mb-2" name="full_name" required value="<?= h($_POST['full_name'] ?? '') ?>">
<label class="form-label">Administrator email</label><input class="form-control mb-2" type="email" name="email" required value="<?= h($_POST['email'] ?? '') ?>">
<label class="form-label">Password</label><input class="form-control mb-2" type="password" name="password" required autocomplete="new-password">
<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirm" value="1" id="c"><label class="form-check-label small" for="c">I understand this creates the database and replaces tables with the same names.</label></div>
<button class="btn btn-danger w-100">Install</button></form><?php endif; ?></div></div></body></html>
