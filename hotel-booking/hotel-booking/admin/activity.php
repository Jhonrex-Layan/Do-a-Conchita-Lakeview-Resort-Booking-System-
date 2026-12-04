<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Auth::needAdmin();
$q = get('q');
$w = ''; $p = [];
if ($q !== '') { $w = 'WHERE a.action LIKE ? OR a.details LIKE ? OR u.full_name LIKE ?'; $like = '%' . $q . '%'; $p = [$like, $like, $like]; }
$logs = Database::all("SELECT a.*, u.full_name FROM activity_logs a LEFT JOIN users u ON u.user_id = a.user_id $w ORDER BY a.log_id DESC LIMIT 300", $p);
$title = 'Activity log'; $active = 'activity';
include dirname(__DIR__) . '/views/admin_header.php';
?>
<h1 class="h3 mb-3">Activity log</h1>
<form class="panel mb-3" method="get"><div class="row g-2"><div class="col-md-6"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search action, details or staff name" aria-label="Search"></div><div class="col-md-3"><button class="btn btn-oxblood">Search</button></div></div></form>
<section class="panel"><div class="table-wrap"><table class="table table-sm mb-0"><thead><tr><th>When</th><th>Who</th><th>Action</th><th>Details</th><th>IP</th></tr></thead><tbody>
<?php foreach ($logs as $a): ?><tr><td class="text-nowrap"><?= fmt_dt($a['created_at']) ?></td><td><?= e($a['full_name'] ?: 'Guest / system') ?></td><td><?= e(str_replace('_', ' ', $a['action'])) ?></td><td><?= e($a['details']) ?></td><td class="small text-muted"><?= e($a['ip_address']) ?></td></tr><?php endforeach; ?>
<?php if (!$logs): ?><tr><td colspan="5" class="text-center text-muted py-3">Nothing logged yet.</td></tr><?php endif; ?></tbody></table></div></section>
<?php include dirname(__DIR__) . '/views/admin_footer.php'; ?>
