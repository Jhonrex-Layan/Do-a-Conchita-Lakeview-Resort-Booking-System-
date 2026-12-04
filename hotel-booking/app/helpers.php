<?php
declare(strict_types=1);

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $path = ''): string { return BASE_URL . '/' . ltrim($path, '/'); }
function asset(string $path): string {
    $path = ltrim($path, '/');
    $file = dirname(__DIR__) . '/assets/' . $path;
    // cache-bust with the file's modified time so browsers pick up CSS/image changes right away
    return url('assets/' . $path) . (is_file($file) ? '?v=' . filemtime($file) : '');
}
function money($n): string { return '₱' . number_format((float)$n, 2); }
/** Price without cents when it is a whole number, as on the home page cards: ₱1,500 */
function money_short($n): string { $n = (float)$n; return '₱' . number_format($n, fmod($n, 1.0) === 0.0 ? 0 : 2); }
function redirect(string $path): void { header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path))); exit; }
function today(): string { return date('Y-m-d'); }
function nowdt(): string { return date('Y-m-d H:i:s'); }
function fmt_date(?string $d): string { return $d ? date('M j, Y', strtotime($d)) : '—'; }
function fmt_dt(?string $d): string { return $d ? date('M j, Y g:i A', strtotime($d)) : '—'; }
function ordinal_floor(int $f): string { return $f === 2 ? '2nd Floor' : ($f === 3 ? '3rd Floor' : $f . 'th Floor'); }
function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }

function valid_date(?string $d): bool {
    if (!$d || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return false;
    [$y, $m, $day] = array_map('intval', explode('-', $d));
    return checkdate($m, $day, $y);
}
function days_between(string $a, string $b): int {
    return (int)round((strtotime($b) - strtotime($a)) / 86400);
}

// ---- flash messages
function flash(string $type, string $msg): void { $_SESSION['flash'][] = ['t' => $type, 'm' => $msg]; }
function flash_render(): string {
    $out = '';
    foreach ($_SESSION['flash'] ?? [] as $f) {
        $cls = ['ok' => 'success', 'err' => 'danger', 'warn' => 'warning', 'info' => 'info'][$f['t']] ?? 'info';
        $out .= '<div class="alert alert-' . $cls . ' alert-dismissible fade show" role="alert">' . e($f['m'])
              . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
    }
    unset($_SESSION['flash']);
    return $out;
}

// ---- CSRF
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    $ok = isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string)$_POST['csrf']);
    if (!$ok) {
        http_response_code(419);
        exit('Your session expired or the form was invalid. Go back, reload the page and try again.');
    }
}
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function post(string $k, $default = ''): string { return trim((string)($_POST[$k] ?? $default)); }
function get(string $k, $default = ''): string { return trim((string)($_GET[$k] ?? $default)); }

function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// ---- labels and badges
function status_label(string $s): string {
    return ['Pending' => 'Pending Verification', 'Confirmed' => 'Confirmed', 'Rejected' => 'Rejected',
            'Checked-in' => 'Checked In', 'Checked-out' => 'Completed', 'Cancelled' => 'Cancelled', 'No-show' => 'No-show'][$s] ?? $s;
}
function status_badge(string $s): string {
    $c = ['Pending' => 'pending', 'Confirmed' => 'reserved', 'Rejected' => 'rejected', 'Checked-in' => 'occupied',
          'Checked-out' => 'done', 'Cancelled' => 'cancelled', 'No-show' => 'cancelled'][$s] ?? 'done';
    return '<span class="chip chip-' . $c . '">' . e(status_label($s)) . '</span>';
}
function room_status_badge(string $s): string {
    $c = ['Available' => 'available', 'Pending Verification' => 'pending', 'Reserved' => 'reserved',
          'Occupied' => 'occupied', 'Under Maintenance' => 'maint'][$s] ?? 'done';
    return '<span class="chip chip-' . $c . '">' . e($s) . '</span>';
}
function pay_badge(string $s): string {
    $c = ['Unpaid' => 'rejected', 'Partially Paid' => 'pending', 'Fully Paid' => 'available'][$s] ?? 'done';
    return '<span class="chip chip-' . $c . '">' . e($s) . '</span>';
}
