<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Auth::needLogin();
$uid = (int)$user['user_id'];
$rooms = Database::all('SELECT r.room_id, r.room_number, r.floor, c.name, c.rate, c.capacity_min, c.capacity_max FROM rooms r JOIN room_categories c ON c.category_id = r.category_id WHERE r.is_active = 1 ORDER BY r.floor, CAST(r.room_number AS UNSIGNED)');
$v = [
    'room_id' => (int)(is_post() ? post('room_id') : get('room')), 'check_in' => is_post() ? post('check_in') : (get('check_in') ?: today()),
    'check_out' => is_post() ? post('check_out') : (get('check_out') ?: date('Y-m-d', strtotime('+1 day'))), 'guests' => is_post() ? (int)post('guests') : 2,
    'extra_beds' => (int)post('extra_beds', '0'), 'breakfast' => is_post() ? (int)post('breakfast') : 2, 'full_name' => post('full_name'), 'phone' => post('phone'),
    'email' => post('email'), 'special_requests' => post('special_requests'), 'source' => post('source', 'walk_in'),
];
$errors = [];
if (is_post()) {
    csrf_check();
    $source = in_array($v['source'], ['walk_in', 'phone'], true) ? $v['source'] : 'walk_in';
    $res = BookingService::create($v, $_FILES['id_photo'] ?? null, $uid, $source);
    if ($res['ok']) {
        flash('ok', 'Booking ' . $res['ref'] . ' created. It is Pending Verification until you verify the ID and confirm it.');
        redirect('admin/booking.php?id=' . $res['booking_id']);
    }
    $errors = $res['errors'];
}
$title = 'New booking'; $active = 'new';
$scripts = [asset('js/admin-quote.js')];
include dirname(__DIR__) . '/views/admin_header.php';
?>
<h1 class="h3 mb-3">New walk-in or phone booking</h1>
<?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
  <?php if (is_post()): ?><div class="small mt-2">Choose the ID picture again after an error.</div><?php endif; ?></div><?php endif; ?>
<form id="adminBook" method="post" enctype="multipart/form-data" data-api="<?= e(url('api/quote.php')) ?>">
  <?= csrf_field() ?>
  <div class="row g-4">
    <div class="col-lg-8"><section class="panel">
      <div class="row g-3">
        <div class="col-md-4"><label class="form-label" for="source">Booking type</label>
          <select class="form-select" id="source" name="source"><option value="walk_in" <?= $v['source'] === 'walk_in' ? 'selected' : '' ?>>Walk-in</option><option value="phone" <?= $v['source'] === 'phone' ? 'selected' : '' ?>>Phone</option></select></div>
        <div class="col-md-8"><label class="form-label" for="room_id">Room</label>
          <select class="form-select" id="room_id" name="room_id" required><option value="">Choose a room</option>
            <?php foreach ($rooms as $r): ?><option value="<?= (int)$r['room_id'] ?>" <?= $v['room_id'] === (int)$r['room_id'] ? 'selected' : '' ?>>Room <?= e($r['room_number']) ?> · <?= e($r['name']) ?> · <?= e(ordinal_floor((int)$r['floor'])) ?> · <?= money($r['rate']) ?> · sleeps <?= (int)$r['capacity_min'] ?>–<?= (int)$r['capacity_max'] ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-4"><label class="form-label" for="check_in">Check-in</label><input class="form-control" type="date" id="check_in" name="check_in" min="<?= today() ?>" value="<?= e($v['check_in']) ?>" required></div>
        <div class="col-6 col-md-4"><label class="form-label" for="check_out">Check-out</label><input class="form-control" type="date" id="check_out" name="check_out" min="<?= today() ?>" value="<?= e($v['check_out']) ?>" required></div>
        <div class="col-6 col-md-4"><label class="form-label" for="guests">Guests</label><input class="form-control" type="number" id="guests" name="guests" min="1" max="10" value="<?= (int)$v['guests'] ?>" required></div>
        <div class="col-md-6"><label class="form-label" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" maxlength="100" value="<?= e($v['full_name']) ?>" required></div>
        <div class="col-md-6"><label class="form-label" for="phone">Active phone number</label><input class="form-control" id="phone" name="phone" type="tel" maxlength="25" value="<?= e($v['phone']) ?>" required></div>
        <div class="col-md-6"><label class="form-label" for="email">Email (optional)</label><input class="form-control" id="email" name="email" type="email" maxlength="120" value="<?= e($v['email']) ?>"></div>
        <div class="col-md-6"><label class="form-label" for="id_photo">Valid ID picture (JPG or PNG, required)</label><input class="form-control" id="id_photo" name="id_photo" type="file" accept="image/jpeg,image/png" capture="environment" required></div>
        <div class="col-6 col-md-3"><label class="form-label" for="extra_beds">Extra beds</label><input class="form-control" type="number" id="extra_beds" name="extra_beds" min="0" max="5" value="<?= (int)$v['extra_beds'] ?>"></div>
        <div class="col-6 col-md-3"><label class="form-label" for="breakfast">Breakfast</label><input class="form-control" type="number" id="breakfast" name="breakfast" min="0" max="10" value="<?= (int)$v['breakfast'] ?>"></div>
        <div class="col-md-6"><label class="form-label" for="special_requests">Special requests</label><input class="form-control" id="special_requests" name="special_requests" maxlength="500" value="<?= e($v['special_requests']) ?>"></div>
      </div>
    </section></div>
    <div class="col-lg-4"><aside class="panel">
      <h2 class="panel-title">Price</h2><div id="quoteBox" class="mb-2"><span class="text-muted">Choose a room and dates.</span></div>
      <ul id="quoteErrors" class="text-danger small ps-3"></ul>
      <button class="btn btn-oxblood w-100" type="submit">Create booking</button>
      <p class="small text-muted mt-2 mb-0">The booking starts as Pending Verification. Verify the ID on the next page, then confirm it.</p>
    </aside></div>
  </div>
</form>
<?php include dirname(__DIR__) . '/views/admin_footer.php'; ?>
