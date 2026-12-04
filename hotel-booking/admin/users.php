<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Auth::needAdmin();
$uid = (int)$user['user_id'];
function strong_pw(string $p): bool { return strlen($p) >= 8 && preg_match('/[A-Za-z]/', $p) && preg_match('/\d/', $p); }
if (is_post()) {
    csrf_check();
    $act = post('action');
    if ($act === 'add') {
        $email = strtolower(post('email')); $role = post('role') === 'admin' ? 'admin' : 'staff';
        if (mb_strlen(post('full_name')) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) flash('err', 'Enter a name and a valid email.');
        elseif (!strong_pw((string)($_POST['password'] ?? ''))) flash('err', 'The password needs at least 8 characters with letters and numbers.');
        elseif (Database::value('SELECT 1 FROM users WHERE email = ?', [$email])) flash('err', 'That email already has an account.');
        else {
            $nid = Database::insert('INSERT INTO users (full_name, email, password_hash, role) VALUES (?,?,?,?)', [post('full_name'), $email, password_hash((string)$_POST['password'], PASSWORD_DEFAULT), $role]);
            Log::add($uid, 'user_created', 'user', $nid, "$email ($role)");
            flash('ok', 'Account created.');
        }
    } elseif ($act === 'toggle') {
        $tid = (int)post('user_id');
        if ($tid === $uid) flash('err', 'You cannot disable your own account.');
        else { Database::run('UPDATE users SET is_active = 1 - is_active WHERE user_id = ?', [$tid]); Log::add($uid, 'user_toggled', 'user', $tid); flash('ok', 'Account updated.'); }
    } elseif ($act === 'reset') {
        $tid = (int)post('user_id'); $pw = (string)($_POST['password'] ?? '');
        if (!strong_pw($pw)) flash('err', 'The password needs at least 8 characters with letters and numbers.');
        else { Database::run('UPDATE users SET password_hash = ?, failed_attempts = 0, locked_until = NULL WHERE user_id = ?', [password_hash($pw, PASSWORD_DEFAULT), $tid]); Log::add($uid, 'password_reset', 'user', $tid); flash('ok', 'Password reset.'); }
    }
    redirect('admin/users.php');
}
$users = Database::all('SELECT * FROM users ORDER BY role, full_name');
$title = 'Staff accounts'; $active = 'users';
include dirname(__DIR__) . '/views/admin_header.php';
?>
<h1 class="h3 mb-3">Staff accounts</h1>
<div class="row g-4"><div class="col-lg-8"><section class="panel"><div class="table-wrap"><table class="table align-middle mb-0"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Last sign-in</th><th></th></tr></thead><tbody>
<?php foreach ($users as $u): ?><tr><td><?= e($u['full_name']) ?></td><td><?= e($u['email']) ?></td><td><?= $u['role'] === 'admin' ? 'Administrator' : 'Front desk' ?></td>
<td><?= (int)$u['is_active'] ? '<span class="chip chip-available">Active</span>' : '<span class="chip chip-cancelled">Disabled</span>' ?></td><td class="small"><?= fmt_dt($u['last_login_at']) ?></td>
<td class="text-end"><form method="post" class="d-inline-flex gap-1 flex-wrap justify-content-end"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
  <input class="form-control form-control-sm" style="width:9rem" type="password" name="password" placeholder="New password" aria-label="New password for <?= e($u['full_name']) ?>" autocomplete="new-password">
  <button class="btn btn-sm btn-outline-secondary" name="action" value="reset">Reset</button>
  <?php if ((int)$u['user_id'] !== $uid): ?><button class="btn btn-sm btn-outline-danger" name="action" value="toggle"><?= (int)$u['is_active'] ? 'Disable' : 'Enable' ?></button><?php endif; ?></form></td></tr><?php endforeach; ?>
</tbody></table></div></section></div>
<div class="col-lg-4"><section class="panel"><h2 class="panel-title">Add an account</h2><form method="post" class="d-grid gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="add">
  <input class="form-control" name="full_name" placeholder="Full name" maxlength="100" aria-label="Full name" required>
  <input class="form-control" name="email" type="email" placeholder="Email" maxlength="120" aria-label="Email" required>
  <input class="form-control" name="password" type="password" placeholder="Password (8+ with letters and numbers)" aria-label="Password" autocomplete="new-password" required>
  <select class="form-select" name="role" aria-label="Role"><option value="staff">Front desk staff</option><option value="admin">Administrator</option></select>
  <button class="btn btn-oxblood">Create account</button></form></section></div></div>
<?php include dirname(__DIR__) . '/views/admin_footer.php'; ?>
