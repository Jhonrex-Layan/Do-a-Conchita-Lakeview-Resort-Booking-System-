<?php
require dirname(__DIR__) . '/app/bootstrap.php';
BookingService::expirePending();
$in = get('check_in');
$out = get('check_out');
if (!valid_date($in) || !valid_date($out) || $out <= $in) json_out(['ok' => false, 'error' => 'Choose valid dates.'], 422);
$exclude = (int)get('exclude') ?: null;
$rooms = BookingService::roomsWithAvailability($in, $out, null, ($exclude && BookingService::mayExclude($exclude)) ? $exclude : null);
json_out(['ok' => true, 'check_in' => $in, 'check_out' => $out, 'rooms' => array_map(fn($r) => [
    'room_id' => (int)$r['room_id'], 'room_number' => $r['room_number'], 'floor' => (int)$r['floor'], 'category' => $r['category_name'],
    'rate' => (float)$r['rate'], 'capacity_min' => (int)$r['capacity_min'], 'capacity_max' => (int)$r['capacity_max'],
    'available' => (bool)$r['available'], 'reason' => $r['reason'],
], $rooms)]);
