<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Auth::needLogin();
BookingService::expirePending();
$f = ['q' => get('q'), 'status' => get('status'), 'category' => get('category'), 'floor' => get('floor'), 'from' => get('from'), 'to' => get('to')];
$rows = BookingService::search($f);
$cats = Database::all('SELECT category_id, name FROM room_categories ORDER BY rate');
$statuses = ['Pending', 'Confirmed', 'Checked-in', 'Checked-out', 'Rejected', 'Cancelled', 'No-show'];
$title = 'Bookings'; $active = 'bookings';
include dirname(__DIR__) . '/views/admin_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 m-0">Bookings</h1>
  <a class="btn btn-oxblood" href="<?= url('admin/booking_new.php') ?>">New booking</a>
</div>
<form class="panel mb-3" method="get">
  <div class="row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label" for="q">Search</label><input class="form-control" id="q" name="q" placeholder="Guest name, phone, reference or room number" value="<?= e($f['q']) ?>"></div>
    <div class="col-6 col-md-2"><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status"><option value="">All</option>
      <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= $f['status'] === $s ? 'selected' : '' ?>><?= e(status_label($s)) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label" for="category">Room type</label><select class="form-select" id="category" name="category"><option value="">All</option>
      <?php foreach ($cats as $c): ?><option value="<?= (int)$c['category_id'] ?>" <?= (string)$f['category'] === (string)$c['category_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label" for="floor">Floor</label><select class="form-select" id="floor" name="floor"><option value="">All</option>
      <option value="2" <?= $f['floor'] === '2' ? 'selected' : '' ?>>2nd floor</option><option value="3" <?= $f['floor'] === '3' ? 'selected' : '' ?>>3rd floor</option></select></div>
    <div class="col-6 col-md-2"></div>
    <div class="col-6 col-md-3"><label class="form-label" for="from">Stay from</label><input class="form-control" type="date" id="from" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="col-6 col-md-3"><label class="form-label" for="to">Stay until</label><input class="form-control" type="date" id="to" name="to" value="<?= e($f['to']) ?>"></div>
    <div class="col-md-6 d-flex gap-2"><button class="btn btn-oxblood" type="submit">Search</button><a class="btn btn-outline-secondary" href="<?= url('admin/bookings.php') ?>">Clear</a></div>
  </div>
</form>
<section class="panel">
  <div class="text-muted small mb-2"><?= count($rows) ?> booking<?= count($rows) === 1 ? '' : 's' ?> found</div>
  <div class="table-wrap"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Reference</th><th>Guest</th><th>Room</th><th>Stay</th><th>Status</th><th>ID</th><th>Payment</th><th class="text-end">Total</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $b): ?>
      <tr>
        <td><a class="fw-semibold" href="<?= url('admin/booking.php?id=' . (int)$b['booking_id']) ?>"><?= e($b['booking_ref']) ?></a></td>
        <td><?= e($b['full_name']) ?><br><span class="small text-muted"><?= e($b['phone']) ?></span></td>
        <td><?= e($b['room_number']) ?> <span class="small text-muted"><?= e($b['category_name']) ?> · <?= e(ordinal_floor((int)$b['floor'])) ?></span></td>
        <td class="text-nowrap"><?= fmt_date($b['check_in']) ?> → <?= fmt_date($b['check_out']) ?><br><span class="small text-muted"><?= (int)$b['nights'] ?> night(s)</span></td>
        <td><?= status_badge($b['status']) ?></td>
        <td><?= e($b['id_status'] ?? '—') ?></td>
        <td><?= pay_badge($b['payment_status']) ?></td>
        <td class="text-end"><?= money($b['total_amount']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted py-4">No bookings match your search.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php include dirname(__DIR__) . '/views/admin_footer.php'; ?>
