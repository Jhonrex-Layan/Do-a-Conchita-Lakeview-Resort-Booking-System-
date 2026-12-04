<?php
/** Admin layout header. Expects $user (array), $title, $active. */
$active = $active ?? '';

// grouped menu: [key, label, path, admin-only, icon]
$groups = [
    'Front desk' => [
        ['dashboard', 'Dashboard',    'admin/index.php',        false, 'bi-speedometer2'],
        ['new',       'New booking',  'admin/booking_new.php',  false, 'bi-plus-circle'],
        ['bookings',  'Bookings',     'admin/bookings.php',     false, 'bi-journal-text'],
        ['calendar',  'Calendar',     'admin/calendar.php',     false, 'bi-calendar3'],
        ['rooms',     'Rooms',        'admin/rooms.php',        false, 'bi-door-open'],
    ],
    'Requests & reports' => [
        ['requests',  'Extra bed & breakfast', 'admin/requests.php', false, 'bi-basket'],
        ['reports',   'Reports',      'admin/reports.php',      false, 'bi-bar-chart-line'],
    ],
    'Administration' => [
        ['settings',  'Rates & settings', 'admin/settings.php', true, 'bi-sliders'],
        ['users',     'Staff accounts',   'admin/users.php',    true, 'bi-people'],
        ['activity',  'Activity log',     'admin/activity.php', true, 'bi-clock-history'],
    ],
];
$groupOf = []; $labelOf = [];
foreach ($groups as $g => $its) foreach ($its as $it) { $groupOf[$it[0]] = $g; $labelOf[$it[0]] = $it[1]; }

// small to-do badges so staff see what needs attention without opening each page
$badge = ['bookings' => 0, 'requests' => 0];
try {
    $badge['bookings'] = (int)Database::value("SELECT COUNT(*) FROM bookings WHERE status = 'Pending'");
    $badge['requests'] = (int)Database::value("SELECT COUNT(*) FROM extra_bed_requests WHERE status = 'Pending'");
} catch (Throwable $ex) { /* badges are optional */ }
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title><?= e($title ?? 'Admin') ?> | <?= e(APP_NAME) ?> Admin</title>
  <script>(function(){try{var t=localStorage.getItem('dc-theme');if(t!=='dark'&&t!=='light')t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';var r=document.documentElement;r.setAttribute('data-theme',t);r.setAttribute('data-bs-theme',t);}catch(e){}})();</script>
  <link rel="icon" type="image/png" href="<?= asset('img/favicon.png') ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Geologica:wght@400;500;600;700&family=Fragment+Mono&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="<?= asset('css/app.css') ?>" rel="stylesheet">
</head>
<body class="admin">
<a class="skip-link" href="#content">Skip to main content</a>
<div class="admin-backdrop no-print" id="sideBackdrop"></div>
<div class="admin-shell">
  <nav class="admin-side no-print" id="adminSide" aria-label="Admin">
    <a class="brand-mini" href="<?= url('admin/index.php') ?>">
      <img src="<?= asset('img/logo-64.png') ?>" width="48" height="48" alt="Doña Conchita Hotel logo"><span>Doña Conchita<br><small class="fw-normal opacity-75">Hotel · Admin</small></span>
    </a>
    <?php foreach ($groups as $gname => $items):
        $visible = array_filter($items, fn($it) => !$it[3] || $user['role'] === 'admin');
        if (!$visible) continue; ?>
      <div class="side-label"><?= e($gname) ?></div>
      <?php foreach ($visible as [$key, $label, $path, $adminOnly, $icon]): ?>
        <a class="item <?= $active === $key ? 'active' : '' ?>" <?= $active === $key ? 'aria-current="page"' : '' ?> href="<?= url($path) ?>">
          <i class="bi <?= e($icon) ?>"></i><span><?= e($label) ?></span>
          <?php if (!empty($badge[$key])): ?><b class="count" title="Waiting for action"><?= (int)$badge[$key] ?></b><?php endif; ?>
        </a>
      <?php endforeach; ?>
    <?php endforeach; ?>
    <div class="side-label">Shortcuts</div>
    <a class="item" href="<?= url('index.php') ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i><span>View guest site</span></a>
    <div class="who">
      <div class="d-flex align-items-center gap-2 mb-2">
        <span class="avatar"><?= e(mb_strtoupper(mb_substr($user['full_name'], 0, 1))) ?></span>
        <div class="lh-sm"><?= e($user['full_name']) ?><br><span class="opacity-75"><?= $user['role'] === 'admin' ? 'Administrator' : 'Front desk staff' ?></span></div>
      </div>
      <a class="link-light" href="<?= url('admin/profile.php') ?>"><i class="bi bi-key"></i> Change password</a> ·
      <a class="link-light" href="<?= url('admin/logout.php') ?>"><i class="bi bi-box-arrow-right"></i> Sign out</a>
    </div>
  </nav>
  <div class="admin-main" id="content">
    <div class="admin-bar no-print">
      <button class="btn btn-sm btn-outline-secondary d-lg-none" id="sideToggle" type="button" aria-label="Open menu" aria-controls="adminSide" aria-expanded="false"><i class="bi bi-list fs-5"></i></button>
      <nav aria-label="Breadcrumb" class="d-none d-md-block"><ol class="crumbs m-0">
        <li><a href="<?= url('admin/index.php') ?>">Admin</a></li>
        <?php if (isset($groupOf[$active]) && $active !== 'dashboard'): ?><li><?= e($groupOf[$active]) ?></li><?php endif; ?>
        <li aria-current="page"><?= e($labelOf[$active] ?? ($title ?? '')) ?></li>
      </ol></nav>
      <form class="admin-search ms-auto" method="get" action="<?= url('admin/bookings.php') ?>" role="search">
        <i class="bi bi-search"></i>
        <input class="form-control form-control-sm" type="search" name="q" placeholder="Find a guest, phone, reference or room" aria-label="Search bookings">
      </form>
      <button type="button" class="btn theme-toggle btn-sm" data-theme-toggle aria-label="Switch to dark mode" aria-pressed="false"><i class="bi bi-moon-stars"></i></button>
      <a class="btn btn-sm btn-oxblood" href="<?= url('admin/booking_new.php') ?>"><i class="bi bi-plus-lg"></i> <span class="d-none d-sm-inline">New booking</span></a>
    </div>
<?= flash_render() ?>
