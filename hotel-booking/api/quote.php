<?php
require dirname(__DIR__) . '/app/bootstrap.php';
BookingService::expirePending();
$d = [
    'room_id'    => (int)get('room_id'),
    'check_in'   => get('check_in'),
    'check_out'  => get('check_out'),
    'guests'     => (int)get('guests', '1'),
    'extra_beds' => (int)get('extra_beds', '0'),
    'breakfast'  => (int)get('breakfast', '0'),
];
$exclude = (int)get('exclude') ?: null;
$isStaff = (bool)Auth::user();
// editing an existing booking: staff or the booking's own guest may ignore that booking's current dates
$excludeId = ($exclude && BookingService::mayExclude($exclude)) ? $exclude : null;
// staff editing a started stay: do not complain about the past check-in date (guests always need a future date)
$future = !$exclude || !$isStaff;
[$errors, $room, $quote] = BookingService::validateStay($d, $excludeId, $future);
json_out([
    'ok'     => !$errors,
    'errors' => $errors,
    'room'   => $room ? ['number' => $room['room_number'], 'category' => $room['category_name'], 'capacity_min' => (int)$room['capacity_min'],
                         'capacity_max' => (int)$room['capacity_max'], 'free_breakfast' => (int)$room['free_breakfast'], 'rate' => (float)$room['rate']] : null,
    'quote'  => $quote,
    'extra_bed_price' => Settings::num('extra_bed_price', 150),
    'breakfast_price' => Settings::num('breakfast_price', 150),
]);
