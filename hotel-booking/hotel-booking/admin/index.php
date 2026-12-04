<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Auth::needLogin();
BookingService::expirePending();
$today = today();
$rooms = BookingService::roomStatuses($today);
$cnt = ['Available' => 0, 'Pending Verification' => 0, 'Reserved' => 0, 'Occupied' => 0, 'Under Maintenance' => 0];
foreach ($rooms as $r) $cnt[$r['status']]++;
$byFloor = [];
foreach ($rooms as $r) $byFloor[(int)$r['floor']][] = $r;
ksort($byFloor);

$pending   = (int)Database::value("SELECT COUNT(*) FROM bookings WHERE status = 'Pending'");
$confirmed = (int)Database::value("SELECT COUNT(*) FROM bookings WHERE status = 'Confirmed'");
$total     = (int)Database::value('SELECT COUNT(*) FROM bookings');
$revenue   = (float)Database::value('SELECT COALESCE(SUM(amount),0) FROM payments');
$idsWaiting = (int)Database::value("SELECT COUNT(*) FROM guest_ids WHERE verification = 'Pending'");
$activeRes = (int)Database::value("SELECT COUNT(*) FROM bookings WHERE status IN ('Pending','Confirmed','Checked-in')");
$arrivals = Database::all("SELECT b.booking_id, b.booking_ref, b.status, b.nights, b.payment_status, g.full_name, r.room_number, c.name AS category_name FROM bookings b JOIN guests g ON g.guest_id = b.guest_id
                           JOIN rooms r ON r.room_id = b.room_id JOIN room_categories c ON c.category_id = r.category_id WHERE b.check_in = ? AND b.status IN ('Confirmed','Checked-in') ORDER BY r.room_number", [$today]);
$departures = Database::all("SELECT b.booking_id, b.booking_ref, b.status, b.nights, b.payment_status, g.full_name, r.room_number, c.name AS category_name FROM bookings b JOIN guests g ON g.guest_id = b.guest_id
                             JOIN rooms r ON r.room_id = b.room_id JOIN room_categories c ON c.category_id = r.category_id WHERE b.check_out = ? AND b.status IN ('Checked-in','Checked-out') ORDER BY r.room_number", [$today]);
$recent = Database::all('SELECT a.*, u.full_name FROM activity_logs a LEFT JOIN users u ON u.user_id = a.user_id ORDER BY a.log_id DESC LIMIT 10');
$title = 'Dashboard'; $active = 'dashboard';
include dirname(__DIR__) . '/views/admin_header.php';
$cls = ['Available' => 'available', 'Pending Verification' => 'pending', 'Reserved' => 'reserved', 'Occupied' => 'occupied', 'Under Maintenance' => 'maint'];
?>
<div class="dash-head">
  <div><h1 class="mb-0">Dashboard</h1><p class="text-muted small mb-0"><?= date('l, F j, Y') ?> · Front desk overview</p></div>
  <?php if ($idsWaiting > 0): ?><a class="rd-badge text-decoration-none" href="<?= url('admin/bookings.php?status=Pending') ?>"><i class="bi bi-patch-check" aria-hidden="true"></i> <?= $idsWaiting ?> ID<?= $idsWaiting === 1 ? '' : 's' ?> awaiting review</a>
  <?php else: ?><span class="chip chip-available">No IDs waiting for review</span><?php endif; ?>
</div>

<section class="kpi-grid" aria-label="Key metrics">
  <div class="kpi"><span class="k-l">Available today</span><span class="k-n text-tertiary"><?= $cnt['Available'] ?> / <?= count($rooms) ?></span><span class="k-s">Rooms ready for check-in</span></div>
  <div class="kpi"><span class="k-l">Pending verification</span><span class="k-n text-copper"><?= $pending ?></span><span class="k-s">Holding rooms (<?= (int)Settings::get('pending_hold_hours', '48') ?>h)</span></div>
  <div class="kpi"><span class="k-l">Check-ins / outs</span><span class="k-n"><?= count($arrivals) ?> / <?= count($departures) ?></span><span class="k-s">Scheduled today</span></div>
  <div class="kpi"><span class="k-l">Collected revenue</span><span class="k-n text-primary-ox mono"><?= money_short($revenue) ?></span><span class="k-s"><?= $activeRes ?> active reservation<?= $activeRes === 1 ? '' : 's' ?></span></div>
</section>

<section class="panel mb-4" aria-label="Room layout today">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h2 class="panel-title m-0">Room layout today</h2>
    <div class="legend small">
      <?php foreach ($cls as $label => $c): ?><span><i style="background:var(--<?= ['available'=>'ok','pending'=>'pe','reserved'=>'re','occupied'=>'oc','maint'=>'mt'][$c] ?>)"></i><?= e($label) ?> (<?= $cnt[$label] ?>)</span><?php endforeach; ?>
    </div>
  </div>
  <?php foreach ($byFloor as $floor => $list): $nums = array_map(fn($r) => (int)$r['room_number'], $list); ?>
    <h3 class="floor-h"><?= e(ordinal_floor($floor)) ?> (Rooms <?= min($nums) ?>–<?= max($nums) ?>)</h3>
    <div class="floor-map">
      <?php foreach ($list as $r): ?>
        <a class="tile <?= $cls[$r['status']] ?>" href="<?= url('admin/rooms.php?room=' . (int)$r['room_id']) ?>" title="Room <?= e($r['room_number']) ?> · <?= e($r['status']) ?>">
          <span class="top"><span class="no"><?= e(str_pad($r['room_number'], 2, '0', STR_PAD_LEFT)) ?></span><span class="st"><?= e($r['status'] === 'Pending Verification' ? 'Pending' : ($r['status'] === 'Under Maintenance' ? 'Maint.' : $r['status'])) ?></span></span>
          <span class="ty"><?= e(preg_replace('/ Room$/', '', $r['category_name'])) ?></span>
          <span class="who"><?= $r['booking'] ? e($r['booking']['full_name']) : ($r['block_reason'] ? e($r['block_reason']) : ($r['status'] === 'Available' ? 'Ready' : '&nbsp;')) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
</section>

<div class="row g-4">
  <div class="col-lg-6"><section class="panel h-100" aria-label="Today's check-ins">
    <h2 class="panel-title">Today's check-ins</h2>
    <?php if (!$arrivals): ?><p class="text-muted mb-0">No arrivals today.</p><?php else: ?>
    <div class="dash-list">
      <?php foreach ($arrivals as $a): ?><div>
        <div><strong>Room <?= e($a['room_number']) ?> · <?= e($a['full_name']) ?></strong><p><?= e($a['category_name']) ?> · <?= (int)$a['nights'] ?> night<?= (int)$a['nights'] === 1 ? '' : 's' ?></p></div>
        <a class="mono" href="<?= url('admin/booking.php?id=' . (int)$a['booking_id']) ?>"><?= e($a['booking_ref']) ?></a>
      </div><?php endforeach; ?>
    </div><?php endif; ?>
  </section></div>
  <div class="col-lg-6"><section class="panel h-100" aria-label="Today's check-outs">
    <h2 class="panel-title">Today's check-outs</h2>
    <?php if (!$departures): ?><p class="text-muted mb-0">No departures today.</p><?php else: ?>
    <div class="dash-list">
      <?php foreach ($departures as $a): ?><div>
        <div><strong>Room <?= e($a['room_number']) ?> · <?= e($a['full_name']) ?></strong><p><?= e($a['category_name']) ?> · <?= e($a['payment_status']) ?></p></div>
        <a class="mono" href="<?= url('admin/booking.php?id=' . (int)$a['booking_id']) ?>"><?= e($a['booking_ref']) ?></a>
      </div><?php endforeach; ?>
    </div><?php endif; ?>
  </section></div>
  <div class="col-12"><section class="panel">
    <div class="d-flex justify-content-between"><h2 class="panel-title">Recent booking activity</h2>
      <?php if ($user['role'] === 'admin'): ?><a class="small" href="<?= url('admin/activity.php') ?>">See all</a><?php endif; ?></div>
    <?php if (!$recent): ?><p class="text-muted mb-0">Nothing yet.</p><?php else: ?>
    <div class="table-wrap"><table class="table table-sm mb-0"><tbody>
      <?php foreach ($recent as $a): ?><tr><td class="text-nowrap text-muted"><?= fmt_dt($a['created_at']) ?></td><td><?= e($a['full_name'] ?: 'Guest / system') ?></td>
        <td><?= e(str_replace('_', ' ', $a['action'])) ?></td><td class="text-muted"><?= e($a['details']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </section></div>
</div>
<?php include dirname(__DIR__) . '/views/admin_footer.php'; ?>
