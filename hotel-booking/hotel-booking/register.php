<?php
require __DIR__ . '/app/bootstrap.php';
$next = Account::safeNext(get('next', post('next')));
if (Auth::user()) redirect('admin/index.php');
if (Account::user()) redirect($next ?: 'account/index.php');

$errors = [];
if (is_post()) {
    csrf_check();
    $res = Account::register(post('full_name'), post('email'), post('phone'), (string)($_POST['password'] ?? ''), (string)($_POST['confirm'] ?? ''));
    if ($res['ok']) {
        Account::start((int)$res['id']);
        flash('ok', 'Your account is ready. Welcome!');
        redirect($next ?: 'account/index.php');
    }
    $errors = $res['errors'];
}
$authPanelTitle = 'Book faster next time.';
$authPanelText = 'Your details are saved, so booking is quicker and you can see every booking and its status.';
$authTitle = 'Create an account';
$authHeading = 'Create your guest account';
$authSub = 'It takes a minute. Your details are saved so booking is quicker next time.';
include __DIR__ . '/views/auth_top.php';
?>
<?php if ($errors): ?>
  <div class="alert alert-danger py-2" role="alert"><ul class="mb-0 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="next" value="<?= e($next) ?>">
  <label class="form-label" for="full_name">Full name</label>
  <div class="input-icon mb-3"><i class="bi bi-person"></i>
    <input class="form-control" id="full_name" name="full_name" maxlength="100" autocomplete="name" required autofocus value="<?= e(post('full_name')) ?>"></div>
  <label class="form-label" for="email">Email</label>
  <div class="input-icon mb-3"><i class="bi bi-envelope"></i>
    <input class="form-control" id="email" name="email" type="email" maxlength="120" autocomplete="email" required value="<?= e(post('email')) ?>"></div>
  <label class="form-label" for="phone">Active phone number</label>
  <div class="input-icon mb-3"><i class="bi bi-telephone"></i>
    <input class="form-control" id="phone" name="phone" type="tel" maxlength="25" autocomplete="tel" placeholder="09XX XXX XXXX" required value="<?= e(post('phone')) ?>"></div>
  <div class="row g-3 mb-4">
    <div class="col-sm-6"><label class="form-label" for="password">Password</label>
      <div class="input-icon"><i class="bi bi-lock"></i>
        <input class="form-control" id="password" name="password" type="password" autocomplete="new-password" required>
        <button class="pw-toggle" type="button" data-toggle-password="password" aria-label="Show password"><i class="bi bi-eye"></i></button></div></div>
    <div class="col-sm-6"><label class="form-label" for="confirm">Confirm password</label>
      <div class="input-icon"><i class="bi bi-lock-fill"></i>
        <input class="form-control" id="confirm" name="confirm" type="password" autocomplete="new-password" required></div></div>
    <div class="col-12 form-text mt-1">At least <?= (int)($CONFIG['accounts']['min_password_length'] ?? 8) ?> characters, with letters and numbers.</div>
  </div>
  <button class="btn btn-oxblood btn-lg w-100" type="submit">Create account</button>
</form>
<div class="ga-alts"><p>Already have an account? <a href="<?= url('login.php' . ($next ? '?next=' . rawurlencode($next) : '')) ?>">Sign in</a></p></div>
<?php include __DIR__ . '/views/auth_bottom.php'; ?>
