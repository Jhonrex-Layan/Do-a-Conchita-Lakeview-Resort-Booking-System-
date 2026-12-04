<?php
/** Property & room details: one room category with gallery, specs, floor directory, house rules and a live price calculator. */
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/views/partials.php';
BookingService::expirePending();

$catId = (int)get('id');
$cat = $catId ? Database::one('SELECT * FROM room_categories WHERE category_id = ?', [$catId]) : null;
if (!$cat) { flash('info', 'Choose a room type first.'); redirect('rooms.php'); }

$in     = valid_date(get('check_in')) ? get('check_in') : today();
$out    = valid_date(get('check_out')) && get('check_out') > $in ? get('check_out') : date('Y-m-d', strtotime($in . ' +1 day'));
$cap    = ['category_id' => $cat['category_id'], 'name' => $cat['name'], 'capacity_min' => $cat['capacity_min'], 'capacity_max' => $cat['capacity_max']];
$maxBeds   = Pricing::maxExtraBeds($cap);
$maxGuests = Pricing::maxGuests($cap);
$capMin = (int)$cat['capacity_min'];
$guests = max(1, min($maxGuests, (int)get('guests', (string)$capMin)));
$beds   = max(0, min($maxBeds, (int)get('extra_beds', (string)max(0, $guests - $capMin))));
$bedPrice = Settings::num('extra_bed_price', 150);
$bfPrice  = Settings::num('breakfast_price', 150);
$holdHours = (int)Settings::get('pending_hold_hours', '48');

$rooms = BookingService::roomsWithAvailability($in, $out, $catId);
$freeRooms = array_values(array_filter($rooms, fn($r) => $r['available']));
$byFloor = [];
foreach ($rooms as $r) $byFloor[(int)$r['floor']][] = $r;
ksort($byFloor);

// "Request to book": go to the booking form with the first free room of this type.
if (get('go') === '1') {
    if (!$freeRooms) {
        flash('err', 'No ' . $cat['name'] . ' is free for those dates. Try other dates or another room type.');
    } else {
        redirect('book.php?' . http_build_query(['room' => $freeRooms[0]['room_id'], 'check_in' => $in, 'check_out' => $out, 'guests' => $guests]));
    }
}

$quote = Pricing::quote($cap + ['category_id' => $catId, 'free_breakfast' => $cat['free_breakfast']], $in, $out, $guests, $beds, min($guests, (int)$cat['free_breakfast']));
$name = (string)$cat['name'];
$isSuite = stripos($name, 'suite') !== false;
$noun = $isSuite ? 'suite' : 'room';
$nRooms = count($rooms);
$floorNums = array_keys($byFloor);
$floorText = $floorNums ? implode(' & ', array_map(fn($f) => preg_replace('/ Floor$/', '', ordinal_floor($f)), $floorNums)) . ' floor' . (count($floorNums) > 1 ? 's' : '') : '';
$numbers = implode(', ', array_map(fn($r) => $r['room_number'], $rooms));
$features = array_filter(array_map('trim', explode(',', (string)$cat['amenities'])));
$mustLogin = !empty($GLOBALS['CONFIG']['accounts']['require_login_to_book']) && !Account::user();

// gallery: this type first, then the other room types and the lake view
$others = Database::all('SELECT name, photo_url FROM room_categories WHERE category_id <> ? ORDER BY rate', [$catId]);
$gallery = [[$cat['photo_url'] ?: 'assets/img/room-matrimonial.svg', $name . ' interior']];
$gallery[] = ['assets/img/hero-sunset.jpg', 'Sunset view from Doña Conchita Hotel'];
foreach (array_slice($others, 0, 2) as $o) $gallery[] = [$o['photo_url'] ?: 'assets/img/room-matrimonial.svg', $o['name'] . ' option'];

$title = $name . ' details';
$nav = 'rooms';
$crumbs = [['Rooms', 'rooms.php'], [$name . ' details', null]];
$flow = 0;
include __DIR__ . '/views/header.php';
?>
<section class="rd-head" aria-label="Property gallery">
  <div class="rd-title">
    <div>
      <?php if ($cat['has_balcony']): ?><span class="rd-badge"><i class="bi bi-balcony" aria-hidden="true"></i> Private balcony · Free breakfast for <?= (int)$cat['free_breakfast'] ?></span>
      <?php else: ?><span class="rd-badge"><i class="bi bi-breakfast" aria-hidden="true"></i> Free breakfast for <?= (int)$cat['free_breakfast'] ?> persons</span><?php endif; ?>
      <h1><?= e(APP_NAME) ?> — <?= e($name) ?></h1>
      <p class="text-muted mb-0"><?= $nRooms ? e(ucfirst($noun)) . ($nRooms > 1 ? 's' : '') . ' ' . e($numbers) . ' · ' . e($floorText) . ' · ' : '' ?>Restaurant on the 1st floor</p>
    </div>
    <div class="rd-price"><span class="mono"><?= money_short($cat['rate']) ?></span> <small>/ night</small></div>
  </div>
  <div class="rd-gallery">
    <figure class="rd-main"><img src="<?= url($gallery[0][0]) ?>" alt="<?= e($gallery[0][1]) ?>"></figure>
    <div class="rd-side">
      <figure class="rd-wide"><img src="<?= url($gallery[1][0]) ?>" alt="<?= e($gallery[1][1]) ?>" loading="lazy"></figure>
      <?php foreach (array_slice($gallery, 2) as $g): ?>
        <figure><img src="<?= url($g[0]) ?>" alt="<?= e($g[1]) ?>" loading="lazy"></figure>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<div class="row g-4 g-xl-5 align-items-start mt-1">
  <div class="col-lg-7 d-flex flex-column gap-4">
    <section class="rd-specs" aria-label="Room highlights">
      <div><i class="bi bi-people" aria-hidden="true"></i><strong><?= $capMin ?>–<?= (int)$cat['capacity_max'] ?> guests</strong><span>Base capacity <?= $capMin ?></span></div>
      <div><i class="bi bi-<?= $cat['has_balcony'] ? 'balcony' : 'bed' ?>" aria-hidden="true"></i><strong><?= $cat['has_balcony'] ? 'Balcony' : 'Comfort' ?></strong><span><?= $cat['has_balcony'] ? 'Private lakeside air' : 'Quiet guest room' ?></span></div>
      <div><i class="bi bi-breakfast" aria-hidden="true"></i><strong>Breakfast</strong><span>Free for <?= (int)$cat['free_breakfast'] ?> persons</span></div>
      <div><i class="bi bi-stairs" aria-hidden="true"></i><strong><?= e($floorText ?: '2nd & 3rd floor') ?></strong><span>Above restaurant</span></div>
    </section>

    <section aria-label="About the property">
      <h2 class="rd-h">About the property &amp; stay</h2>
      <p class="text-muted"><?= e(APP_NAME) ?> offers twelve quiet guest rooms across the 2nd and 3rd floors, with our full-service restaurant downstairs on the 1st floor. <?= e($cat['description']) ?></p>
      <p class="text-muted">Every stay includes complimentary breakfast for <?= (int)$cat['free_breakfast'] ?> guests served in the 1st-floor restaurant. Need more sleeping space? Up to <?= $maxBeds ?> extra beds can be added at <span class="mono text-body">₱<?= number_format($bedPrice) ?></span> per bed<?= Settings::get('extra_bed_mode', 'per_stay') === 'per_night' ? ' per night' : ' per stay' ?>. Extra breakfast is <span class="mono text-body">₱<?= number_format($bfPrice) ?></span> per person per day.</p>
      <?php if ($features): ?>
        <ul class="feature-list rd-features">
          <?php foreach ($features as $f): ?><li><i class="bi <?= e(amenity_icon($f)) ?>" aria-hidden="true"></i><span><?= e($f) ?></span></li><?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <section aria-label="Floor directory">
      <h2 class="rd-h">Hotel layout &amp; room numbers</h2>
      <div class="row g-3">
        <div class="col-sm-4"><div class="rd-floor"><span class="lbl brass">1st Floor</span><h3>Dining &amp; Front Desk</h3><p>Complimentary breakfast, all-day dining and check-in assistance.</p></div></div>
        <?php foreach ($byFloor as $f => $list): $nums = array_map(fn($r) => (int)$r['room_number'], $list); ?>
        <div class="col-sm-4"><div class="rd-floor"><span class="lbl"><?= e(ordinal_floor($f)) ?></span>
          <h3><?= e($name) ?> <?= count($list) > 1 ? 'rooms' : 'room' ?> <?= e(implode(', ', array_map(fn($r) => $r['room_number'], $list))) ?></h3>
          <p><?= count($list) ?> <?= $noun ?><?= count($list) > 1 ? 's' : '' ?> on this floor<?= $in ? ': ' . count(array_filter($list, fn($r) => $r['available'])) . ' free ' . e(fmt_date($in)) . ' – ' . e(fmt_date($out)) : '' ?>.</p></div></div>
        <?php endforeach; ?>
      </div>
    </section>

    <section aria-label="Booking policies">
      <h2 class="rd-h">House rules &amp; verification</h2>
      <div class="rd-rules">
        <div><i class="bi bi-badge" aria-hidden="true"></i><div><h3>Live ID camera scan required</h3><p>Guests scan one valid ID with their camera when submitting a request. Staff verify your ID before confirming.</p></div></div>
        <div><i class="bi bi-clock" aria-hidden="true"></i><div><h3><?= $holdHours > 0 ? $holdHours . '-hour pending hold' : 'Pending hold' ?></h3><p>Submitting a request holds your chosen room<?= $holdHours > 0 ? ' for ' . $holdHours . ' hours' : '' ?> under Pending Verification so no one else can book your dates.</p></div></div>
        <div><i class="bi bi-calendar-event" aria-hidden="true"></i><div><h3>Self-service date changes</h3><p>Change dates, room or extra beds online anytime before check-in day using Find my booking or your guest account.</p></div></div>
      </div>
    </section>
  </div>

  <aside class="col-lg-5" aria-label="Price summary and booking">
    <form class="rd-calc" method="get" id="rdForm" data-room="<?= (int)($rooms[0]['room_id'] ?? 0) ?>" data-api="<?= e(url('api/quote.php')) ?>"
          data-rate="<?= (float)$cat['rate'] ?>" data-bed="<?= $bedPrice ?>" data-cap-min="<?= $capMin ?>" data-max-beds="<?= $maxBeds ?>" data-max-guests="<?= $maxGuests ?>">
      <input type="hidden" name="id" value="<?= $catId ?>">
      <input type="hidden" name="go" value="1">
      <div class="rd-calc-top">
        <div><span class="mono rd-big"><?= money_short($cat['rate']) ?></span> <small class="text-muted">/ night</small></div>
        <span class="chip <?= $freeRooms ? 'chip-available' : 'chip-occupied' ?>" id="rdAvail"><?= $freeRooms ? count($freeRooms) . ' of ' . $nRooms . ' available' : 'Not available' ?></span>
      </div>
      <div class="row g-2">
        <div class="col-6"><label class="form-label" for="rdCi">Check-in</label><input class="form-control" type="date" id="rdCi" name="check_in" min="<?= today() ?>" value="<?= e($in) ?>" required></div>
        <div class="col-6"><label class="form-label" for="rdCo">Check-out</label><input class="form-control" type="date" id="rdCo" name="check_out" min="<?= today() ?>" value="<?= e($out) ?>" required></div>
        <div class="col-6"><label class="form-label" for="rdGuests">Guests (<?= $capMin ?>–<?= $maxGuests ?>)</label><input class="form-control" type="number" id="rdGuests" name="guests" min="1" max="<?= $maxGuests ?>" value="<?= $guests ?>"></div>
        <div class="col-6"><label class="form-label" for="rdBeds">Extra beds (max <?= $maxBeds ?>)</label><input class="form-control" type="number" id="rdBeds" name="extra_beds" min="0" max="<?= $maxBeds ?>" value="<?= $beds ?>"></div>
      </div>
      <div class="rd-break" aria-live="polite">
        <div><span id="rdRoomLabel">Room (<?= money_short($cat['rate']) ?> × <?= (int)$quote['nights'] ?> night<?= $quote['nights'] === 1 ? '' : 's' ?>)</span><span class="mono" id="rdRoom"><?= money_short($quote['room_charge']) ?></span></div>
        <div><span id="rdBedLabel">Extra bed (<?= $beds ?> × ₱<?= number_format($bedPrice) ?>)</span><span class="mono" id="rdBed"><?= money_short($quote['extra_bed_charge']) ?></span></div>
        <div><span>Free breakfast (<?= (int)$cat['free_breakfast'] ?> guests)</span><span class="mono text-success-emphasis">Included</span></div>
        <div class="rd-total"><span>Estimated total</span><span class="mono" id="rdTotal"><?= money_short($quote['total']) ?></span></div>
        <p class="rd-err" id="rdErr" role="alert" <?= $quote['errors'] ? '' : 'hidden' ?>><?= e(implode(' ', $quote['errors'])) ?></p>
      </div>
      <button class="btn btn-oxblood btn-lg w-100" type="submit"><?= $mustLogin ? '<i class="bi bi-person-lock"></i> Sign in to request' : 'Request to book' ?></button>
      <p class="small text-muted text-center mb-0">No payment charged now. You will receive an <span class="mono text-body">HB</span> reference immediately.</p>
    </form>
    <a class="btn btn-outline-oxblood w-100 mt-3" href="<?= url('rooms.php') ?>"><i class="bi bi-arrow-left"></i> See all 12 rooms</a>
  </aside>
</div>
<?php $scripts = [asset('js/room-details.js')]; include __DIR__ . '/views/footer.php'; ?>
