<?php
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/views/partials.php';
BookingService::expirePending();
[$in, $out, $guests, $err] = search_inputs();
if ($err) flash('err', $err);
$rooms = BookingService::roomsWithAvailability($in, $out);
$hasDates = $in !== '';
$byFloor = [];
foreach ($rooms as $r) $byFloor[(int)$r['floor']][] = $r;
$free = count(array_filter($rooms, fn($r) => $r['available']));
$title = 'Rooms and availability';
$nav = 'rooms';
$flow = $hasDates ? 2 : 1;
include __DIR__ . '/views/header.php';
?>
<h1 class="mb-1">Rooms and availability</h1>
<p class="text-muted">All 12 rooms. Pick dates to see which are free.</p>
<form class="panel mb-4" method="get">
  <div class="row g-2 align-items-end">
    <div class="col-6 col-md-3"><label class="form-label" for="ci">Check-in</label><input class="form-control" type="date" id="ci" name="check_in" min="<?= today() ?>" value="<?= e($in) ?>" required></div>
    <div class="col-6 col-md-3"><label class="form-label" for="co">Check-out</label><input class="form-control" type="date" id="co" name="check_out" min="<?= today() ?>" value="<?= e($out) ?>" required></div>
    <div class="col-6 col-md-2"><label class="form-label" for="gs">Guests</label><input class="form-control" type="number" id="gs" name="guests" min="1" max="10" value="<?= (int)$guests ?>"></div>
    <div class="col-6 col-md-2 d-grid"><button class="btn btn-oxblood" type="submit">Check rooms</button></div>
    <div class="col-12 col-md-2 d-grid"><a class="btn btn-outline-oxblood" href="<?= url('calendar.php') ?>">Open calendar</a></div>
  </div>
  <?php if ($hasDates): ?>
    <p class="mt-3 mb-0"><strong><?= $free ?> of 12 rooms</strong> are free from <?= fmt_date($in) ?> to <?= fmt_date($out) ?> (<?= days_between($in, $out) ?> night<?= days_between($in, $out) === 1 ? '' : 's' ?>).
    Rooms with a pending request are held for <?= (int)Settings::get('pending_hold_hours', '48') ?> hours so two guests can't request the same room.</p>
  <?php endif; ?>
</form>
<?php foreach ($byFloor as $floor => $list): ?>
  <div class="floor-title"><h2 class="h4 m-0"><?= e(ordinal_floor($floor)) ?></h2></div>
  <div class="row g-4">
    <?php foreach ($list as $r) echo room_card($r, $in, $out, $guests); ?>
  </div>
<?php endforeach; ?>
<?php include __DIR__ . '/views/footer.php'; ?>
