<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Auth::needLogin();
$uid = (int)$user['user_id'];
$id = (int)(is_post() ? post('id') : get('id'));
$b = BookingService::booking($id);
if (!$b) { flash('err', 'Booking not found.'); redirect('admin/bookings.php'); }

if (is_post()) {
    csrf_check();
    $act = post('action');
    $res = ['ok' => false, 'msg' => 'Unknown action.'];
    switch ($act) {
        case 'verify_id':  $res = BookingService::verifyId($id, 'Verified', $uid, post('remarks')); break;
        case 'reject_id':  $res = BookingService::verifyId($id, 'Rejected', $uid, post('remarks')); break;
        case 'confirm':    $res = BookingService::changeStatus($id, 'Confirmed', $uid, post('note')); break;
        case 'reject':     $res = BookingService::changeStatus($id, 'Rejected', $uid, post('note')); break;
        case 'cancel':     $res = BookingService::changeStatus($id, 'Cancelled', $uid, post('note')); break;
        case 'no_show':    $res = BookingService::changeStatus($id, 'No-show', $uid, post('note')); break;
        case 'check_in':   $res = BookingService::checkIn($id, $uid, post('id_checked') === '1', post('ref_typed')); break;
        case 'check_out':  $res = BookingService::checkOut($id, $uid, post('allow_balance') === '1'); break;
        case 'bed_approve': $res = BookingService::reviewExtraBed($id, 'Approved', $uid); break;
        case 'bed_reject':  $res = BookingService::reviewExtraBed($id, 'Rejected', $uid); break;
        case 'add_charge': $res = BookingService::addCharge($id, post('description'), (float)post('amount'), $uid); break;
        case 'del_charge': $res = BookingService::deleteCharge($id, (int)post('charge_id'), $uid); break;
        case 'add_payment':
            $res = BookingService::addPayment($id, (float)post('amount'), post('method'), post('reference_no'), post('note'), $uid);
            if ($res['ok']) { flash('ok', $res['msg']); redirect('admin/booking.php?id=' . $id . '&receipt=' . (int)$res['payment_id']); }
            break;
    }
    flash($res['ok'] ? 'ok' : 'err', $res['msg']);
    redirect('admin/booking.php?id=' . $id);
}

$b = BookingService::booking($id);
$charges = Database::all('SELECT * FROM booking_charges WHERE booking_id = ? ORDER BY charge_id', [$id]);
$payments = Database::all('SELECT p.*, u.full_name AS by_name FROM payments p LEFT JOIN users u ON u.user_id = p.received_by WHERE p.booking_id = ? ORDER BY p.payment_id', [$id]);
$hist = Database::all('SELECT h.*, u.full_name FROM booking_status_history h LEFT JOIN users u ON u.user_id = h.changed_by WHERE h.booking_id = ? ORDER BY h.history_id', [$id]);
$stay = Database::one('SELECT * FROM stay_records WHERE booking_id = ?', [$id]);
$balance = max(0, round((float)$b['total_amount'] - (float)$b['amount_paid'], 2));
$st = $b['status'];
$open = in_array($st, ['Pending', 'Confirmed', 'Checked-in'], true);
$receipt = (int)get('receipt');
$title = 'Booking ' . $b['booking_ref']; $active = 'bookings';
include dirname(__DIR__) . '/views/admin_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <a class="small" href="<?= url('admin/bookings.php') ?>">&larr; All bookings</a>
    <h1 class="h3 mb-1"><?= e($b['booking_ref']) ?> <?= status_badge($st) ?> <?= pay_badge($b['payment_status']) ?></h1>
    <div class="text-muted small">Created <?= fmt_dt($b['created_at']) ?> · source: <?= e(str_replace('_', ' ', $b['source'])) ?></div>
  </div>
  <div class="d-flex flex-wrap gap-2 no-print">
    <?php if ($open): ?><a class="btn btn-outline-oxblood" href="<?= url('admin/booking_edit.php?id=' . $id) ?>">Edit booking</a><?php endif; ?>
    <a class="btn btn-outline-secondary" target="_blank" href="<?= url('admin/print.php?type=confirmation&id=' . $id) ?>">Print confirmation</a>
    <a class="btn btn-outline-secondary" target="_blank" href="<?= url('admin/print.php?type=statement&id=' . $id) ?>">Billing statement</a>
    <?php if ($payments): ?><a class="btn btn-outline-secondary" target="_blank" href="<?= url('admin/print.php?type=receipt&id=' . $id) ?>">Receipt</a><?php endif; ?>
  </div>
</div>
<?php if ($receipt): ?>
  <div class="alert alert-info no-print">Payment saved. <a class="alert-link" target="_blank" href="<?= url('admin/print.php?type=receipt&id=' . $id . '&payment=' . $receipt) ?>">Print the receipt for this payment</a>.</div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-xl-8 d-grid gap-4 align-content-start">

    <section class="panel">
      <h2 class="panel-title">Guest and stay</h2>
      <div class="row">
        <dl class="col-md-6 mb-0">
          <dt>Guest</dt><dd><?= e($b['full_name']) ?></dd>
          <dt>Phone</dt><dd><?= e($b['phone']) ?></dd>
          <dt>Email</dt><dd><?= e($b['email'] ?: '—') ?></dd>
          <dt>Special requests</dt><dd><?= e($b['special_requests'] ?: '—') ?></dd>
          <?php if ($b['cancel_reason']): ?><dt>Cancellation reason</dt><dd><?= e($b['cancel_reason']) ?></dd><?php endif; ?>
        </dl>
        <dl class="col-md-6 mb-0">
          <dt>Room</dt><dd><a href="<?= url('admin/rooms.php?room=' . (int)$b['room_id']) ?>">Room <?= e($b['room_number']) ?></a> · <?= e($b['category_name']) ?> · <?= e(ordinal_floor((int)$b['floor'])) ?></dd>
          <dt>Stay</dt><dd><?= fmt_date($b['check_in']) ?> → <?= fmt_date($b['check_out']) ?> (<?= (int)$b['nights'] ?> night<?= (int)$b['nights'] === 1 ? '' : 's' ?>)</dd>
          <dt>Guests</dt><dd><?= (int)$b['num_guests'] ?> (room holds <?= (int)$b['capacity_min'] ?>–<?= (int)$b['capacity_max'] ?>)</dd>
          <dt>Actual check-in / check-out</dt><dd><?= $stay ? fmt_dt($stay['checked_in_at']) . ' / ' . ($stay['checked_out_at'] ? fmt_dt($stay['checked_out_at']) : '—') : '—' ?></dd>
        </dl>
      </div>
    </section>

    <section class="panel">
      <h2 class="panel-title">Guest ID</h2>
      <?php if ($b['id_doc_id']): ?>
        <div class="row g-3">
          <div class="col-md-7">
            <a href="<?= url('admin/id_view.php?id=' . (int)$b['id_doc_id']) ?>" target="_blank" rel="noopener">
              <img class="id-frame" src="<?= url('admin/id_view.php?id=' . (int)$b['id_doc_id']) ?>" alt="Uploaded ID of <?= e($b['full_name']) ?>"></a>
            <div class="small text-muted mt-1">Click the picture to open it full size. Only signed-in staff can see it.</div>
          </div>
          <div class="col-md-5">
            <div class="mb-2">Verification: <strong><?= e($b['id_status']) ?></strong>
              <?php if ($b['id_verified_at']): ?><div class="small text-muted">on <?= fmt_dt($b['id_verified_at']) ?></div><?php endif; ?>
              <?php if ($b['id_remarks']): ?><div class="small">Remarks: <?= e($b['id_remarks']) ?></div><?php endif; ?></div>
            <?php $idChecked = in_array($b['id_status'], ['Verified', 'Rejected'], true); ?>
            <?php if ($open && $idChecked): ?>
            <div class="d-grid gap-2 no-print">
              <div class="small text-muted"><?= $b['id_status'] === 'Verified' ? 'This ID has been checked. It cannot be marked again.' : 'This ID was rejected. It is reviewed again when the guest sends a new picture.' ?></div>
              <button class="btn btn-success btn-sm" type="button" disabled><?= $b['id_status'] === 'Verified' ? '<i class="bi bi-check-circle-fill"></i> ID verified' : 'Mark ID as verified' ?></button>
              <button class="btn btn-outline-danger btn-sm" type="button" disabled><?= $b['id_status'] === 'Rejected' ? 'ID rejected' : 'Reject this ID' ?></button>
            </div>
            <?php elseif ($open): ?>
            <form method="post" class="d-grid gap-2 no-print">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
              <input class="form-control form-control-sm" name="remarks" maxlength="255" placeholder="Remarks (optional)" aria-label="Remarks">
              <button class="btn btn-success btn-sm" name="action" value="verify_id">Mark ID as verified</button>
              <button class="btn btn-outline-danger btn-sm" name="action" value="reject_id">Reject this ID</button>
            </form>
            <?php endif; ?>
          </div>
        </div>
      <?php else: ?><p class="text-danger mb-0">No ID on file for this booking.</p><?php endif; ?>
    </section>

    <section class="panel">
      <h2 class="panel-title">Charges and payments</h2>
      <?php include dirname(__DIR__) . '/views/booking_summary.php'; ?>

      <?php if ($b['bed_qty'] !== null && $b['bed_status'] === 'Pending' && $open): ?>
        <form method="post" class="alert alert-warning mt-3 d-flex flex-wrap align-items-center justify-content-between gap-2 no-print">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
          <span>Extra bed request (<?= (int)$b['bed_qty'] ?>) is waiting for approval.</span>
          <span class="d-flex gap-2"><button class="btn btn-sm btn-success" name="action" value="bed_approve">Approve</button>
          <button class="btn btn-sm btn-outline-danger" name="action" value="bed_reject">Reject</button></span>
        </form>
      <?php endif; ?>

      <?php if ($charges): ?>
        <h3 class="h6 mt-3">Additional service charges</h3>
        <table class="table table-sm"><tbody>
          <?php foreach ($charges as $c): ?><tr><td><?= e($c['description']) ?></td><td class="text-end"><?= money($c['amount']) ?></td>
            <td class="text-end no-print"><?php if ($open): ?><form method="post" data-confirm="Remove this charge?" class="d-inline"><?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="charge_id" value="<?= (int)$c['charge_id'] ?>">
              <button class="btn btn-sm btn-link text-danger p-0" name="action" value="del_charge">Remove</button></form><?php endif; ?></td></tr><?php endforeach; ?>
        </tbody></table>
      <?php endif; ?>
      <?php if ($open): ?>
      <form method="post" class="row g-2 mt-1 no-print">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
        <div class="col-md-6"><input class="form-control form-control-sm" name="description" maxlength="150" placeholder="Additional service (e.g. late check-out)" aria-label="Service description" required></div>
        <div class="col-6 col-md-3"><input class="form-control form-control-sm" name="amount" type="number" step="0.01" min="0.01" placeholder="Amount" aria-label="Amount" required></div>
        <div class="col-6 col-md-3 d-grid"><button class="btn btn-sm btn-outline-oxblood" name="action" value="add_charge">Add charge</button></div>
      </form>
      <?php endif; ?>

      <h3 class="h6 mt-4">Payments</h3>
      <?php if ($payments): ?>
        <table class="table table-sm"><thead><tr><th>Date</th><th>Method</th><th>Reference</th><th class="text-end">Amount</th><th></th></tr></thead><tbody>
          <?php foreach ($payments as $p): ?><tr><td><?= fmt_dt($p['paid_at']) ?></td><td><?= e($p['method']) ?></td><td><?= e($p['reference_no'] ?: '—') ?></td>
            <td class="text-end"><?= money($p['amount']) ?></td>
            <td class="text-end no-print"><a target="_blank" href="<?= url('admin/print.php?type=receipt&id=' . $id . '&payment=' . (int)$p['payment_id']) ?>">Receipt</a></td></tr><?php endforeach; ?>
        </tbody></table>
      <?php else: ?><p class="text-muted">No payments recorded yet.</p><?php endif; ?>
      <?php if ($balance > 0 && !in_array($st, ['Cancelled', 'Rejected', 'No-show'], true)): ?>
      <p class="small mb-1 no-print">Balance due: <strong><?= money($balance) ?></strong></p>
      <form method="post" class="row g-2 align-items-end pay-row no-print">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
        <div class="col-6 col-md-3"><label class="form-label small mb-1" for="pamt">Amount</label>
          <input class="form-control form-control-sm" id="pamt" name="amount" type="number" step="0.01" min="0.01" max="<?= e($balance) ?>" value="<?= e($balance) ?>" required></div>
        <div class="col-6 col-md-3"><label class="form-label small mb-1" for="pm">Method</label>
          <select class="form-select form-select-sm" id="pm" name="method"><?php foreach (['Cash', 'GCash', 'Bank Transfer', 'Card', 'Other'] as $m): ?><option><?= e($m) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-3"><label class="form-label small mb-1" for="pref">Reference no.</label><input class="form-control form-control-sm" id="pref" name="reference_no" maxlength="60"></div>
        <div class="col-6 col-md-3 d-grid"><button class="btn btn-sm btn-oxblood" name="action" value="add_payment">Record payment</button></div>
      </form>
      <?php endif; ?>
    </section>
  </div>

  <div class="col-xl-4 d-grid gap-4 align-content-start">
    <section class="panel no-print">
      <h2 class="panel-title">Actions</h2>
      <?php if ($st === 'Pending'): ?>
        <p class="small text-muted">Verify the ID first, then confirm. Confirming makes this a real reservation.</p>
        <form method="post" class="d-grid gap-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
          <input class="form-control form-control-sm" name="note" maxlength="200" placeholder="Note or reason (optional)" aria-label="Note">
          <button class="btn btn-success" name="action" value="confirm" <?= $b['id_status'] === 'Verified' ? '' : 'disabled' ?>>Confirm reservation</button>
          <?php if ($b['id_status'] !== 'Verified'): ?><div class="small text-danger">Verify the guest's ID to enable confirming.</div><?php endif; ?>
          <button class="btn btn-outline-danger" name="action" value="reject">Reject request</button>
          <button class="btn btn-outline-secondary" name="action" value="cancel">Cancel booking</button>
        </form>
      <?php elseif ($st === 'Confirmed'): ?>
        <form method="post" class="d-grid gap-2 mb-3"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
          <h3 class="h6 mb-0">Check in</h3>
          <input class="form-control form-control-sm text-uppercase" name="ref_typed" placeholder="Type the booking reference" aria-label="Booking reference" required autocomplete="off">
          <div class="form-check"><input class="form-check-input" type="checkbox" id="idc" name="id_checked" value="1"><label class="form-check-label small" for="idc">I checked the guest's identity against the ID on file.</label></div>
          <button class="btn btn-oxblood" name="action" value="check_in">Check in guest</button>
        </form>
        <form method="post" class="d-grid gap-2" data-confirm="Cancel this reservation?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
          <input class="form-control form-control-sm" name="note" maxlength="200" placeholder="Reason (optional)" aria-label="Reason">
          <button class="btn btn-outline-secondary" name="action" value="cancel">Cancel reservation</button>
          <button class="btn btn-outline-secondary" name="action" value="no_show">Mark as no-show</button>
        </form>
      <?php elseif ($st === 'Checked-in'): ?>
        <form method="post" class="d-grid gap-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
          <h3 class="h6 mb-0">Check out</h3>
          <div class="small">Balance due: <strong><?= money($balance) ?></strong>. Add any extra charges and record payment first.</div>
          <?php if ($balance > 0): ?><div class="form-check"><input class="form-check-input" type="checkbox" id="ab" name="allow_balance" value="1"><label class="form-check-label small" for="ab">Check out with an unpaid balance</label></div><?php endif; ?>
          <button class="btn btn-oxblood" name="action" value="check_out">Check out guest</button>
          <a class="btn btn-outline-secondary" target="_blank" href="<?= url('admin/print.php?type=statement&id=' . $id) ?>">Print final bill</a>
        </form>
      <?php else: ?>
        <p class="mb-0 text-muted">This booking is <?= e(status_label($st)) ?>. No more status changes are possible.</p>
      <?php endif; ?>
    </section>

    <section class="panel">
      <h2 class="panel-title">Status history</h2>
      <ul class="timeline">
        <?php foreach ($hist as $h): ?>
          <li><strong><?= e(status_label($h['new_status'])) ?></strong> <span class="text-muted small">· <?= fmt_dt($h['changed_at']) ?> · <?= e($h['full_name'] ?: 'Guest / system') ?></span>
            <?php if ($h['note']): ?><br><span class="small"><?= e($h['note']) ?></span><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
    </section>
  </div>
</div>
<?php include dirname(__DIR__) . '/views/admin_footer.php'; ?>
