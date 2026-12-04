<?php
/** Printable booking confirmation, billing statement and payment receipt. */
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Auth::needLogin();
$id = (int)get('id');
$b = BookingService::booking($id);
if (!$b) { http_response_code(404); exit('Booking not found.'); }
$type = in_array(get('type'), ['confirmation', 'statement', 'receipt'], true) ? get('type') : 'confirmation';
$charges = Database::all('SELECT * FROM booking_charges WHERE booking_id = ?', [$id]);
$payments = Database::all('SELECT p.*, u.full_name AS by_name FROM payments p LEFT JOIN users u ON u.user_id = p.received_by WHERE p.booking_id = ? ORDER BY p.payment_id', [$id]);
$one = (int)get('payment');
if ($type === 'receipt' && $one) $payments = array_values(array_filter($payments, fn($p) => (int)$p['payment_id'] === $one));
$heading = ['confirmation' => 'Booking confirmation', 'statement' => 'Billing statement', 'receipt' => 'Official receipt'][$type];
$balance = max(0, (float)$b['total_amount'] - (float)$b['amount_paid']);
Log::add((int)$user['user_id'], 'printed_' . $type, 'booking', $id, $b['booking_ref']);
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($heading) ?> <?= e($b['booking_ref']) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Geologica:wght@400;500;600;700&family=Fragment+Mono&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="<?= asset('css/app.css') ?>" rel="stylesheet"></head>
<body style="background:#f4efe9">
<div class="text-center mt-3 no-print"><button class="btn btn-oxblood" onclick="window.print()">Print</button> <a class="btn btn-outline-secondary" href="<?= url('admin/booking.php?id=' . $id) ?>">Back</a></div>
<div class="doc">
  <div class="doc-head"><img src="<?= asset('img/logo-160.png') ?>" alt="Doña Conchita logo">
    <div><div class="display-font h4 mb-0"><?= e(APP_NAME) ?></div><div class="small text-muted"><?= e(Settings::get('hotel_address')) ?><?= Settings::get('hotel_phone') ? ' · ' . e(Settings::get('hotel_phone')) : '' ?></div></div>
    <div class="ms-auto text-end"><div class="h5 mb-0"><?= e($heading) ?></div><div class="small">Printed <?= fmt_dt(nowdt()) ?></div></div></div>
  <table><tr><th style="width:30%">Booking reference</th><td><strong><?= e($b['booking_ref']) ?></strong> · <?= e(status_label($b['status'])) ?></td></tr>
    <tr><th>Guest</th><td><?= e($b['full_name']) ?> · <?= e($b['phone']) ?></td></tr>
    <tr><th>Room</th><td><?= e($b['room_number']) ?> · <?= e($b['category_name']) ?> · <?= e(ordinal_floor((int)$b['floor'])) ?></td></tr>
    <tr><th>Stay</th><td><?= fmt_date($b['check_in']) ?> to <?= fmt_date($b['check_out']) ?> (<?= (int)$b['nights'] ?> night<?= (int)$b['nights'] === 1 ? '' : 's' ?>) · <?= (int)$b['num_guests'] ?> guest(s)</td></tr></table>
  <?php if ($type === 'confirmation' && $b['status'] === 'Pending'): ?><p class="mt-3"><strong>Not yet confirmed.</strong> This request is waiting for ID verification.</p><?php endif; ?>
  <?php if ($type !== 'receipt'): ?>
  <h2 class="h6 mt-4">Charges</h2>
  <table><tr><td>Room: <?= (int)$b['nights'] ?> night(s) at <?= money($b['base_rate']) ?></td><td class="r"><?= money($b['room_charge']) ?></td></tr>
    <?php if ($b['bed_qty'] !== null && $b['bed_status'] !== 'Rejected'): ?><tr><td>Extra bed × <?= (int)$b['bed_qty'] ?></td><td class="r"><?= money($b['extra_bed_charge']) ?></td></tr><?php endif; ?>
    <?php if ($b['bf_persons'] !== null): ?><tr><td>Breakfast for <?= (int)$b['bf_persons'] ?>/day (<?= min((int)$b['bf_persons'], (int)$b['free_breakfast']) ?> free; <?= (int)$b['bf_extra'] ?> extra × <?= (int)$b['nights'] ?> day(s))</td><td class="r"><?= (int)$b['bf_extra'] > 0 ? money($b['breakfast_charge']) : 'Free' ?></td></tr><?php endif; ?>
    <?php foreach ($charges as $c): ?><tr><td><?= e($c['description']) ?></td><td class="r"><?= money($c['amount']) ?></td></tr><?php endforeach; ?>
    <?php if ((float)$b['tax_amount'] > 0): ?><tr><td>Taxes and fees</td><td class="r"><?= money($b['tax_amount']) ?></td></tr><?php endif; ?>
    <tr><th>Total amount</th><th class="r"><?= money($b['total_amount']) ?></th></tr></table>
  <?php endif; ?>
  <h2 class="h6 mt-4">Payments</h2>
  <table><?php foreach ($payments as $p): ?><tr><td><?= fmt_dt($p['paid_at']) ?> · <?= e($p['method']) ?><?= $p['reference_no'] ? ' · ref ' . e($p['reference_no']) : '' ?> · received by <?= e($p['by_name'] ?: 'staff') ?></td><td class="r"><?= money($p['amount']) ?></td></tr><?php endforeach; ?>
    <?php if (!$payments): ?><tr><td class="text-muted">No payments recorded.</td><td></td></tr><?php endif; ?>
    <tr><th>Total paid</th><th class="r"><?= money($b['amount_paid']) ?></th></tr>
    <tr><th>Remaining balance · <?= e($b['payment_status']) ?></th><th class="r"><?= money($balance) ?></th></tr></table>
  <p class="small text-muted mt-4 mb-0">Thank you for staying at <?= e(APP_NAME) ?>.</p>
</div></body></html>
