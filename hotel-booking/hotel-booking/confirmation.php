<?php
require __DIR__ . '/app/bootstrap.php';
$ref = $_SESSION['last_booking'] ?? '';
$b = $ref ? BookingService::bookingByRef($ref) : null;
if (!$b) {
    flash('info', 'To see a booking, enter its reference number and your phone number.');
    redirect('lookup.php');
}
$title = 'Booking request received';
$nav = 'rooms';
$flow = 4;
$crumbs = [['Rooms', 'rooms.php'], ['Request sent', null]];
$gAcct = Account::user();
include __DIR__ . '/views/header.php';
?>
<div class="text-center mb-4">
  <h1 class="mb-2">We received your booking request</h1>
  <p class="text-muted mb-3">Keep this reference number. You need it to check your booking status.</p>
  <div class="ref-box" id="refNo"><?= e($b['booking_ref']) ?></div>
  <div class="mt-3"><?= status_badge($b['status']) ?></div>
</div>
<div class="alert alert-warning">
  <strong>This is not a confirmed reservation yet.</strong> Our staff will check the ID you uploaded and then confirm or decline your request.
  Rooms with a pending request are held for <?= (int)Settings::get('pending_hold_hours', '48') ?> hours.
  Check progress any time with <a href="<?= url('lookup.php') ?>">Find my booking</a>.
</div>
<div class="row g-4">
  <div class="col-md-6"><section class="panel h-100">
    <h2 class="panel-title">Your booking</h2>
    <dl class="row mb-0">
      <dt class="col-5">Guest</dt><dd class="col-7"><?= e($b['full_name']) ?></dd>
      <dt class="col-5">Phone</dt><dd class="col-7"><?= e($b['phone']) ?></dd>
      <dt class="col-5">Room</dt><dd class="col-7"><?= e($b['room_number']) ?> · <?= e($b['category_name']) ?> · <?= e(ordinal_floor((int)$b['floor'])) ?></dd>
      <dt class="col-5">Check-in</dt><dd class="col-7"><?= fmt_date($b['check_in']) ?></dd>
      <dt class="col-5">Check-out</dt><dd class="col-7"><?= fmt_date($b['check_out']) ?></dd>
      <dt class="col-5">Guests</dt><dd class="col-7"><?= (int)$b['num_guests'] ?></dd>
      <dt class="col-5">ID picture</dt><dd class="col-7">Received · waiting for staff review</dd>
    </dl>
  </section></div>
  <div class="col-md-6"><section class="panel h-100">
    <h2 class="panel-title">Price summary</h2>
    <?php include __DIR__ . '/views/booking_summary.php'; ?>
    <p class="small text-muted mt-2 mb-0">Payment is made at the resort. Extra bed requests are subject to approval.</p>
  </section></div>
</div>
<div class="d-flex gap-2 justify-content-center mt-4 no-print">
  <button class="btn btn-oxblood" onclick="window.print()">Print this page</button>
  <?php if ($gAcct && (int)($b['customer_id'] ?? 0) === (int)$gAcct['customer_id']): ?><a class="btn btn-outline-oxblood" href="<?= url('account/index.php') ?>">Go to my bookings</a><?php endif; ?>
  <a class="btn btn-outline-oxblood" href="<?= url('index.php') ?>">Back to home</a>
</div>
<?php include __DIR__ . '/views/footer.php'; ?>
