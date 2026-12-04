<?php
require __DIR__ . '/app/bootstrap.php';
BookingService::expirePending();
$b = null;
$ref = post('ref', get('ref'));
$contact = post('contact');
$me = Account::user();
$ownsIt = fn(?array $row): bool => $row && $me && (int)$row['customer_id'] === (int)$me['customer_id'];
$cancelFailed = false;

// a signed-in owner (or a guest who already proved ownership in this session) can reopen a booking by its reference
if (!is_post() && $ref !== '') {
    $cand = BookingService::bookingByRef($ref);
    if ($cand && BookingService::guestCanAccess($cand)) $b = $cand;
}
if (is_post()) {
    csrf_check();
    $b = BookingService::lookup($ref, $contact);
    if ($b) $_SESSION['guest_ok'][$b['booking_ref']] = true;      // proved with phone/email: may manage it during this visit
    if (!$b) {
        $cand = BookingService::bookingByRef($ref);
        if ($cand && BookingService::guestCanAccess($cand)) $b = $cand;
    }
    if (!$b) {
        flash('err', 'Booking not found. Check the reference number and use the phone number or email you booked with.');
    } elseif (post('action') === 'cancel') {
        $r = BookingService::guestCancel($b, post('reason_code'), post('reason_text'));
        flash($r['ok'] ? 'ok' : 'err', $r['msg']);
        $cancelFailed = !$r['ok'];
        $b = BookingService::booking((int)$b['booking_id']);
    } elseif (post('action') === 'send_id') {
        $file = null;
        foreach (['id_camera', 'id_photo'] as $k) {
            if (isset($_FILES[$k]) && $_FILES[$k]['error'] !== UPLOAD_ERR_NO_FILE) { $file = $_FILES[$k]; break; }
        }
        $r = BookingService::guestSendId($b, $file);
        flash($r['ok'] ? 'ok' : 'err', $r['msg']);
        $b = BookingService::booking((int)$b['booking_id']);
    }
}
$hist = $b ? Database::all('SELECT new_status, changed_at, note FROM booking_status_history WHERE booking_id = ? ORDER BY history_id', [$b['booking_id']]) : [];
$title = 'Find my booking';
$nav = 'lookup';
$scripts = [asset('js/id-scan.js')];
if ($b && $ownsIt($b)) {
    $title = 'Booking ' . $b['booking_ref'];
    $nav = 'mybookings';
    $crumbs = [['My bookings', 'account/index.php'], [$b['booking_ref'], null]];
}
include __DIR__ . '/views/header.php';
?>
<h1 class="mb-1">Find my booking</h1>
<p class="text-muted">Enter your booking reference and the phone number (or email) you booked with.</p>
<form class="panel mb-4" method="post" autocomplete="off">
  <?= csrf_field() ?>
  <div class="row g-2 align-items-end">
    <div class="col-md-5"><label class="form-label" for="ref">Booking reference</label><input class="form-control text-uppercase" id="ref" name="ref" placeholder="HB-20261125-AB3K" value="<?= e($ref) ?>" required></div>
    <div class="col-md-5"><label class="form-label" for="contact">Phone number or email</label><input class="form-control" id="contact" name="contact" value="<?= e($contact) ?>" required></div>
    <div class="col-md-2 d-grid"><button class="btn btn-oxblood" type="submit">Find booking</button></div>
  </div>
</form>

<?php if ($b): ?>
<div class="row g-4">
  <div class="col-lg-7">
    <section class="panel">
      <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
        <h2 class="panel-title m-0"><?= e($b['booking_ref']) ?></h2><?= status_badge($b['status']) ?>
      </div>
      <?php if ($b['status'] === 'Pending' && $b['id_status'] === 'Rejected'): ?>
        <div class="alert alert-danger py-2">Your ID picture was not accepted. Please send a new one below so the resort can verify it.</div>
      <?php elseif ($b['status'] === 'Pending'): ?>
        <div class="alert alert-warning py-2">Waiting for the resort to verify your ID. This is not yet a confirmed reservation.</div>
      <?php elseif ($b['status'] === 'Confirmed'): ?>
        <div class="alert alert-success py-2">Your reservation is confirmed. Please bring the same valid ID you uploaded.</div>
      <?php elseif ($b['status'] === 'Rejected'): ?>
        <div class="alert alert-danger py-2">The resort could not approve this request. Please call us or send a new request.</div>
      <?php endif; ?>
      <dl class="row mb-3">
        <dt class="col-5">Guest</dt><dd class="col-7"><?= e($b['full_name']) ?></dd>
        <dt class="col-5">Room</dt><dd class="col-7"><?= e($b['room_number']) ?> · <?= e($b['category_name']) ?> · <?= e(ordinal_floor((int)$b['floor'])) ?></dd>
        <dt class="col-5">Check-in</dt><dd class="col-7"><?= fmt_date($b['check_in']) ?></dd>
        <dt class="col-5">Check-out</dt><dd class="col-7"><?= fmt_date($b['check_out']) ?></dd>
        <dt class="col-5">Guests</dt><dd class="col-7"><?= (int)$b['num_guests'] ?></dd>
      </dl>
      <?php include __DIR__ . '/views/booking_summary.php'; ?>
      <?php if (BookingService::guestEditable($b)): ?>
        <div class="d-flex flex-wrap gap-2 mt-3">
          <a class="btn btn-oxblood" href="<?= url('edit_booking.php?ref=' . rawurlencode($b['booking_ref'])) ?>"><i class="bi bi-pencil-square"></i> Change dates or room</a>
          <button class="btn btn-outline-danger" type="button" data-bs-toggle="collapse" data-bs-target="#cancelBox" aria-expanded="<?= $cancelFailed ? 'true' : 'false' ?>" aria-controls="cancelBox">Cancel this booking</button>
        </div>
        <div id="cancelBox" class="collapse <?= $cancelFailed ? 'show' : '' ?>">
          <form class="border rounded p-3 mt-3" method="post" id="cancelForm" onsubmit="return confirm('Cancel this booking? This cannot be undone.');">
            <?= csrf_field() ?><input type="hidden" name="action" value="cancel">
            <input type="hidden" name="ref" value="<?= e($b['booking_ref']) ?>"><input type="hidden" name="contact" value="<?= e($contact) ?>">
            <label class="form-label fw-semibold" for="reason_code">Why are you cancelling? <span class="text-danger">(required)</span></label>
            <select class="form-select mb-2" id="reason_code" name="reason_code" required>
              <option value="">Choose a reason…</option>
              <?php foreach (BookingService::CANCEL_REASONS as $code => $label): ?>
                <option value="<?= e($code) ?>" <?= post('reason_code') === $code ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
            <label class="form-label" for="reason_text">Tell us more <span class="text-muted fw-normal" id="reasonHint">(optional)</span></label>
            <textarea class="form-control mb-3" id="reason_text" name="reason_text" rows="2" maxlength="<?= BookingService::CANCEL_TEXT_MAX ?>" placeholder="For example: my flight was cancelled"><?= e(post('reason_text')) ?></textarea>
            <button class="btn btn-danger" type="submit">Confirm cancellation</button>
          </form>
        </div>
        <script>
        (function () {
          var sel = document.getElementById('reason_code'), txt = document.getElementById('reason_text'), hint = document.getElementById('reasonHint');
          function sync() { var other = sel.value === 'other'; txt.required = other; hint.textContent = other ? '(required)' : '(optional)'; }
          sel.addEventListener('change', sync); sync();
        })();
        </script>
      <?php elseif (in_array($b['status'], ['Pending', 'Confirmed'], true)): ?>
        <p class="small text-muted mt-3 mb-0">Changes and cancellations are only possible online before the check-in date. Please call the resort.</p>
      <?php endif; ?>
      <?php if ($b['status'] === 'Cancelled' && $b['cancel_reason']): ?>
        <p class="small mt-3 mb-0"><strong>Cancellation reason:</strong> <?= e($b['cancel_reason']) ?></p>
      <?php endif; ?>
    </section>
    <?php
      $idSt = $b['id_status'];
      $idOpen = in_array($b['status'], ['Pending', 'Confirmed'], true);
      $idSendable = $idOpen && $idSt !== 'Verified';
    ?>
    <?php if ($b['id_doc_id'] || $idSendable): ?>
    <section class="panel mt-4">
      <h2 class="panel-title"><i class="bi bi-person-vcard"></i> Your ID</h2>
      <?php if ($idSt === 'Verified'): ?>
        <div class="alert alert-success py-2 mb-0"><i class="bi bi-check-circle-fill"></i> Your ID was verified<?= $b['id_verified_at'] ? ' on ' . e(fmt_date($b['id_verified_at'])) : '' ?>. Nothing more to send.</div>
      <?php elseif ($idSt === 'Rejected'): ?>
        <div class="alert alert-danger py-2">The resort could not accept your ID picture<?= $b['id_remarks'] ? ': ' . e($b['id_remarks']) : '' ?>. Please scan or upload a clearer picture of one valid government-issued ID.</div>
      <?php elseif ($idSt === 'Pending'): ?>
        <div class="alert alert-warning py-2 mb-2">ID received. Waiting for staff to check it.</div>
      <?php else: ?>
        <div class="alert alert-danger py-2">No ID picture is on file for this booking. Please scan or upload one.</div>
      <?php endif; ?>
      <?php if ($idSendable): ?>
        <?php $formOpen = $idSt !== 'Pending'; ?>
        <?php if (!$formOpen): ?><button class="btn btn-outline-oxblood btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#idSendBox">Send a different picture</button><?php endif; ?>
        <div id="idSendBox" class="<?= $formOpen ? '' : 'collapse mt-3' ?>">
          <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?><input type="hidden" name="action" value="send_id">
            <input type="hidden" name="ref" value="<?= e($b['booking_ref']) ?>"><input type="hidden" name="contact" value="<?= e($contact) ?>">
            <?php $idTitle = 'Send your ID'; include __DIR__ . '/views/id_capture.php'; ?>
            <button class="btn btn-oxblood mt-3" type="submit"><i class="bi bi-send"></i> Send ID</button>
          </form>
        </div>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>
  <div class="col-lg-5">
    <section class="panel">
      <h2 class="panel-title">Status history</h2>
      <ul class="timeline">
        <?php foreach ($hist as $h): ?>
          <li><strong><?= e(status_label($h['new_status'])) ?></strong><br><span class="text-muted small"><?= fmt_dt($h['changed_at']) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </section>
  </div>
</div>
<?php endif; ?>
<?php include __DIR__ . '/views/footer.php'; ?>
