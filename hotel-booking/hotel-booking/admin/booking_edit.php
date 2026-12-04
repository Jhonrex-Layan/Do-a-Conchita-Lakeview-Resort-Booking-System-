<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Auth::needLogin();
$uid = (int)$user['user_id'];
$id = (int)(is_post() ? post('id') : get('id'));
$b = BookingService::booking($id);
if (!$b) { flash('err', 'Booking not found.'); redirect('admin/bookings.php'); }
$locked = $b['status'] === 'Checked-in';
if (!in_array($b['status'], ['Pending', 'Confirmed', 'Checked-in'], true)) { flash('err', 'This booking is closed and cannot be edited.'); redirect('admin/booking.php?id=' . $id); }
$rooms = Database::all('SELECT r.room_id, r.room_number, r.floor, c.name, c.rate FROM rooms r JOIN room_categories c ON c.category_id = r.category_id WHERE r.is_active = 1 ORDER BY r.floor, CAST(r.room_number AS UNSIGNED)');
$v = [
    'room_id' => (int)$b['room_id'], 'check_in' => $b['check_in'], 'check_out' => $b['check_out'], 'guests' => (int)$b['num_guests'],
    'extra_beds' => ($b['bed_qty'] !== null && $b['bed_status'] !== 'Rejected') ? (int)$b['bed_qty'] : 0, 'breakfast' => (int)($b['bf_persons'] ?? 0),
    'full_name' => $b['full_name'], 'phone' => $b['phone'], 'email' => (string)$b['email'], 'special_requests' => (string)$b['special_requests'],
];
$errors = [];
if (is_post()) {
    csrf_check();
    $v = [
        'room_id' => (int)post('room_id'), 'check_in' => post('check_in'), 'check_out' => post('check_out'), 'guests' => (int)post('guests'),
        'extra_beds' => (int)post('extra_beds'), 'breakfast' => (int)post('breakfast'), 'full_name' => post('full_name'), 'phone' => post('phone'),
        'email' => post('email'), 'special_requests' => post('special_requests'),
    ];
    $res = BookingService::update($id, $v, $uid);
    if ($res['ok']) { flash('ok', 'Booking updated and the total was recalculated.'); redirect('admin/booking.php?id=' . $id); }
    $errors = $res['errors'];
}
$title = 'Edit ' . $b['booking_ref']; $active = 'bookings';
$scripts = [asset('js/admin-quote.js')];
include dirname(__DIR__) . '/views/admin_header.php';
?>
<a class="small" href="<?= url('admin/booking.php?id=' . $id) ?>">&larr; Back to <?= e($b['booking_ref']) ?></a>
<h1 class="h3 mb-3">Edit booking <?= e($b['booking_ref']) ?></h1>
<?php if ($locked): ?><div class="alert alert-info">The guest is checked in, so the room and check-in date are fixed. You can still change the guest details, check-out date and extras.</div><?php endif; ?>
<?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form id="adminBook" method="post" data-api="<?= e(url('api/quote.php')) ?>" data-exclude="<?= $id ?>">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <div class="row g-4">
    <div class="col-lg-8"><section class="panel"><div class="row g-3">
      <div class="col-md-12"><label class="form-label" for="room_id">Room</label>
        <select class="form-select" id="room_id" name="room_id" <?= $locked ? 'disabled' : '' ?>>
          <?php foreach ($rooms as $r): ?><option value="<?= (int)$r['room_id'] ?>" <?= $v['room_id'] === (int)$r['room_id'] ? 'selected' : '' ?>>Room <?= e($r['room_number']) ?> · <?= e($r['name']) ?> · <?= e(ordinal_floor((int)$r['floor'])) ?> · <?= money($r['rate']) ?></option><?php endforeach; ?></select>
        </div>
      <div class="col-6 col-md-4"><label class="form-label" for="check_in">Check-in</label><input class="form-control" type="date" id="check_in" name="check_in" value="<?= e($v['check_in']) ?>" <?= $locked ? 'readonly' : '' ?> required></div>
      <div class="col-6 col-md-4"><label class="form-label" for="check_out">Check-out</label><input class="form-control" type="date" id="check_out" name="check_out" value="<?= e($v['check_out']) ?>" required></div>
      <div class="col-6 col-md-4"><label class="form-label" for="guests">Guests</label><input class="form-control" type="number" id="guests" name="guests" min="1" max="10" value="<?= (int)$v['guests'] ?>" required></div>
      <div class="col-md-6"><label class="form-label" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" maxlength="100" value="<?= e($v['full_name']) ?>" required></div>
      <div class="col-md-6"><label class="form-label" for="phone">Phone</label><input class="form-control" id="phone" name="phone" maxlength="25" value="<?= e($v['phone']) ?>" required></div>
      <div class="col-md-6"><label class="form-label" for="email">Email</label><input class="form-control" id="email" name="email" type="email" maxlength="120" value="<?= e($v['email']) ?>"></div>
      <div class="col-6 col-md-3"><label class="form-label" for="extra_beds">Extra beds</label><input class="form-control" type="number" id="extra_beds" name="extra_beds" min="0" max="5" value="<?= (int)$v['extra_beds'] ?>"></div>
      <div class="col-6 col-md-3"><label class="form-label" for="breakfast">Breakfast</label><input class="form-control" type="number" id="breakfast" name="breakfast" min="0" max="10" value="<?= (int)$v['breakfast'] ?>"></div>
      <div class="col-12"><label class="form-label" for="special_requests">Special requests</label><input class="form-control" id="special_requests" name="special_requests" maxlength="500" value="<?= e($v['special_requests']) ?>"></div>
    </div></section></div>
    <div class="col-lg-4"><aside class="panel">
      <h2 class="panel-title">New price</h2><div id="quoteBox" class="mb-2"></div><ul id="quoteErrors" class="text-danger small ps-3"></ul>
      <button class="btn btn-oxblood w-100" type="submit">Save changes</button>
    </aside></div>
  </div>
</form>
<?php include dirname(__DIR__) . '/views/admin_footer.php'; ?>
