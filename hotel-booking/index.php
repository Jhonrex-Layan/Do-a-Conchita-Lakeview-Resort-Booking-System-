<?php
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/views/partials.php';
$title = 'Book your stay';
$nav = 'home';
$cats = Database::all('SELECT c.*, (SELECT COUNT(*) FROM rooms r WHERE r.category_id = c.category_id) AS room_count,
                              (SELECT GROUP_CONCAT(DISTINCT r.floor ORDER BY r.floor) FROM rooms r WHERE r.category_id = c.category_id) AS floors
                       FROM room_categories c ORDER BY c.rate');
$totalRooms = array_sum(array_column($cats, 'room_count'));
$gUser = Account::user();
$bedPrice = number_format(Settings::num('extra_bed_price', 150));
$bfPrice = number_format(Settings::num('breakfast_price', 150));
$holdHours = (int)Settings::get('pending_hold_hours', '48');
$tomorrow = date('Y-m-d', strtotime('+1 day'));
include __DIR__ . '/views/header.php';
?>
<div class="stack-lg">

  <!-- Hero with the availability search dock -->
  <div class="hero-band">
  <section class="hero" aria-label="Availability search">
    <img class="hero-media" src="<?= asset('img/hero-sunset.jpg') ?>" alt="Sunset over the lake at Doña Conchita Hotel" width="1600" height="900">
    <div class="hero-inner">
      <div class="hero-copy">
        <span class="hero-badge" role="status"><i class="bi bi-breakfast" aria-hidden="true"></i> Free breakfast with every stay</span>
        <h1>Rest by the lake <span class="hero-accent">at Doña Conchita.</span></h1>
        <p class="lead">Twelve rooms on the 2nd and 3rd floors, with our restaurant downstairs. Check live room availability, see your full PHP total upfront, and book at any hour.</p>
      </div>

      <form class="search-dock" method="get" action="<?= url('rooms.php') ?>">
        <div class="field">
          <label class="form-label" for="ci">Check-in</label>
          <input class="form-control" type="date" id="ci" name="check_in" min="<?= today() ?>" value="<?= e(today()) ?>" required>
        </div>
        <div class="field">
          <label class="form-label" for="co">Check-out</label>
          <input class="form-control" type="date" id="co" name="check_out" min="<?= e($tomorrow) ?>" value="<?= e($tomorrow) ?>" required>
        </div>
        <div class="field">
          <label class="form-label" for="gs">Guests</label>
          <div class="input-icon">
            <i class="bi bi-people" aria-hidden="true"></i>
            <input class="form-control" type="number" id="gs" name="guests" min="1" max="10" value="2" required>
          </div>
        </div>
        <div class="action">
          <span class="nights" id="nights-preview" aria-live="polite">1 night selected</span>
          <button class="btn btn-oxblood" type="submit">Check rooms</button>
        </div>
      </form>
    </div>
  </section>
  </div>

  <!-- Quick links and highlights -->
  <section class="stack-md" aria-label="Quick links and highlights">
    <nav class="quick-links" aria-label="Quick links">
      <a href="<?= url('rooms.php') ?>">
        <i class="bi bi-door-open" aria-hidden="true"></i>
        <span class="ql-text"><strong>Book a room</strong><span class="ql-sub">Pick dates and compare our <?= count($cats) === 3 ? 'three' : (int)count($cats) ?> room types</span></span>
      </a>
      <a href="<?= url('calendar.php') ?>">
        <i class="bi bi-calendar-plus" aria-hidden="true"></i>
        <span class="ql-text"><strong>Availability</strong><span class="ql-sub">Open dates across all <?= (int)$totalRooms ?> rooms</span></span>
      </a>
      <a href="<?= url('lookup.php') ?>">
        <i class="bi bi-search" aria-hidden="true"></i>
        <span class="ql-text"><strong>Find my booking</strong><span class="ql-sub">Track status with your HB reference</span></span>
      </a>
      <?php if ($gUser): ?>
      <a href="<?= url('account/index.php') ?>">
        <i class="bi bi-person" aria-hidden="true"></i>
        <span class="ql-text"><strong>My bookings</strong><span class="ql-sub">Hello, <?= e(explode(' ', trim($gUser['full_name']))[0]) ?></span></span>
      </a>
      <?php else: ?>
      <a href="<?= url('login.php') ?>">
        <i class="bi bi-person" aria-hidden="true"></i>
        <span class="ql-text"><strong>Guest account</strong><span class="ql-sub">Sign in to manage stays or register</span></span>
      </a>
      <?php endif; ?>
    </nav>

    <div class="facts">
      <div class="fact"><strong>Free breakfast</strong><span>Included for 2 guests, or 4 in the Presidential Suite.</span></div>
      <div class="fact"><strong>See the price first</strong><span>Full PHP total calculated before you send anything.</span></div>
      <div class="fact"><strong>Live availability</strong><span>Rooms and dates update the moment a booking changes.</span></div>
      <div class="fact"><strong>Restaurant downstairs</strong><span>Dine right on the 1st floor throughout your stay.</span></div>
    </div>
  </section>

  <!-- Room categories -->
  <section id="rooms" aria-label="Room categories">
    <div class="section-head">
      <div>
        <h2>Three kinds of rooms</h2>
        <p>Every room includes free breakfast. Extra beds are <span class="mono text-body">₱<?= $bedPrice ?></span> each, and extra breakfast is <span class="mono text-body">₱<?= $bfPrice ?></span> per person.</p>
      </div>
      <a class="section-link" href="<?= url('calendar.php') ?>">Compare dates <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
    </div>

    <div class="row g-4 align-items-stretch">
      <?php foreach ($cats as $idx => $c):
          $n = (int)$c['room_count'];
          $count = $n . ' ' . (stripos((string)$c['name'], 'suite') !== false ? 'suite' : 'room') . ($n === 1 ? '' : 's');
          $floors = array_filter(array_map('intval', explode(',', (string)$c['floors'])));
          $floorText = $floors ? implode(' &amp; ', array_map(fn($f) => e(preg_replace('/ Floor$/', '', ordinal_floor($f))), $floors)) . ' floor' : '';
          $maxBeds = Pricing::maxExtraBeds($c);
          $isFeatured = $idx === 1;
      ?>
      <div class="col-md-4">
        <article class="room-card">
          <div class="photo">
            <img src="<?= url($c['photo_url'] ?: 'assets/img/room-matrimonial.svg') ?>" alt="<?= e($c['name']) ?> at Doña Conchita Hotel" loading="lazy">
            <?php if (!empty($c['has_balcony'])): ?>
              <span class="photo-badge brass"><i class="bi bi-balcony" aria-hidden="true"></i> Private balcony · <?= e($count) ?></span>
            <?php elseif ((int)$c['capacity_max'] >= 8): ?>
              <span class="photo-badge"><i class="bi bi-groups" aria-hidden="true"></i> <?= e($count) ?> · Up to <?= (int)$c['capacity_max'] ?> guests</span>
            <?php else: ?>
              <span class="photo-badge"><i class="bi bi-check-circle" aria-hidden="true"></i> <?= e($count) ?><?= $floorText ? ' · ' . $floorText : '' ?></span>
            <?php endif; ?>
          </div>
          <div class="body">
            <div class="d-flex justify-content-between align-items-baseline gap-2">
              <h3 class="m-0"><?= e($c['name']) ?></h3>
              <div class="price"><?= money_short($c['rate']) ?> / night</div>
            </div>
            <p class="desc"><?= e($c['description']) ?></p>
            <ul class="feature-list">
              <li><i class="bi bi-people" aria-hidden="true"></i><span>Sleeps <?= (int)$c['capacity_min'] ?>–<?= (int)$c['capacity_max'] ?> guests</span></li>
              <li><i class="bi bi-breakfast" aria-hidden="true"></i><span>Free breakfast for <?= (int)$c['free_breakfast'] ?> persons</span></li>
              <?php if ($maxBeds > 0): ?><li><i class="bi bi-single-bed" aria-hidden="true"></i><span>Up to <?= (int)$maxBeds ?> extra bed<?= $maxBeds === 1 ? '' : 's' ?> available</span></li><?php endif; ?>
            </ul>
            <div class="mt-auto">
              <a class="btn <?= $isFeatured ? 'btn-oxblood' : 'btn-outline-oxblood' ?> w-100" href="<?= url('room_type.php?id=' . (int)$c['category_id']) ?>">View <?= e($c['name']) ?></a>
            </div>
          </div>
        </article>
      </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- How booking works -->
  <section aria-label="How booking works">
    <div class="section-head">
      <div>
        <h2>How booking works</h2>
        <p>Three clear steps, and you can send a request at any hour.</p>
      </div>
    </div>
    <div class="how">
      <div class="how-card">
        <i class="bi bi-badge" aria-hidden="true"></i>
        <h3>Send your request</h3>
        <p>Pick your dates and a room, then add your name, phone number, and a quick camera scan of one valid ID.</p>
      </div>
      <div class="how-card">
        <i class="bi bi-confirmation" aria-hidden="true"></i>
        <h3>Get your reference</h3>
        <p>Receive a booking reference (<span class="mono">HB-<?= date('Ymd') ?>-XXXX</span>) right away. Your request is <strong>Pending Verification</strong>, not yet a confirmed reservation<?= $holdHours > 0 ? ', and your room is held for ' . $holdHours . ' hours' : ' and your room is held' ?> while we check it.</p>
      </div>
      <div class="how-card">
        <i class="bi bi-verified ok" aria-hidden="true"></i>
        <h3>We confirm it</h3>
        <p>Our front desk checks your ID and confirms your reservation. Follow your status anytime in <a href="<?= url('lookup.php') ?>">Find my booking</a>.</p>
      </div>
    </div>
  </section>

</div>
<script>
// Keep check-out after check-in, and show how many nights are selected.
(function () {
  var ci = document.getElementById('ci'), co = document.getElementById('co'), out = document.getElementById('nights-preview');
  function iso(d) { return d.toISOString().slice(0, 10); }
  function update() {
    var a = new Date(ci.value), b = new Date(co.value);
    if (isNaN(a)) return;
    var next = new Date(a); next.setUTCDate(next.getUTCDate() + 1);
    co.min = iso(next);
    if (isNaN(b) || b < next) { co.value = iso(next); b = next; }
    var n = Math.round((b - a) / 86400000);
    out.textContent = n === 1 ? '1 night selected' : n + ' nights selected';
  }
  ci.addEventListener('change', update);
  co.addEventListener('change', update);
  update();
})();
</script>
<?php include __DIR__ . '/views/footer.php'; ?>
