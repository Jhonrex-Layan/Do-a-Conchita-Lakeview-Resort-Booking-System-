<?php
$hotelAddress = Settings::get('hotel_address', '');
$hotelPhone = Settings::get('hotel_phone', '');
$gUser = Account::user();
$nav = $nav ?? '';
?></main>
<footer class="site-foot no-print">
  <div class="container">
    <div class="row g-4 g-lg-5">
      <div class="col-lg-5">
        <div class="foot-brand">
          <img src="<?= asset('img/logo-64.png') ?>" width="48" height="48" alt="Doña Conchita Hotel">
          <strong><?= e(APP_NAME) ?></strong>
        </div>
        <p class="mb-0">Twelve rooms on the 2nd and 3rd floors, with the restaurant on the 1st floor. Book at any hour and see your total before you send anything.</p>
      </div>
      <div class="col-6 col-lg-3">
        <h2 class="foot-h">Explore</h2>
        <ul class="foot-links">
          <li><a href="<?= url('index.php') ?>">Home</a></li>
          <li><a href="<?= url('rooms.php') ?>">Rooms &amp; booking</a></li>
          <li><a href="<?= url('calendar.php') ?>">Availability calendar</a></li>
          <li><a href="<?= url('lookup.php') ?>">Find my booking</a></li>
        </ul>
      </div>
      <div class="col-6 col-lg-4">
        <h2 class="foot-h">Your account</h2>
        <ul class="foot-links">
          <?php if ($gUser): ?>
            <li><a href="<?= url('account/index.php') ?>">My bookings</a></li>
            <li><a href="<?= url('account/profile.php') ?>">My details</a></li>
            <li><a href="<?= url('logout.php') ?>">Sign out</a></li>
          <?php else: ?>
            <li><a href="<?= url('login.php') ?>">Sign in</a></li>
            <li><a href="<?= url('register.php') ?>">Create an account</a></li>
          <?php endif; ?>
          <li><a href="<?= url('admin/login.php') ?>">Staff sign in</a></li>
        </ul>
        <div class="foot-note mt-3"><?= e($hotelAddress) ?><?= $hotelPhone ? ' · ' . e($hotelPhone) : '' ?></div>
      </div>
    </div>
  </div>
</footer>

<nav class="tabbar no-print" aria-label="Quick navigation">
  <a href="<?= url('index.php') ?>" class="<?= $nav === 'home' ? 'on' : '' ?>"><i class="bi bi-house-door"></i><span>Home</span></a>
  <a href="<?= url('rooms.php') ?>" class="<?= $nav === 'rooms' ? 'on' : '' ?>"><i class="bi bi-door-open"></i><span>Rooms</span></a>
  <a href="<?= url('rooms.php') ?>" class="tab-book" aria-label="Book a room"><i class="bi bi-calendar-plus"></i><span>Book</span></a>
  <?php if ($gUser): ?>
    <a href="<?= url('account/index.php') ?>" class="<?= $nav === 'mybookings' ? 'on' : '' ?>"><i class="bi bi-journal-text"></i><span>Bookings</span></a>
    <a href="<?= url('account/profile.php') ?>" class="<?= $nav === 'account' ? 'on' : '' ?>"><i class="bi bi-person-circle"></i><span>Account</span></a>
  <?php else: ?>
    <a href="<?= url('lookup.php') ?>" class="<?= $nav === 'lookup' ? 'on' : '' ?>"><i class="bi bi-search"></i><span>Find</span></a>
    <a href="<?= url('login.php') ?>"><i class="bi bi-person-circle"></i><span>Sign in</span></a>
  <?php endif; ?>
</nav>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('js/zoom.js')) ?>"></script>
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<?php foreach (($scripts ?? []) as $s): ?><script src="<?= e($s) ?>"></script>
<?php endforeach; ?>
</body>
</html>
