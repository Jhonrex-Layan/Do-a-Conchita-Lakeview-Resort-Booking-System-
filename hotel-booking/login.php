<?php
require __DIR__ . '/app/bootstrap.php';
$next = Account::safeNext(get('next', post('next')));
if (Auth::user()) redirect('admin/index.php');
if (Account::user()) redirect($next ?: 'account/index.php');

$error = '';
if (is_post()) {
    csrf_check();
    $email = strtolower(post('email'));
    $pw = (string)($_POST['password'] ?? '');
    // Staff and guests use the same form: staff emails go to the admin area, everyone else to their guest account.
    $isStaff = (bool)Database::value('SELECT 1 FROM users WHERE email = ?', [$email]);
    if ($isStaff) {
        $error = Auth::attempt($email, $pw) ?? '';
        if (!$error) redirect('admin/index.php');
    } else {
        $error = Account::attempt($email, $pw) ?? '';
        if (!$error) redirect($next ?: 'account/index.php');
    }
}
$authTitle = 'Sign in';
$authHeading = 'Welcome back';
$authSub = 'Sign in to see your bookings and book faster.';
$authFooter = 'Hotel staff can also sign in with a staff email above.';
include __DIR__ . '/views/auth_top.php';
?>
<?php if ($next && str_starts_with($next, 'book.php')): ?>
  <div class="alert alert-info py-2">Sign in to continue your booking.</div>
<?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger py-2" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="next" value="<?= e($next) ?>">
  <label class="form-label" for="email">Email</label>
  <div class="input-icon mb-3"><i class="bi bi-envelope"></i>
    <input class="form-control" id="email" name="email" type="email" autocomplete="username" placeholder="mateo.santos@example.com" required autofocus value="<?= e(post('email')) ?>"></div>
  <label class="form-label" for="password">Password</label>
  <div class="input-icon mb-4"><i class="bi bi-lock"></i>
    <input class="form-control" id="password" name="password" type="password" autocomplete="current-password" placeholder="Enter your password" required>
    <button class="pw-toggle" type="button" data-toggle-password="password" aria-label="Show password"><i class="bi bi-eye"></i></button></div>
  <button class="btn btn-oxblood btn-lg w-100" type="submit">Sign in</button>
</form>
<div class="ga-alts">
  <p>New here? <a href="<?= url('register.php' . ($next ? '?next=' . rawurlencode($next) : '')) ?>">Create a guest account</a></p>
  <p class="small">No account? You can still <a href="<?= url('rooms.php') ?>">browse rooms</a> or <a href="<?= url('lookup.php') ?>">find a booking</a> with its HB reference.</p>
</div>
<?php include __DIR__ . '/views/auth_bottom.php'; ?>
