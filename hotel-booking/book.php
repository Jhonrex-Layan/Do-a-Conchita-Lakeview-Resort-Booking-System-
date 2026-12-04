<?php
require __DIR__ . '/app/bootstrap.php';
BookingService::expirePending();

$roomId = (int)($_POST['room_id'] ?? get('room'));
$room = $roomId ? BookingService::room($roomId) : null;
if (!$room) {
    flash('info', 'Choose a room first.');
    redirect('rooms.php');
}

$acct = Account::user();
if (!$acct && !empty($CONFIG['accounts']['require_login_to_book'])) {
    flash('info', 'Please sign in or create an account to book a room.');
    redirect('login.php?next=' . rawurlencode('book.php?' . http_build_query(['room' => $roomId, 'check_in' => get('check_in'), 'check_out' => get('check_out'), 'guests' => get('guests')])));
}

$v = [
    'check_in'   => is_post() ? post('check_in') : get('check_in', today()),
    'check_out'  => is_post() ? post('check_out') : get('check_out', date('Y-m-d', strtotime('+1 day'))),
    'guests'     => is_post() ? (int)post('guests', '2') : max(1, (int)get('guests', '2')),
    'full_name'  => post('full_name', $acct['full_name'] ?? ''), 'phone' => post('phone', $acct['phone'] ?? ''), 'email' => post('email', $acct['email'] ?? ''),
    'special_requests' => post('special_requests'),
];
$maxBeds = Pricing::maxExtraBeds($room); $maxGuests = Pricing::maxGuests($room);
$v['guests'] = max(1, min($maxGuests, $v['guests']));
$v['extra_beds'] = is_post() ? (int)post('extra_beds', '0') : max(0, $v['guests'] - (int)$room['capacity_min']);
$v['breakfast']  = is_post() ? (int)post('breakfast', '0') : min($v['guests'], (int)$room['free_breakfast']);
$errors = [];

if (is_post()) {
    csrf_check();
    if (post('agree') !== '1') $errors[] = 'Tick the box to confirm you understand this is a booking request.';
    $file = null;
    foreach (['id_camera', 'id_photo'] as $k) {
        if (isset($_FILES[$k]) && $_FILES[$k]['error'] !== UPLOAD_ERR_NO_FILE) { $file = $_FILES[$k]; break; }
    }
    if (!$errors) {
        $res = BookingService::create($v + ['room_id' => $roomId, 'customer_id' => $acct['customer_id'] ?? null], $file, null, 'online');
        if ($res['ok']) {
            $_SESSION['last_booking'] = $res['ref'];
            redirect('confirmation.php');
        }
        $errors = $res['errors'];
    }
}

$title = 'Book room ' . $room['room_number'];
$nav = 'rooms';
$flow = 3;
$crumbs = [['Rooms', 'rooms.php'], ['Book room ' . $room['room_number'], null]];
$scripts = [asset('js/booking.js'), asset('js/id-scan.js')];
include __DIR__ . '/views/header.php';
?>
<div class="d-flex flex-column flex-md-row gap-3 gap-md-4 align-items-md-center mb-3">
  <?php if (!empty($room['photo_url'])): ?><img class="book-photo" src="<?= url($room['photo_url']) ?>" alt="Photo of room <?= e($room['room_number']) ?>"><?php endif; ?>
  <div>
<h1 class="mb-1">Book room <?= e($room['room_number']) ?> <span class="text-muted fs-5">· <?= e($room['category_name']) ?>, <?= e(ordinal_floor((int)$room['floor'])) ?></span></h1>
<p class="text-muted">Fill in the four steps. Your total updates as you go. Need a different room? <a href="<?= url('rooms.php?' . http_build_query(['check_in' => $v['check_in'], 'check_out' => $v['check_out'], 'guests' => $v['guests']])) ?>">See all rooms</a>.</p>
  </div>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger" role="alert"><strong>Please fix the following:</strong>
    <ul class="mb-0"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
    <?php if (is_post()): ?><div class="small mt-2">For your security, the browser clears the ID picture after an error, so please choose it again in step 2.</div><?php endif; ?></div>
<?php endif; ?>

<form id="bookForm" method="post" enctype="multipart/form-data" novalidate
      data-api="<?= e(url('api/quote.php')) ?>" data-room="<?= (int)$room['room_id'] ?>" data-capmin="<?= (int)$room['capacity_min'] ?>"
      data-capmax="<?= $maxGuests ?>" data-free="<?= (int)$room['free_breakfast'] ?>"
      data-bedprice="<?= e(Settings::num('extra_bed_price', 150)) ?>" data-bfprice="<?= e(Settings::num('breakfast_price', 150)) ?>"
      data-bedmode="<?= e(Settings::get('extra_bed_mode', 'per_stay')) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="room_id" value="<?= (int)$room['room_id'] ?>">
  <div class="row g-4">
    <div class="col-lg-8 d-grid gap-4">

      <section class="panel" aria-labelledby="s1">
        <div class="step-head"><span class="step-no">1</span><h2 class="h5 m-0" id="s1">Your stay</h2></div>
        <div class="row g-3">
          <div class="col-sm-4"><label class="form-label" for="check_in">Check-in</label>
            <input class="form-control" type="date" id="check_in" name="check_in" min="<?= today() ?>" value="<?= e($v['check_in']) ?>" required></div>
          <div class="col-sm-4"><label class="form-label" for="check_out">Check-out</label>
            <input class="form-control" type="date" id="check_out" name="check_out" min="<?= today() ?>" value="<?= e($v['check_out']) ?>" required></div>
          <div class="col-sm-4"><label class="form-label" for="guests">Guests</label>
            <input class="form-control" type="number" id="guests" name="guests" min="1" max="<?= $maxGuests ?>" value="<?= (int)$v['guests'] ?>" required>
            <div class="form-text">This room holds <?= (int)$room['capacity_min'] ?>–<?= $maxGuests ?>.</div></div>
        </div>
        <p id="availNote" class="mt-3 mb-0 small" aria-live="polite"></p>
      </section>

      <section class="panel" aria-labelledby="s2">
        <div class="step-head"><span class="step-no">2</span><h2 class="h5 m-0" id="s2">Guest details and ID</h2></div>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label" for="full_name">Full name</label>
            <input class="form-control" id="full_name" name="full_name" maxlength="100" autocomplete="name" value="<?= e($v['full_name']) ?>" required></div>
          <div class="col-md-6"><label class="form-label" for="phone">Active phone number</label>
            <input class="form-control" id="phone" name="phone" type="tel" maxlength="25" autocomplete="tel" placeholder="09XX XXX XXXX" value="<?= e($v['phone']) ?>" required></div>
          <div class="col-12"><label class="form-label" for="email">Email <span class="text-muted fw-normal">(optional, for a copy of your confirmation)</span></label>
            <input class="form-control" id="email" name="email" type="email" maxlength="120" autocomplete="email" value="<?= e($v['email']) ?>"></div>
          <div class="col-12"><?php include __DIR__ . '/views/id_capture.php'; ?></div>
        </div>
      </section>

      <section class="panel" aria-labelledby="s3">
        <div class="step-head"><span class="step-no">3</span><h2 class="h5 m-0" id="s3">Extras</h2></div>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label" for="extra_beds">Extra beds (₱<?= number_format(Settings::num('extra_bed_price', 150)) ?> each)</label>
            <input class="form-control" type="number" id="extra_beds" name="extra_beds" min="0" max="<?= $maxBeds ?>" value="<?= (int)$v['extra_beds'] ?>">
            <div class="form-text">Up to <?= $maxBeds ?> for this room, even if you are only two guests. Our staff approves extra bed requests.</div></div>
          <div class="col-md-6"><label class="form-label" for="breakfast">People who will have breakfast each day</label>
            <input class="form-control" type="number" id="breakfast" name="breakfast" min="0" max="<?= (int)$room['capacity_max'] ?>" value="<?= (int)$v['breakfast'] ?>">
            <div class="form-text">Breakfast for <?= (int)$room['free_breakfast'] ?> is free. You can add extra breakfast even if you are only two guests; each extra person is ₱<?= number_format(Settings::num('breakfast_price', 150)) ?> per day.</div></div>
          <div class="col-12"><label class="form-label" for="special_requests">Special requests <span class="text-muted fw-normal">(optional)</span></label>
            <textarea class="form-control" id="special_requests" name="special_requests" rows="2" maxlength="500"><?= e($v['special_requests']) ?></textarea></div>
        </div>
      </section>
    </div>

    <div class="col-lg-4">
      <aside class="panel summary" aria-labelledby="s4">
        <div class="step-head"><span class="step-no">4</span><h2 class="h5 m-0" id="s4">Review and send</h2></div>
        <div id="sumBody" aria-live="polite"><p class="text-muted mb-0">Enter your dates to see the total.</p></div>
        <ul id="sumErrors" class="text-danger small ps-3 mt-2 mb-0"></ul>
        <div class="form-check mt-3">
          <input class="form-check-input" type="checkbox" id="agree" name="agree" value="1" <?= post('agree') === '1' ? 'checked' : '' ?>>
          <label class="form-check-label small" for="agree">I understand this is a booking <strong>request</strong>. It is only confirmed after the resort verifies my ID.</label>
        </div>
        <button class="btn btn-oxblood w-100 mt-3" id="submitBtn" type="submit">Send booking request</button>
      </aside>
    </div>
  </div>
</form>
<?php include __DIR__ . '/views/footer.php'; ?>
