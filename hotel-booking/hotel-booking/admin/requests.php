<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Auth::needLogin();
$uid = (int)$user['user_id'];
if (is_post()) {
    csrf_check();
    $bid = (int)post('booking_id');
    $act = post('action');
    if ($act === 'bed_approve') $res = BookingService::reviewExtraBed($bid, 'Approved', $uid);
    elseif ($act === 'bed_reject') $res = BookingService::reviewExtraBed($bid, 'Rejected', $uid);
    elseif ($act === 'breakfast') $res = BookingService::setBreakfast($bid, (int)post('persons'), $uid);
    else $res = ['ok' => false, 'msg' => 'Unknown action.'];
    flash($res['ok'] ? 'ok' : 'err', $res['msg']);
    redirect('admin/requests.php');
}
$beds = Database::all("SELECT b.booking_id, b.booking_ref, b.check_in, b.check_out, b.num_guests, g.full_name, r.room_number, eb.quantity, eb.status, eb.amount
                       FROM extra_bed_requests eb JOIN bookings b ON b.booking_id = eb.booking_id JOIN guests g ON g.guest_id = b.guest_id JOIN rooms r ON r.room_id = b.room_id
                       WHERE b.status IN ('Pending','Confirmed','Checked-in') ORDER BY eb.status = 'Pending' DESC, b.check_in");
$bfs = Database::all("SELECT b.booking_id, b.booking_ref, b.check_in, b.check_out, b.num_guests, g.full_name, r.room_number, c.capacity_max, bf.persons, bf.free_allowance, bf.extra_persons, bf.amount
                      FROM breakfast_requests bf JOIN bookings b ON b.booking_id = bf.booking_id JOIN guests g ON g.guest_id = b.guest_id JOIN rooms r ON r.room_id = b.room_id JOIN room_categories c ON c.category_id = r.category_id
                      WHERE b.status IN ('Pending','Confirmed','Checked-in') ORDER BY b.check_in");
$title = 'Extra bed & breakfast requests'; $active = 'requests';
include dirname(__DIR__) . '/views/admin_header.php';
?>
<h1 class="h3 mb-3">Extra bed and breakfast requests</h1>
<section class="panel mb-4"><h2 class="panel-title">Extra beds (<?= money(Settings::num('extra_bed_price', 150)) ?> each)</h2>
<div class="table-wrap"><table class="table align-middle mb-0"><thead><tr><th>Booking</th><th>Guest</th><th>Room</th><th>Stay</th><th>Beds</th><th>Status</th><th class="text-end">Charge</th><th></th></tr></thead><tbody>
<?php foreach ($beds as $r): ?><tr>
  <td><a href="<?= url('admin/booking.php?id=' . (int)$r['booking_id']) ?>"><?= e($r['booking_ref']) ?></a></td><td><?= e($r['full_name']) ?> <span class="small text-muted">(<?= (int)$r['num_guests'] ?> guests)</span></td>
  <td><?= e($r['room_number']) ?></td><td class="text-nowrap"><?= fmt_date($r['check_in']) ?> → <?= fmt_date($r['check_out']) ?></td><td><?= (int)$r['quantity'] ?></td>
  <td><span class="chip chip-<?= $r['status'] === 'Approved' ? 'available' : ($r['status'] === 'Rejected' ? 'rejected' : 'pending') ?>"><?= e($r['status']) ?></span></td><td class="text-end"><?= money($r['amount']) ?></td>
  <td class="text-end"><form method="post" class="d-inline-flex gap-1"><?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= (int)$r['booking_id'] ?>">
    <?php if ($r['status'] !== 'Approved'): ?><button class="btn btn-sm btn-success" name="action" value="bed_approve">Approve</button><?php endif; ?>
    <?php if ($r['status'] === 'Pending'): ?><button class="btn btn-sm btn-outline-danger" name="action" value="bed_reject">Reject</button><?php endif; ?></form></td></tr>
<?php endforeach; if (!$beds): ?><tr><td colspan="8" class="text-center text-muted py-3">No extra bed requests on open bookings.</td></tr><?php endif; ?>
</tbody></table></div></section>
<section class="panel"><h2 class="panel-title">Breakfast (<?= money(Settings::num('breakfast_price', 150)) ?> per extra person per day)</h2>
<div class="table-wrap"><table class="table align-middle mb-0"><thead><tr><th>Booking</th><th>Guest</th><th>Room</th><th>Stay</th><th>Breakfast</th><th>Free</th><th>Extra</th><th class="text-end">Charge</th><th>Change</th></tr></thead><tbody>
<?php foreach ($bfs as $r): ?><tr>
  <td><a href="<?= url('admin/booking.php?id=' . (int)$r['booking_id']) ?>"><?= e($r['booking_ref']) ?></a></td><td><?= e($r['full_name']) ?></td><td><?= e($r['room_number']) ?></td>
  <td class="text-nowrap"><?= fmt_date($r['check_in']) ?> → <?= fmt_date($r['check_out']) ?></td><td><?= (int)$r['persons'] ?></td><td><?= (int)$r['free_allowance'] ?></td><td><?= (int)$r['extra_persons'] ?></td>
  <td class="text-end"><?= (int)$r['extra_persons'] > 0 ? money($r['amount']) : 'Free' ?></td>
  <td><form method="post" class="d-inline-flex gap-1"><?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= (int)$r['booking_id'] ?>">
    <input class="form-control form-control-sm" style="width:4.5rem" type="number" name="persons" min="0" max="<?= (int)$r['capacity_max'] ?>" value="<?= (int)$r['persons'] ?>" aria-label="Breakfast persons">
    <button class="btn btn-sm btn-outline-oxblood" name="action" value="breakfast">Save</button></form></td></tr>
<?php endforeach; if (!$bfs): ?><tr><td colspan="9" class="text-center text-muted py-3">No breakfast requests on open bookings.</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php include dirname(__DIR__) . '/views/admin_footer.php'; ?>
