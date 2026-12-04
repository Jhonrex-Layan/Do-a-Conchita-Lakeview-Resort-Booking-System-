<?php
require dirname(__DIR__) . '/app/bootstrap.php';
if (Auth::user()) redirect('admin/index.php');
$error = '';
if (is_post()) {
    csrf_check();
    $error = Auth::attempt(strtolower(post('email')), (string)($_POST['password'] ?? '')) ?? '';
    if (!$error) redirect('admin/index.php');
}
$authTitle = 'Staff sign in';
?><!doctype html>
<html lang="en"><head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#30312e">
  <meta name="robots" content="noindex,nofollow">
  <title><?= e($authTitle) ?> | <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/png" href="<?= asset('img/favicon.png') ?>">
  <link href="https://fonts.googleapis.com/css2?family=Geologica:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="<?= asset('css/app.css') ?>" rel="stylesheet">
</head>
<body class="staff-login">
<main class="sl-wrap" id="content">

  <div class="sl-brand">
    <img class="sl-crest" src="<?= asset('img/logo-160.png') ?>" width="64" height="64" alt="Doña Conchita Hotel crest">
    <span class="sl-badge"><span class="material-symbols-outlined" aria-hidden="true">shield_person</span><span>Staff portal</span></span>
    <h1>Staff sign in</h1>
    <p><?= e(APP_NAME) ?> booking administration</p>
  </div>

  <div class="sl-card">
    <?php if ($error): ?><div class="alert alert-danger py-2 mb-0" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?= flash_render() ?>
    <form method="post" novalidate class="sl-form">
      <?= csrf_field() ?>
      <label class="sl-field" for="email">
        <span class="sl-label">Staff email</span>
        <span class="sl-input">
          <span class="material-symbols-outlined sl-ico" aria-hidden="true">badge</span>
          <input id="email" name="email" type="email" autocomplete="username" placeholder="elena.cruz@donaconchita.ph" required autofocus value="<?= e(post('email')) ?>">
        </span>
      </label>
      <label class="sl-field" for="password">
        <span class="sl-label">Password</span>
        <span class="sl-input">
          <span class="material-symbols-outlined sl-ico" aria-hidden="true">lock</span>
          <input id="password" name="password" type="password" autocomplete="current-password" placeholder="Enter staff password" required style="padding-right:2.75rem">
          <button class="sl-eye" type="button" data-toggle-password="password" aria-label="Show password"><span class="material-symbols-outlined" aria-hidden="true">visibility</span></button>
        </span>
      </label>
      <button class="sl-submit" type="submit">Sign in to admin</button>
    </form>
    <div class="sl-alt">
      <span>Booking as a guest?</span>
      <a href="<?= url('login.php') ?>">Guest sign in</a>
    </div>
  </div>

  <div class="sl-return">
    <a href="<?= url('index.php') ?>"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span><span>Return to guest site</span></a>
  </div>

</main>
<script>
document.querySelectorAll('[data-toggle-password]').forEach(function (b) {
  b.addEventListener('click', function () {
    var i = document.getElementById(b.dataset.togglePassword); if (!i) return;
    var show = i.type === 'password'; i.type = show ? 'text' : 'password';
    b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    b.firstElementChild.textContent = show ? 'visibility_off' : 'visibility';
  });
});
</script>
</body></html>
