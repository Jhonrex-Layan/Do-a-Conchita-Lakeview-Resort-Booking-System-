<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$me = Account::need('account/profile.php');
$errors = [];
$pwErrors = [];

if (is_post()) {
    csrf_check();
    if (post('action') === 'details') {
        $name = post('full_name'); $phone = post('phone'); $email = strtolower(post('email'));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $errors[] = 'Enter your full name.';
        if (!BookingService::validatePhone($phone)) $errors[] = 'Enter an active phone number (7 to 15 digits).';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) $errors[] = 'Enter a valid email address.';
        elseif (Database::value('SELECT 1 FROM customers WHERE email = ? AND customer_id <> ?', [$email, $me['customer_id']])
             || Database::value('SELECT 1 FROM users WHERE email = ?', [$email])) $errors[] = 'That email is already used by another account.';
        if (!$errors) {
            Database::run('UPDATE customers SET full_name = ?, phone = ?, email = ? WHERE customer_id = ?', [$name, $phone, $email, $me['customer_id']]);
            flash('ok', 'Your details were saved.');
            redirect('account/profile.php');
        }
    } elseif (post('action') === 'password') {
        $row = Database::one('SELECT password_hash FROM customers WHERE customer_id = ?', [$me['customer_id']]);
        $cur = (string)($_POST['current'] ?? ''); $new = (string)($_POST['password'] ?? ''); $conf = (string)($_POST['confirm'] ?? '');
        if (!$row || !password_verify($cur, $row['password_hash'])) $pwErrors[] = 'Your current password is not correct.';
        if ($p = Account::passwordProblem($new)) $pwErrors[] = $p;
        elseif ($new !== $conf) $pwErrors[] = 'The two new passwords do not match.';
        if (!$pwErrors) {
            Database::run('UPDATE customers SET password_hash = ? WHERE customer_id = ?', [password_hash($new, PASSWORD_DEFAULT), $me['customer_id']]);
            session_regenerate_id(true);
            flash('ok', 'Your password was changed.');
            redirect('account/profile.php');
        }
    }
}
$title = 'My details';
$nav = 'account';
$crumbs = [['My bookings', 'account/index.php'], ['My details', null]];
include dirname(__DIR__) . '/views/header.php';
?>
<h1 class="mb-1">My details</h1>
<p class="text-muted">These are filled in for you whenever you book.</p>
<div class="row g-4">
  <div class="col-lg-7">
    <section class="panel">
      <h2 class="panel-title"><i class="bi bi-person-lines-fill"></i> Contact details</h2>
      <?php if ($errors): ?><div class="alert alert-danger py-2"><ul class="mb-0 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
      <form method="post" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="details">
        <div class="row g-3">
          <div class="col-12"><label class="form-label" for="full_name">Full name</label>
            <input class="form-control" id="full_name" name="full_name" maxlength="100" autocomplete="name" required value="<?= e(is_post() && post('action') === 'details' ? post('full_name') : $me['full_name']) ?>"></div>
          <div class="col-md-6"><label class="form-label" for="email">Email</label>
            <input class="form-control" id="email" name="email" type="email" maxlength="120" autocomplete="email" required value="<?= e(is_post() && post('action') === 'details' ? post('email') : $me['email']) ?>"></div>
          <div class="col-md-6"><label class="form-label" for="phone">Active phone number</label>
            <input class="form-control" id="phone" name="phone" type="tel" maxlength="25" autocomplete="tel" required value="<?= e(is_post() && post('action') === 'details' ? post('phone') : $me['phone']) ?>"></div>
        </div>
        <button class="btn btn-oxblood mt-3" type="submit">Save details</button>
      </form>
    </section>
  </div>
  <div class="col-lg-5">
    <section class="panel">
      <h2 class="panel-title"><i class="bi bi-key"></i> Change password</h2>
      <?php if ($pwErrors): ?><div class="alert alert-danger py-2"><ul class="mb-0 ps-3"><?php foreach ($pwErrors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
      <form method="post" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="password">
        <label class="form-label" for="current">Current password</label>
        <input class="form-control mb-3" id="current" name="current" type="password" autocomplete="current-password" required>
        <label class="form-label" for="password">New password</label>
        <input class="form-control mb-3" id="password" name="password" type="password" autocomplete="new-password" required>
        <label class="form-label" for="confirm">Confirm new password</label>
        <input class="form-control mb-1" id="confirm" name="confirm" type="password" autocomplete="new-password" required>
        <div class="form-text mb-3">At least <?= (int)($CONFIG['accounts']['min_password_length'] ?? 8) ?> characters, with letters and numbers.</div>
        <button class="btn btn-outline-oxblood" type="submit">Change password</button>
      </form>
    </section>
    <a class="btn btn-outline-secondary w-100 mt-3" href="<?= url('logout.php') ?>"><i class="bi bi-box-arrow-right"></i> Sign out</a>
  </div>
</div>
<?php include dirname(__DIR__) . '/views/footer.php'; ?>
