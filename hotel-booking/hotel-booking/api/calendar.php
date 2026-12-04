<?php
require dirname(__DIR__) . '/app/bootstrap.php';
BookingService::expirePending();
$mode = get('mode', 'room');
$id = (int)get('id');
$start = substr(get('start'), 0, 10);
$end = substr(get('end'), 0, 10);
if (!valid_date($start) || !valid_date($end) || $end <= $start || days_between($start, $end) > 62) json_out([], 200);
$active = BookingService::ACTIVE;
$events = [];

if ($mode === 'all') {
    if (!Auth::user()) json_out(['error' => 'Sign in required'], 401);
    $rows = Database::all("SELECT b.booking_id, b.booking_ref, b.status, b.check_in, b.check_out, r.room_number, g.full_name
                           FROM bookings b JOIN rooms r ON r.room_id = b.room_id JOIN guests g ON g.guest_id = b.guest_id
                           WHERE b.status IN ($active) AND b.check_in < ? AND b.check_out > ? ORDER BY r.room_number", [$end, $start]);
    $colors = ['Pending' => '#cf9423', 'Confirmed' => '#3f73ad', 'Checked-in' => '#b8323f'];
    foreach ($rows as $r) {
        $events[] = ['title' => 'Rm ' . $r['room_number'] . ' · ' . $r['full_name'], 'start' => $r['check_in'], 'end' => $r['check_out'], 'allDay' => true,
                     'color' => $colors[$r['status']] ?? '#555', 'url' => url('admin/booking.php?id=' . $r['booking_id'])];
    }
    $bl = Database::all('SELECT k.start_date, k.end_date, r.room_number FROM room_blocks k JOIN rooms r ON r.room_id = k.room_id WHERE k.start_date < ? AND k.end_date >= ?', [$end, $start]);
    foreach ($bl as $k) {
        $events[] = ['title' => 'Rm ' . $k['room_number'] . ' · maintenance', 'start' => $k['start_date'], 'end' => date('Y-m-d', strtotime($k['end_date'] . ' +1 day')), 'allDay' => true, 'color' => '#8a847d'];
    }
    json_out($events);
}

if ($mode === 'category') {
    $rooms = Database::all('SELECT room_id FROM rooms WHERE category_id = ? AND is_active = 1', [$id]);
    $n = count($rooms);
    $bk = Database::all("SELECT b.room_id, b.check_in, b.check_out FROM bookings b JOIN rooms r ON r.room_id = b.room_id
                         WHERE r.category_id = ? AND b.status IN ($active) AND b.check_in < ? AND b.check_out > ?", [$id, $end, $start]);
    $bl = Database::all('SELECT k.room_id, k.start_date, k.end_date FROM room_blocks k JOIN rooms r ON r.room_id = k.room_id WHERE r.category_id = ? AND k.start_date < ? AND k.end_date >= ?', [$id, $end, $start]);
    for ($t = strtotime($start); $t < strtotime($end); $t += 86400) {
        $day = date('Y-m-d', $t);
        $busy = [];
        foreach ($bk as $b) if ($b['check_in'] <= $day && $b['check_out'] > $day) $busy[$b['room_id']] = true;
        foreach ($bl as $k) if ($k['start_date'] <= $day && $k['end_date'] >= $day) $busy[$k['room_id']] = true;
        $free = max(0, $n - count($busy));
        if ($day < today()) continue;
        $events[] = ['title' => "$free of $n free", 'start' => $day, 'allDay' => true, 'color' => $free > 0 ? '#2f857a' : '#b8323f'];
    }
    json_out($events);
}

// single room: booked / on hold / maintenance. Guests only see dates, never names.
$bk = Database::all("SELECT status, check_in, check_out FROM bookings WHERE room_id = ? AND status IN ($active) AND check_in < ? AND check_out > ?", [$id, $end, $start]);
foreach ($bk as $b) {
    $events[] = ['title' => $b['status'] === 'Pending' ? 'On hold' : 'Booked', 'start' => $b['check_in'], 'end' => $b['check_out'], 'allDay' => true,
                 'color' => $b['status'] === 'Pending' ? '#cf9423' : '#b8323f'];
}
$bl = Database::all('SELECT start_date, end_date FROM room_blocks WHERE room_id = ? AND start_date < ? AND end_date >= ?', [$id, $end, $start]);
foreach ($bl as $k) {
    $events[] = ['title' => 'Maintenance', 'start' => $k['start_date'], 'end' => date('Y-m-d', strtotime($k['end_date'] . ' +1 day')), 'allDay' => true, 'color' => '#8a847d'];
}
json_out($events);
