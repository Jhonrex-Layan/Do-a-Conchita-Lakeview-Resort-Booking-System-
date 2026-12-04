<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Auth::needLogin();
if (is_post()) {
    csrf_check();
    $row = Database::one('SELECT password_hash FROM users WHERE user_id = ?', [$user['user_id']]);
    $new = (string)($_POST['new'] ?? '');
    if (!password_verify((string)($_POST['current'] ?? ''), $row['password_hash'])) flash('err', 'Your current password is not correct.');
    elseif (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) flash('err', 'The new password needs at least 8 characters with letters and numbers.');
    elseif ($new !== (string)($_POST['confirm'] ?? '')) flash('err', 'The two new passwords do not match.');
    else {
        Database::run('UPDATE users SET password_hash = ? WHERE user_id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['user_id']]);
        Log::add((int)$user['user_id'], 'password_changed', 'user', (int)$user['user_id'], 'Own password changed');
        flash('ok', 'Password changed.');
    }
    redirect('admin/profile.php');
}
$title = 'Change password'; $active = '';
include dirname(__DIR__) . '/views/admin_header.php';
?>
<h1 class="h3 mb-3">Change password</h1>
<form class="panel" method="post" style="max-width:480px" autocomplete="off">
  <?= csrf_field() ?>
  <label class="form-label" for="current">Current password</label><input class="form-control mb-3" type="password" id="current" name="current" required autocomplete="current-password">
  <label class="form-label" for="new">New password</label><input class="form-control mb-3" type="password" id="new" name="new" required minlength="8" autocomplete="new-password">
  <label class="form-label" for="confirm">Repeat new password</label><input class="form-control mb-3" type="password" id="confirm" name="confirm" required autocomplete="new-password">
  <button class="btn btn-oxblood" type="submit">Save password</button>
</form>
<?php include dirname(__DIR__) . '/views/admin_footer.php'; ?>
