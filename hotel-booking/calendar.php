<?php
require __DIR__ . '/app/bootstrap.php';
$rooms = Database::all('SELECT r.room_id, r.room_number, r.floor, c.name FROM rooms r JOIN room_categories c ON c.category_id = r.category_id ORDER BY r.floor, CAST(r.room_number AS UNSIGNED)');
$cats = Database::all('SELECT category_id, name FROM room_categories ORDER BY rate');
$title = 'Availability calendar';
$nav = 'calendar';
$scripts = ['https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js', asset('js/calendar.js')];
include __DIR__ . '/views/header.php';
?>
<h1 class="mb-1">Availability calendar</h1>
<p class="text-muted">See booked, on-hold and free dates for one room, or how many rooms of a type are free each day.</p>
<div class="panel mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-md-5">
      <label class="form-label" for="view">Show</label>
      <select id="view" class="form-select">
        <optgroup label="By room type (rooms left per day)">
          <?php foreach ($cats as $c): ?><option value="category:<?= (int)$c['category_id'] ?>">All <?= e($c['name']) ?> rooms</option><?php endforeach; ?>
        </optgroup>
        <optgroup label="One room">
          <?php foreach ($rooms as $r): ?><option value="room:<?= (int)$r['room_id'] ?>">Room <?= e($r['room_number']) ?> · <?= e($r['name']) ?> · <?= e(ordinal_floor((int)$r['floor'])) ?></option><?php endforeach; ?>
        </optgroup>
      </select>
    </div>
    <div class="col-md-7 legend pt-2">
      <span><i style="background:#2f857a"></i>Free</span><span><i style="background:#cf9423"></i>On hold (pending)</span>
      <span><i style="background:#b8323f"></i>Booked / full</span><span><i style="background:#8a847d"></i>Maintenance</span>
    </div>
  </div>
</div>
<div class="panel"><div id="calendar" data-api="<?= e(url('api/calendar.php')) ?>" data-book="<?= e(url('book.php')) ?>"></div></div>
<?php include __DIR__ . '/views/footer.php'; ?>
