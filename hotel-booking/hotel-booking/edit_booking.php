<?php
require __DIR__ . '/app/bootstrap.php';
BookingService::expirePending();

$ref = post('ref', get('ref'));
$b = $ref !== '' ? BookingService::bookingByRef($ref) : null;
if (!$b || !BookingService::guestCanAccess($b)) {
    flash('err', 'Open your booking first (Find my booking), then choose "Change dates or room".');
    redirect('lookup.php' . ($ref !== '' ? '?ref=' . rawurlencode($ref) : ''));
}
$id = (int)$b['booking_id'];
$back = 'lookup.php?ref=' . rawurlencode($b['booking_ref']);
if (!BookingService::guestEditable($b)) {
    flash('err', 'This booking can no longer be changed online. Please call the resort.');
    redirect($back);
}

$v = [
    'room_id' => (int)$b['room_id'], 'check_in' => $b['check_in'], 'check_out' => $b['check_out'], 'guests' => (int)$b['num_guests'],
    'extra_beds' => ($b['bed_qty'] !== null && $b['bed_status'] !== 'Rejected') ? (int)$b['bed_qty'] : 0,
    'breakfast' => (int)($b['bf_persons'] ?? 0),
];
$errors = [];
if (is_post()) {
    csrf_check();
    $v = [
        'room_id' => (int)post('room_id'), 'check_in' => post('check_in'), 'check_out' => post('check_out'), 'guests' => (int)post('guests'),
        'extra_beds' => (int)post('extra_beds'), 'breakfast' => (int)post('breakfast'),
    ];
    $res = BookingService::guestChangeStay($id, $v);
    if ($res['ok']) {
        flash('ok', 'Your booking was updated and the total was recalculated.');
        redirect($back);
    }
    $errors = $res['errors'];
}

// every active room, marked free or not for the dates on the form (this booking's own dates do not block it)
$rooms = array_values(array_filter(
    BookingService::roomsWithAvailability($v['check_in'], $v['check_out'], null, $id),
    fn($r) => (int)$r['is_active'] === 1
));
$title = 'Change booking ' . $b['booking_ref'];
$nav = 'mybookings';
$crumbs = [['Find my booking', $back], ['Change dates or room', null]];
$scripts = [asset('js/guest-edit.js')];
include __DIR__ . '/views/header.php';
?>
<h1 class="mb-1">Change dates or room</h1>
<p class="text-muted">Booking <strong><?= e($b['booking_ref']) ?></strong> · currently room <?= e($b['room_number']) ?>, <?= fmt_date($b['check_in']) ?> → <?= fmt_date($b['check_out']) ?>. You can change it until the day of check-in.</p>

<?php if ($errors): ?>
  <div class="alert alert-danger" role="alert"><strong>Please fix the following:</strong>
    <ul class="mb-0"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<?php if ($b['status'] === 'Confirmed'): ?>
  <div class="alert alert-info py-2 small">Your reservation stays confirmed, but the room or dates you pick must be free. Extra bed changes need staff approval again.</div>
<?php endif; ?>

<form id="editForm" method="post" novalidate
      data-quote="<?= e(url('api/quote.php')) ?>" data-avail="<?= e(url('api/availability.php')) ?>"
      data-booking="<?= $id ?>" data-oldtotal="<?= e((string)$b['total_amount']) ?>">
  <?= csrf_field() ?><input type="hidden" name="ref" value="<?= e($b['booking_ref']) ?>">
  <div class="row g-4">
    <div class="col-lg-8">
      <section class="panel">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label" for="room_id">Room</label>
            <select class="form-select" id="room_id" name="room_id">
              <?php foreach ($rooms as $r):
                $label = 'Room ' . $r['room_number'] . ' · ' . $r['category_name'] . ' · ' . ordinal_floor((int)$r['floor']) . ' · ' . money($r['rate']) . '/night · sleeps ' . (int)$r['capacity_min'] . '–' . (int)$r['capacity_max'];
                $sel = $v['room_id'] === (int)$r['room_id']; $free = !empty($r['available']) || $sel; ?>
                <option value="<?= (int)$r['room_id'] ?>" data-label="<?= e($label) ?>" <?= $sel ? 'selected' : '' ?> <?= $free ? '' : 'disabled' ?>>
                  <?= e($label . ($free ? '' : ' — not free for these dates')) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6 col-md-4"><label class="form-label" for="check_in">Check-in</label>
            <input class="form-control" type="date" id="check_in" name="check_in" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= e($v['check_in']) ?>" required></div>
          <div class="col-6 col-md-4"><label class="form-label" for="check_out">Check-out</label>
            <input class="form-control" type="date" id="check_out" name="check_out" min="<?= date('Y-m-d', strtotime('+2 day')) ?>" value="<?= e($v['check_out']) ?>" required></div>
          <div class="col-md-4"><label class="form-label" for="guests">Guests</label>
            <input class="form-control" type="number" id="guests" name="guests" min="1" max="10" value="<?= (int)$v['guests'] ?>" required></div>
          <div class="col-6"><label class="form-label" for="extra_beds">Extra beds (₱<?= number_format(Settings::num('extra_bed_price', 150)) ?> each)</label>
            <input class="form-control" type="number" id="extra_beds" name="extra_beds" min="0" max="5" value="<?= (int)$v['extra_beds'] ?>"></div>
          <div class="col-6"><label class="form-label" for="breakfast">People having breakfast each day</label>
            <input class="form-control" type="number" id="breakfast" name="breakfast" min="0" max="10" value="<?= (int)$v['breakfast'] ?>"></div>
        </div>
        <p id="availNote" class="mt-3 mb-0 small" aria-live="polite"></p>
      </section>
    </div>
    <div class="col-lg-4">
      <aside class="panel summary">
        <h2 class="panel-title">New price</h2>
        <div id="sumBody" aria-live="polite"><p class="text-muted mb-0">Checking…</p></div>
        <ul id="sumErrors" class="text-danger small ps-3 mt-2 mb-0"></ul>
        <button class="btn btn-oxblood w-100 mt-3" id="saveBtn" type="submit">Save changes</button>
        <a class="btn btn-outline-secondary w-100 mt-2" href="<?= url($back) ?>">Keep my booking as it is</a>
      </aside>
    </div>
  </div>
</form>
<?php include __DIR__ . '/views/footer.php'; ?>
