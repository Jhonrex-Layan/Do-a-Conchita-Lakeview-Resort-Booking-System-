<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Auth::needLogin();
$title = 'Calendar'; $active = 'calendar';
$scripts = ['https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js', asset('js/calendar.js')];
include dirname(__DIR__) . '/views/admin_header.php';
?>
<h1 class="h3 mb-3">Reservation calendar</h1>
<div class="legend mb-2"><span><i style="background:#cf9423"></i>Pending</span><span><i style="background:#3f73ad"></i>Confirmed</span><span><i style="background:#b8323f"></i>Checked in</span><span><i style="background:#8a847d"></i>Maintenance</span></div>
<div class="panel"><div id="calendar" data-mode="all" data-api="<?= e(url('api/calendar.php')) ?>"></div></div>
<?php include dirname(__DIR__) . '/views/admin_footer.php'; ?>
