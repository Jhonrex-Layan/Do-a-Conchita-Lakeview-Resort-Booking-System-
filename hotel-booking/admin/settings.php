<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Auth::needAdmin();
$uid = (int)$user['user_id'];
if (is_post()) {
    csrf_check();
    $act = post('action');
    if ($act === 'settings') {
        $bed = (float)post('extra_bed_price'); $bf = (float)post('breakfast_price');
        $tax = (float)post('tax_rate'); $svc = (float)post('service_charge'); $hold = (int)post('pending_hold_hours');
        $mode = post('extra_bed_mode') === 'per_night' ? 'per_night' : 'per_stay';
        if ($bed < 0 || $bf < 0 || $tax < 0 || $tax > 50 || $svc < 0 || $svc > 50 || $hold < 0 || $hold > 720) {
            flash('err', 'Check the values: prices cannot be negative, tax and service charge are 0–50%, hold time is 0–720 hours.');
        } else {
            foreach (['extra_bed_price' => $bed, 'breakfast_price' => $bf, 'tax_rate' => $tax, 'service_charge' => $svc, 'pending_hold_hours' => $hold] as $k => $val) Settings::set($k, (string)$val);
            Settings::set('extra_bed_mode', $mode);
            Settings::set('hotel_phone', mb_substr(post('hotel_phone'), 0, 40));
            Settings::set('hotel_address', mb_substr(post('hotel_address'), 0, 200));
            Log::add($uid, 'settings_changed', 'settings', null, "bed=$bed breakfast=$bf mode=$mode tax=$tax service=$svc hold=$hold");
            flash('ok', 'Settings saved. New prices apply to new and edited bookings.');
        }
    } elseif ($act === 'category_rate') {
        $cid = (int)post('category_id'); $rate = (float)post('rate');
        if (post('confirm') !== '1') flash('err', 'Tick the box to confirm you want to change the room price.');
        elseif ($rate <= 0 || $rate > 1000000) flash('err', 'Enter a valid price.');
        else {
            Database::run('UPDATE room_categories SET rate = ? WHERE category_id = ?', [$rate, $cid]);
            Log::add($uid, 'room_price_changed', 'category', $cid, 'New base rate ' . money($rate));
            flash('ok', 'Room price updated. Existing bookings keep their saved totals until they are edited.');
        }
    } elseif ($act === 'add_rate') {
        $type = post('rate_type'); $cid = (int)post('category_id'); $amt = (float)post('rate_amount');
        $s = post('start_date'); $e = post('end_date');
        if (!in_array($type, ['weekend', 'seasonal'], true) || $amt <= 0 || post('rate_name') === '') flash('err', 'Enter a name, type and price.');
        elseif ($type === 'seasonal' && (!valid_date($s) || !valid_date($e) || $e < $s)) flash('err', 'A seasonal rate needs a valid start and end date.');
        else {
            Database::insert('INSERT INTO rates (category_id, rate_name, rate_type, start_date, end_date, rate_amount) VALUES (?,?,?,?,?,?)',
                [$cid, mb_substr(post('rate_name'), 0, 50), $type, $type === 'seasonal' ? $s : null, $type === 'seasonal' ? $e : null, $amt]);
            Log::add($uid, 'rate_rule_added', 'category', $cid, post('rate_name'));
            flash('ok', 'Rate rule added.');
        }
    } elseif ($act === 'del_rate') {
        Database::run('DELETE FROM rates WHERE rate_id = ?', [(int)post('rate_id')]);
        flash('ok', 'Rate rule removed.');
    }
    redirect('admin/settings.php');
}
$cats = Database::all('SELECT * FROM room_categories ORDER BY rate');
$rules = Database::all('SELECT r.*, c.name FROM rates r JOIN room_categories c ON c.category_id = r.category_id ORDER BY r.rate_type, r.start_date');
$S = Settings::all();
$title = 'Rates & settings'; $active = 'settings';
include dirname(__DIR__) . '/views/admin_header.php';
?>
<h1 class="h3 mb-3">Rates and settings</h1>
<div class="row g-4">
<div class="col-lg-6"><section class="panel"><h2 class="panel-title">Charges and policy</h2>
<form method="post" class="row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="settings">
  <div class="col-6"><label class="form-label" for="a">Extra bed price (₱)</label><input class="form-control" id="a" name="extra_bed_price" type="number" step="0.01" min="0" value="<?= e($S['extra_bed_price'] ?? '150') ?>"></div>
  <div class="col-6"><label class="form-label" for="b">Extra bed is charged</label><select class="form-select" id="b" name="extra_bed_mode">
    <option value="per_stay" <?= ($S['extra_bed_mode'] ?? '') === 'per_stay' ? 'selected' : '' ?>>Once per stay</option><option value="per_night" <?= ($S['extra_bed_mode'] ?? '') === 'per_night' ? 'selected' : '' ?>>Per night</option></select></div>
  <div class="col-6"><label class="form-label" for="c">Extra breakfast per person per day (₱)</label><input class="form-control" id="c" name="breakfast_price" type="number" step="0.01" min="0" value="<?= e($S['breakfast_price'] ?? '150') ?>"></div>
  <div class="col-6"><label class="form-label" for="d">Pending hold (hours, 0 = never expire)</label><input class="form-control" id="d" name="pending_hold_hours" type="number" min="0" max="720" value="<?= e($S['pending_hold_hours'] ?? '48') ?>"></div>
  <div class="col-6"><label class="form-label" for="e">Tax (%)</label><input class="form-control" id="e" name="tax_rate" type="number" step="0.01" min="0" max="50" value="<?= e($S['tax_rate'] ?? '0') ?>"></div>
  <div class="col-6"><label class="form-label" for="f">Service charge (%)</label><input class="form-control" id="f" name="service_charge" type="number" step="0.01" min="0" max="50" value="<?= e($S['service_charge'] ?? '0') ?>"></div>
  <div class="col-6"><label class="form-label" for="g">Phone shown on documents</label><input class="form-control" id="g" name="hotel_phone" maxlength="40" value="<?= e($S['hotel_phone'] ?? '') ?>"></div>
  <div class="col-6"><label class="form-label" for="h">Address shown on documents</label><input class="form-control" id="h" name="hotel_address" maxlength="200" value="<?= e($S['hotel_address'] ?? '') ?>"></div>
  <div class="col-12"><button class="btn btn-oxblood" type="submit">Save settings</button></div>
</form></section></div>
<div class="col-lg-6"><section class="panel"><h2 class="panel-title">Room prices</h2>
  <p class="small text-muted">Prices follow the hotel's rate list. Changing one asks for confirmation so it cannot happen by accident.</p>
  <?php foreach ($cats as $c): ?><form method="post" class="row g-2 align-items-center mb-2"><?= csrf_field() ?><input type="hidden" name="action" value="category_rate"><input type="hidden" name="category_id" value="<?= (int)$c['category_id'] ?>">
    <div class="col-4 fw-semibold"><?= e($c['name']) ?></div><div class="col-4"><input class="form-control form-control-sm" name="rate" type="number" step="0.01" min="1" value="<?= e($c['rate']) ?>" aria-label="<?= e($c['name']) ?> price"></div>
    <div class="col-4 d-flex gap-2 align-items-center"><div class="form-check m-0"><input class="form-check-input" type="checkbox" name="confirm" value="1" id="cf<?= (int)$c['category_id'] ?>"><label class="form-check-label small" for="cf<?= (int)$c['category_id'] ?>">Confirm</label></div>
    <button class="btn btn-sm btn-outline-oxblood">Save</button></div></form><?php endforeach; ?>
</section></div>
<div class="col-12"><section class="panel"><h2 class="panel-title">Weekend and seasonal rates <span class="small text-muted fw-normal">(optional, replace the base price for those nights)</span></h2>
  <?php if ($rules): ?><div class="table-wrap"><table class="table table-sm align-middle"><thead><tr><th>Name</th><th>Room type</th><th>Applies</th><th class="text-end">Price</th><th></th></tr></thead><tbody>
  <?php foreach ($rules as $r): ?><tr><td><?= e($r['rate_name']) ?></td><td><?= e($r['name']) ?></td><td><?= $r['rate_type'] === 'weekend' ? 'Friday and Saturday nights' : fmt_date($r['start_date']) . ' → ' . fmt_date($r['end_date']) ?></td><td class="text-end"><?= money($r['rate_amount']) ?></td>
    <td class="text-end"><form method="post" data-confirm="Remove this rate rule?"><?= csrf_field() ?><input type="hidden" name="action" value="del_rate"><input type="hidden" name="rate_id" value="<?= (int)$r['rate_id'] ?>"><button class="btn btn-sm btn-outline-danger">Remove</button></form></td></tr><?php endforeach; ?>
  </tbody></table></div><?php else: ?><p class="text-muted">No special rates. Every night uses the base price.</p><?php endif; ?>
  <form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="action" value="add_rate">
    <div class="col-md-2"><input class="form-control form-control-sm" name="rate_name" placeholder="Name" maxlength="50" aria-label="Rate name" required></div>
    <div class="col-md-2"><select class="form-select form-select-sm" name="category_id" aria-label="Room type"><?php foreach ($cats as $c): ?><option value="<?= (int)$c['category_id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><select class="form-select form-select-sm" name="rate_type" aria-label="Rule type"><option value="weekend">Weekend</option><option value="seasonal">Seasonal</option></select></div>
    <div class="col-6 col-md-2"><input class="form-control form-control-sm" type="date" name="start_date" aria-label="Season start"></div>
    <div class="col-6 col-md-2"><input class="form-control form-control-sm" type="date" name="end_date" aria-label="Season end"></div>
    <div class="col-6 col-md-1"><input class="form-control form-control-sm" type="number" step="0.01" min="1" name="rate_amount" placeholder="₱" aria-label="Price" required></div>
    <div class="col-6 col-md-1 d-grid"><button class="btn btn-sm btn-oxblood">Add</button></div>
  </form></section></div>
</div>
<?php include dirname(__DIR__) . '/views/admin_footer.php'; ?>
