<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Auth::needLogin();
$from = valid_date(get('from')) ? get('from') : date('Y-m-01');
$to = valid_date(get('to')) ? get('to') : date('Y-m-t');
if ($to < $from) $to = $from;
$endEx = date('Y-m-d', strtotime($to . ' +1 day'));
$days = days_between($from, $endEx);
$rows = Database::all("SELECT b.*, g.full_name, r.room_number, c.name AS category_name FROM bookings b JOIN guests g ON g.guest_id = b.guest_id JOIN rooms r ON r.room_id = b.room_id
                       JOIN room_categories c ON c.category_id = r.category_id WHERE b.check_in < ? AND b.check_out > ? ORDER BY b.check_in", [$endEx, $from]);
$byStatus = []; $roomNights = 0; $billed = 0.0;
foreach ($rows as $r) {
    $byStatus[$r['status']] = ($byStatus[$r['status']] ?? 0) + 1;
    if (in_array($r['status'], ['Confirmed', 'Checked-in', 'Checked-out'], true)) {
        $s = max($r['check_in'], $from); $e = min($r['check_out'], $endEx);
        $roomNights += max(0, days_between($s, $e));
        $billed += (float)$r['total_amount'];
    }
}
$totalRooms = (int)Database::value('SELECT COUNT(*) FROM rooms WHERE is_active = 1');
$occ = $totalRooms * $days > 0 ? round($roomNights / ($totalRooms * $days) * 100, 1) : 0;
$collected = (float)Database::value('SELECT COALESCE(SUM(amount),0) FROM payments WHERE paid_at >= ? AND paid_at < ?', [$from . ' 00:00:00', $endEx . ' 00:00:00']);
$byCat = Database::all("SELECT c.name, COUNT(*) AS n, COALESCE(SUM(b.total_amount),0) AS amt FROM bookings b JOIN rooms r ON r.room_id = b.room_id JOIN room_categories c ON c.category_id = r.category_id
                        WHERE b.check_in < ? AND b.check_out > ? AND b.status IN ('Confirmed','Checked-in','Checked-out') GROUP BY c.name", [$endEx, $from]);
if (get('export') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bookings-' . $from . '-to-' . $to . '.csv"');
    $o = fopen('php://output', 'w');
    fputcsv($o, ['Reference', 'Guest', 'Room', 'Type', 'Check-in', 'Check-out', 'Nights', 'Status', 'Payment', 'Total', 'Paid']);
    foreach ($rows as $r) fputcsv($o, [$r['booking_ref'], $r['full_name'], $r['room_number'], $r['category_name'], $r['check_in'], $r['check_out'], $r['nights'], status_label($r['status']), $r['payment_status'], $r['total_amount'], $r['amount_paid']]);
    exit;
}
$title = 'Reports'; $active = 'reports';
include dirname(__DIR__) . '/views/admin_header.php';
?>
<h1 class="h3 mb-3">Reservation and occupancy report</h1>
<form class="panel mb-3 no-print" method="get"><div class="row g-2 align-items-end">
  <div class="col-6 col-md-3"><label class="form-label" for="from">From</label><input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
  <div class="col-6 col-md-3"><label class="form-label" for="to">To</label><input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
  <div class="col-md-6 d-flex flex-wrap gap-2"><button class="btn btn-oxblood" type="submit">Show report</button>
    <a class="btn btn-outline-secondary" href="?from=<?= e($from) ?>&to=<?= e($to) ?>&export=csv">Download CSV</a><button type="button" class="btn btn-outline-secondary" onclick="window.print()">Print</button></div>
</div></form>
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><div class="stat"><div class="n"><?= count($rows) ?></div><div class="l">Bookings overlapping <?= fmt_date($from) ?> – <?= fmt_date($to) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="stat s-occupied"><div class="n"><?= $occ ?>%</div><div class="l">Occupancy (<?= $roomNights ?> of <?= $totalRooms * $days ?> room-nights)</div></div></div>
  <div class="col-6 col-md-3"><div class="stat s-reserved"><div class="n"><?= money($billed) ?></div><div class="l">Billed (confirmed, in-house, completed)</div></div></div>
  <div class="col-6 col-md-3"><div class="stat s-money"><div class="n"><?= money($collected) ?></div><div class="l">Payments received in period</div></div></div>
</div>
<div class="row g-4 mb-4">
  <div class="col-md-6"><section class="panel h-100"><h2 class="panel-title">By status</h2><table class="table table-sm mb-0"><tbody>
    <?php foreach ($byStatus as $s => $n): ?><tr><td><?= status_badge($s) ?></td><td class="text-end"><?= $n ?></td></tr><?php endforeach; if (!$byStatus): ?><tr><td class="text-muted">No data for this period.</td></tr><?php endif; ?></tbody></table></section></div>
  <div class="col-md-6"><section class="panel h-100"><h2 class="panel-title">By room type</h2><table class="table table-sm mb-0"><tbody>
    <?php foreach ($byCat as $c): ?><tr><td><?= e($c['name']) ?></td><td><?= (int)$c['n'] ?> bookings</td><td class="text-end"><?= money($c['amt']) ?></td></tr><?php endforeach; if (!$byCat): ?><tr><td class="text-muted">No data for this period.</td></tr><?php endif; ?></tbody></table></section></div>
</div>
<section class="panel"><h2 class="panel-title">Bookings in this period</h2><div class="table-wrap"><table class="table table-sm align-middle mb-0">
<thead><tr><th>Reference</th><th>Guest</th><th>Room</th><th>Stay</th><th>Status</th><th>Payment</th><th class="text-end">Total</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><a href="<?= url('admin/booking.php?id=' . (int)$r['booking_id']) ?>"><?= e($r['booking_ref']) ?></a></td><td><?= e($r['full_name']) ?></td><td><?= e($r['room_number']) ?> · <?= e($r['category_name']) ?></td>
<td class="text-nowrap"><?= fmt_date($r['check_in']) ?> → <?= fmt_date($r['check_out']) ?></td><td><?= status_badge($r['status']) ?></td><td><?= pay_badge($r['payment_status']) ?></td><td class="text-end"><?= money($r['total_amount']) ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-3">No bookings in this period.</td></tr><?php endif; ?></tbody></table></div></section>
<?php include dirname(__DIR__) . '/views/admin_footer.php'; ?>
