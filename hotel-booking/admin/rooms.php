<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Auth::needLogin();
$uid = (int)$user['user_id'];
$isAdmin = $user['role'] === 'admin';
BookingService::expirePending();

if (is_post()) {
    csrf_check();
    $roomId = (int)post('room_id');
    $res = ['ok' => false, 'msg' => 'Unknown action.'];
    $act = post('action');
    if (in_array($act, ['add_block', 'del_block', 'save_notes'], true) && !$isAdmin) {
        $res = ['ok' => false, 'msg' => 'Only administrators can change room availability.'];
    } elseif ($act === 'add_block') {
        $res = BookingService::addBlock($roomId, post('start_date'), post('end_date'), post('reason'), $uid);
    } elseif ($act === 'del_block') {
        Database::run('DELETE FROM room_blocks WHERE block_id = ? AND room_id = ?', [(int)post('block_id'), $roomId]);
        Log::add($uid, 'maintenance_removed', 'room', $roomId, 'Maintenance block removed');
        $res = ['ok' => true, 'msg' => 'Maintenance block removed.'];
    } elseif ($act === 'save_notes') {
        // room numbers, categories and prices are deliberately NOT editable here
        Database::run('UPDATE rooms SET notes = ? WHERE room_id = ?', [post('notes') !== '' ? mb_substr(post('notes'), 0, 255) : null, $roomId]);
        $res = ['ok' => true, 'msg' => 'Room notes saved.'];
    }
    flash($res['ok'] ? 'ok' : 'err', $res['msg']);
    redirect('admin/rooms.php?room=' . $roomId);
}

$statuses = BookingService::roomStatuses(today());
$cats = Database::all('SELECT category_id, name FROM room_categories ORDER BY rate');
$one = (int)get('room');
$title = 'Rooms'; $active = 'rooms';
include dirname(__DIR__) . '/views/admin_header.php';

if ($one && isset($statuses[$one])):
    $r = $statuses[$one];
    $room = BookingService::room($one);
    $blocks = Database::all('SELECT k.*, u.full_name FROM room_blocks k LEFT JOIN users u ON u.user_id = k.created_by WHERE k.room_id = ? ORDER BY k.start_date DESC', [$one]);
    $hist = Database::all('SELECT b.booking_id, b.booking_ref, b.status, b.check_in, b.check_out, b.total_amount, g.full_name FROM bookings b JOIN guests g ON g.guest_id = b.guest_id WHERE b.room_id = ? ORDER BY b.check_in DESC LIMIT 100', [$one]);
?>
<a class="small" href="<?= url('admin/rooms.php') ?>">&larr; All rooms</a>
<h1 class="h3 mb-3">Room <?= e($room['room_number']) ?> <?= room_status_badge($r['status']) ?></h1>
<div class="row g-4">
  <div class="col-lg-5 d-grid gap-4 align-content-start">
    <section class="panel"><h2 class="panel-title">Room details</h2>
      <dl class="row mb-0">
        <dt class="col-5">Category</dt><dd class="col-7"><?= e($room['category_name']) ?></dd>
        <dt class="col-5">Floor</dt><dd class="col-7"><?= e(ordinal_floor((int)$room['floor'])) ?></dd>
        <dt class="col-5">Price</dt><dd class="col-7"><?= money($room['rate']) ?> per night</dd>
        <dt class="col-5">Capacity</dt><dd class="col-7"><?= (int)$room['capacity_min'] ?>–<?= (int)$room['capacity_max'] ?> persons</dd>
        <dt class="col-5">Free breakfast</dt><dd class="col-7"><?= (int)$room['free_breakfast'] ?> persons</dd>
        <dt class="col-5">Features</dt><dd class="col-7"><?= e($room['amenities']) ?></dd>
        <dt class="col-5">Current occupant</dt><dd class="col-7"><?php if ($r['booking'] && $r['status'] === 'Occupied'): ?>
          <a href="<?= url('admin/booking.php?id=' . (int)$r['booking']['booking_id']) ?>"><?= e($r['booking']['full_name']) ?></a> (until <?= fmt_date($r['booking']['check_out']) ?>)<?php else: ?>—<?php endif; ?></dd>
      </dl>
      <p class="small text-muted mt-2 mb-0">Room numbers, categories and prices are fixed. Rates are changed on the Rates &amp; settings page by an administrator.</p>
    </section>
    <section class="panel"><h2 class="panel-title">Maintenance</h2>
      <?php if ($blocks): ?><table class="table table-sm"><tbody>
        <?php foreach ($blocks as $k): ?><tr><td><?= fmt_date($k['start_date']) ?> → <?= fmt_date($k['end_date']) ?><br><span class="small text-muted"><?= e($k['reason'] ?: 'No reason given') ?></span></td>
          <td class="text-end"><?php if ($isAdmin): ?><form method="post" data-confirm="Remove this maintenance period?"><?= csrf_field() ?><input type="hidden" name="room_id" value="<?= $one ?>"><input type="hidden" name="block_id" value="<?= (int)$k['block_id'] ?>">
            <button class="btn btn-sm btn-outline-danger" name="action" value="del_block">Remove</button></form><?php endif; ?></td></tr><?php endforeach; ?>
      </tbody></table><?php else: ?><p class="text-muted">No maintenance periods.</p><?php endif; ?>
      <?php if ($isAdmin): ?>
      <form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="room_id" value="<?= $one ?>">
        <div class="col-6"><label class="form-label small" for="sd">From</label><input class="form-control form-control-sm" type="date" id="sd" name="start_date" min="<?= today() ?>" required></div>
        <div class="col-6"><label class="form-label small" for="ed">Until (last night)</label><input class="form-control form-control-sm" type="date" id="ed" name="end_date" min="<?= today() ?>" required></div>
        <div class="col-12"><input class="form-control form-control-sm" name="reason" maxlength="255" placeholder="Reason (repainting, plumbing...)" aria-label="Reason"></div>
        <div class="col-12 d-grid"><button class="btn btn-sm btn-oxblood" name="action" value="add_block">Mark under maintenance</button></div>
      </form>
      <hr>
      <form method="post" class="d-grid gap-2"><?= csrf_field() ?><input type="hidden" name="room_id" value="<?= $one ?>">
        <label class="form-label small mb-0" for="notes">Internal notes</label><input class="form-control form-control-sm" id="notes" name="notes" maxlength="255" value="<?= e($room['notes']) ?>">
        <button class="btn btn-sm btn-outline-secondary" name="action" value="save_notes">Save notes</button></form>
      <?php endif; ?>
    </section>
  </div>
  <div class="col-lg-7"><section class="panel">
    <h2 class="panel-title">Booking history</h2>
    <div class="table-wrap"><table class="table table-sm align-middle mb-0"><thead><tr><th>Reference</th><th>Guest</th><th>Stay</th><th>Status</th><th class="text-end">Total</th></tr></thead><tbody>
      <?php foreach ($hist as $h): ?><tr><td><a href="<?= url('admin/booking.php?id=' . (int)$h['booking_id']) ?>"><?= e($h['booking_ref']) ?></a></td><td><?= e($h['full_name']) ?></td>
        <td class="text-nowrap"><?= fmt_date($h['check_in']) ?> → <?= fmt_date($h['check_out']) ?></td><td><?= status_badge($h['status']) ?></td><td class="text-end"><?= money($h['total_amount']) ?></td></tr><?php endforeach; ?>
      <?php if (!$hist): ?><tr><td colspan="5" class="text-muted text-center py-3">No bookings for this room yet.</td></tr><?php endif; ?>
    </tbody></table></div>
  </section></div>
</div>
<?php else:
    $fl = (int)get('floor'); $cat = get('category');
    $list = array_filter($statuses, fn($r) => (!$fl || (int)$r['floor'] === $fl) && ($cat === '' || (int)Database::value('SELECT category_id FROM rooms WHERE room_id = ?', [$r['room_id']]) === (int)$cat));
?>
<h1 class="h3 mb-3">Rooms</h1>
<form class="panel mb-3" method="get"><div class="row g-2 align-items-end">
  <div class="col-6 col-md-3"><label class="form-label" for="floor">Floor</label><select class="form-select" id="floor" name="floor"><option value="">Both floors</option>
    <option value="2" <?= $fl === 2 ? 'selected' : '' ?>>2nd floor</option><option value="3" <?= $fl === 3 ? 'selected' : '' ?>>3rd floor</option></select></div>
  <div class="col-6 col-md-3"><label class="form-label" for="category">Category</label><select class="form-select" id="category" name="category"><option value="">All categories</option>
    <?php foreach ($cats as $c): ?><option value="<?= (int)$c['category_id'] ?>" <?= $cat === (string)$c['category_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><button class="btn btn-oxblood" type="submit">Filter</button> <a class="btn btn-outline-secondary" href="<?= url('admin/rooms.php') ?>">Clear</a></div>
</div></form>
<section class="panel"><div class="table-wrap"><table class="table table-hover align-middle mb-0">
  <thead><tr><th>Room</th><th>Category</th><th>Floor</th><th>Price</th><th>Capacity</th><th>Status today</th><th>Guest / reason</th><th></th></tr></thead><tbody>
  <?php foreach ($list as $r): ?><tr>
    <td class="fw-bold"><?= e($r['room_number']) ?></td><td><?= e($r['category_name']) ?></td><td><?= e(ordinal_floor((int)$r['floor'])) ?></td>
    <td><?= money($r['rate']) ?></td><td><?= (int)$r['capacity_max'] ?> max</td><td><?= room_status_badge($r['status']) ?></td>
    <td><?= $r['booking'] ? e($r['booking']['full_name']) . ' <span class="small text-muted">(' . e($r['booking']['booking_ref']) . ')</span>' : e($r['block_reason'] ?? '—') ?></td>
    <td class="text-end"><a class="btn btn-sm btn-outline-oxblood" href="<?= url('admin/rooms.php?room=' . (int)$r['room_id']) ?>">Open</a></td></tr><?php endforeach; ?>
  </tbody></table></div></section>
<?php endif;
include dirname(__DIR__) . '/views/admin_footer.php';
