<?php
/**
 * Public site header.
 * Expects: $title (string), $nav (active menu key: home|rooms|calendar|lookup|mybookings|account).
 * Optional: $crumbs (list of [label, path|null] shown after "Home"), $flow (1-4 = step of the booking journey).
 */
$title = $title ?? APP_NAME;
$nav = $nav ?? '';
$flow = (int)($flow ?? 0);
$guestUser = Account::user();
$hotelAddress = Settings::get('hotel_address', '');
$hotelPhone = Settings::get('hotel_phone', '');
$firstName = $guestUser ? explode(' ', trim($guestUser['full_name']))[0] : '';

$sections = ['rooms' => 'Rooms', 'calendar' => 'Availability calendar', 'lookup' => 'Find my booking', 'mybookings' => 'My bookings', 'account' => 'My details'];
if (!isset($crumbs) && $nav !== 'home' && isset($sections[$nav])) $crumbs = [[$sections[$nav], null]];
$crumbs = $crumbs ?? [];
$steps = ['Choose dates', 'Pick a room', 'Your details', 'Request sent'];
$here = ltrim(($_SERVER['REQUEST_URI'] ?? ''), '/');
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#6a071c">
  <title><?= e($title) ?> | <?= e(APP_NAME) ?></title>
  <script>(function(){try{var t=localStorage.getItem('dc-theme');if(t!=='dark'&&t!=='light')t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';var r=document.documentElement;r.setAttribute('data-theme',t);r.setAttribute('data-bs-theme',t);}catch(e){}})();</script>
  <link rel="icon" type="image/png" href="<?= asset('img/favicon.png') ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Geologica:wght@400;500;600;700&family=Fragment+Mono&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="<?= asset('css/app.css') ?>" rel="stylesheet">
</head>
<body class="site has-tabbar">
<a class="skip-link" href="#content">Skip to main content</a>

<div class="topstrip d-none d-md-block no-print">
  <div class="container">
    <span class="ts-item"><i class="bi bi-geo-alt-fill ic-primary" aria-hidden="true"></i> <?= e($hotelAddress) ?></span>
    <span class="ts-group">
      <?php if ($hotelPhone): ?><a class="ts-item" href="tel:<?= e(preg_replace('/[^\d+]/', '', $hotelPhone)) ?>"><i class="bi bi-telephone-fill ic-primary" aria-hidden="true"></i> <?= e($hotelPhone) ?></a><?php endif; ?>
      <span class="ts-item"><i class="bi bi-cup-hot-fill ic-secondary" aria-hidden="true"></i> 1st-floor restaurant open daily</span>
      <a class="ts-item" href="<?= url('admin/login.php') ?>"><i class="bi bi-shield-lock-fill" aria-hidden="true"></i> Staff portal</a>
    </span>
  </div>
</div>

<header class="site-nav no-print">
  <nav class="navbar navbar-expand-lg" aria-label="Main">
    <div class="container">
      <a class="navbar-brand brand" href="<?= url('index.php') ?>">
        <img src="<?= asset('img/logo-160.png') ?>" width="48" height="48" alt="Doña Conchita Hotel crest">
        <span><span class="brand-name">Doña Conchita</span><small>Hotel &amp; Restaurant</small></span>
      </a>
      <button type="button" class="btn theme-toggle d-lg-none ms-auto me-2" data-theme-toggle aria-label="Switch to dark mode" aria-pressed="false"><i class="bi bi-moon-stars"></i></button>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
      </button>
      <div class="collapse navbar-collapse" id="mainNav">
        <ul class="navbar-nav mx-lg-auto align-items-lg-center gap-lg-1">
          <li class="nav-item"><a class="nav-link <?= $nav === 'home' ? 'active' : '' ?>" <?= $nav === 'home' ? 'aria-current="page"' : '' ?> href="<?= url('index.php') ?>">Home</a></li>
          <li class="nav-item"><a class="nav-link <?= $nav === 'rooms' ? 'active' : '' ?>" <?= $nav === 'rooms' ? 'aria-current="page"' : '' ?> href="<?= url('rooms.php') ?>">Rooms</a></li>
          <li class="nav-item"><a class="nav-link <?= $nav === 'calendar' ? 'active' : '' ?>" <?= $nav === 'calendar' ? 'aria-current="page"' : '' ?> href="<?= url('calendar.php') ?>">Availability</a></li>
          <li class="nav-item"><a class="nav-link <?= $nav === 'lookup' ? 'active' : '' ?>" <?= $nav === 'lookup' ? 'aria-current="page"' : '' ?> href="<?= url('lookup.php') ?>">Find my booking</a></li>
        </ul>
        <div class="d-flex flex-column flex-lg-row align-items-lg-center gap-2 mt-3 mt-lg-0">
          <button type="button" class="btn theme-toggle d-none d-lg-inline-flex" data-theme-toggle aria-label="Switch to dark mode" aria-pressed="false"><i class="bi bi-moon-stars"></i></button>
          <?php if ($guestUser): ?>
            <div class="dropdown">
              <button class="btn btn-account dropdown-toggle w-100" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="avatar"><?= e(mb_strtoupper(mb_substr($firstName, 0, 1))) ?></span> <?= e($firstName) ?>
              </button>
              <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                <li><h6 class="dropdown-header"><?= e($guestUser['email']) ?></h6></li>
                <li><a class="dropdown-item" href="<?= url('account/index.php') ?>"><i class="bi bi-journal-text"></i> My bookings</a></li>
                <li><a class="dropdown-item" href="<?= url('account/profile.php') ?>"><i class="bi bi-person-gear"></i> My details &amp; password</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="<?= url('logout.php') ?>"><i class="bi bi-box-arrow-right"></i> Sign out</a></li>
              </ul>
            </div>
          <?php else: ?>
            <a class="btn btn-outline-oxblood" href="<?= url('login.php') ?>">Sign in</a>
          <?php endif; ?>
          <a class="btn btn-oxblood" href="<?= url('rooms.php') ?>"><i class="bi bi-calendar-plus" aria-hidden="true"></i> Book a room</a>
        </div>
      </div>
    </div>
  </nav>
</header>

<?php if ($crumbs || $flow): ?>
<div class="subbar no-print">
  <div class="container">
    <?php if ($crumbs): ?>
    <nav aria-label="Breadcrumb"><ol class="crumbs">
      <li><a href="<?= url('index.php') ?>"><i class="bi bi-house-door"></i> Home</a></li>
      <?php foreach ($crumbs as $i => [$label, $path]): $last = $i === count($crumbs) - 1; ?>
        <li <?= $last ? 'aria-current="page"' : '' ?>><?= $path ? '<a href="' . e(url($path)) . '">' . e($label) . '</a>' : e($label) ?></li>
      <?php endforeach; ?>
    </ol></nav>
    <?php endif; ?>
    <?php if ($flow): ?>
    <ol class="stepper" aria-label="Booking progress">
      <?php foreach ($steps as $i => $s): $n = $i + 1; $cls = $n < $flow ? 'done' : ($n === $flow ? 'now' : ''); ?>
        <li class="<?= $cls ?>" <?= $n === $flow ? 'aria-current="step"' : '' ?>><span class="dot"><?= $n < $flow ? '<i class="bi bi-check-lg"></i>' : $n ?></span><span class="lbl"><?= e($s) ?></span></li>
      <?php endforeach; ?>
    </ol>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<main id="content" class="container site-main">
<?= flash_render() ?>
