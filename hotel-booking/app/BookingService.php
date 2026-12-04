<?php
declare(strict_types=1);

class BookingService
{
    /** Statuses that hold a room (design rule 2 of the development plan). */
    public const ACTIVE = "'Pending','Confirmed','Checked-in'";

    // ------------------------------------------------------------------ lookups
    public static function room(int $roomId): ?array
    {
        return Database::one('SELECT r.*, c.name AS category_name, c.rate, c.capacity_min, c.capacity_max, c.free_breakfast,
                                     c.has_balcony, c.amenities, COALESCE(NULLIF(r.photo_url, \'\'), c.photo_url) AS photo_url, c.description, c.category_id AS cat_id
                              FROM rooms r JOIN room_categories c ON c.category_id = r.category_id WHERE r.room_id = ?', [$roomId]);
    }

    public static function categoryOfRoom(int $roomId): ?array
    {
        return Database::one('SELECT c.* FROM room_categories c JOIN rooms r ON r.category_id = c.category_id WHERE r.room_id = ?', [$roomId]);
    }

    public static function booking(int $id): ?array
    {
        return Database::one(self::bookingSelect() . ' WHERE b.booking_id = ?', [$id]);
    }

    public static function bookingByRef(string $ref): ?array
    {
        return Database::one(self::bookingSelect() . ' WHERE b.booking_ref = ?', [strtoupper(trim($ref))]);
    }

    private static function bookingSelect(): string
    {
        return 'SELECT b.*, g.full_name, g.phone, g.email, r.room_number, r.floor, c.category_id, c.name AS category_name,
                       c.rate AS base_rate, c.capacity_min, c.capacity_max, c.free_breakfast,
                       d.id_doc_id, d.verification AS id_status, d.verified_at AS id_verified_at, d.remarks AS id_remarks,
                       eb.quantity AS bed_qty, eb.status AS bed_status, eb.request_id AS bed_request_id,
                       bf.persons AS bf_persons, bf.extra_persons AS bf_extra, bf.free_allowance AS bf_free
                FROM bookings b
                JOIN guests g ON g.guest_id = b.guest_id
                JOIN rooms r ON r.room_id = b.room_id
                JOIN room_categories c ON c.category_id = r.category_id
                LEFT JOIN guest_ids d ON d.booking_id = b.booking_id
                LEFT JOIN extra_bed_requests eb ON eb.booking_id = b.booking_id
                LEFT JOIN breakfast_requests bf ON bf.booking_id = b.booking_id';
    }

    // ------------------------------------------------------------------ availability
    /** Releases Pending Verification bookings that were not verified in time. */
    public static function expirePending(): int
    {
        $h = (int)Settings::get('pending_hold_hours', '48');
        if ($h <= 0) return 0;
        $rows = Database::all("SELECT booking_id FROM bookings WHERE status = 'Pending' AND created_at < DATE_SUB(NOW(), INTERVAL ? HOUR)", [$h]);
        foreach ($rows as $r) {
            Database::run("UPDATE bookings SET status = 'Cancelled' WHERE booking_id = ? AND status = 'Pending'", [$r['booking_id']]);
            self::history((int)$r['booking_id'], 'Pending', 'Cancelled', null, "Expired: not verified within {$h} hours");
        }
        return count($rows);
    }

    /** True when the room is active, has no overlapping active booking and no maintenance block. */
    public static function isRoomFree(int $roomId, string $in, string $out, ?int $excludeBookingId = null): bool
    {
        $active = Database::value('SELECT is_active FROM rooms WHERE room_id = ?', [$roomId]);
        if (!$active) return false;
        $sql = 'SELECT COUNT(*) FROM bookings WHERE room_id = ? AND status IN (' . self::ACTIVE . ') AND check_in < ? AND check_out > ?';
        $p = [$roomId, $out, $in];
        if ($excludeBookingId) { $sql .= ' AND booking_id <> ?'; $p[] = $excludeBookingId; }
        if ((int)Database::value($sql, $p) > 0) return false;
        $blocks = (int)Database::value('SELECT COUNT(*) FROM room_blocks WHERE room_id = ? AND start_date < ? AND end_date >= ?', [$roomId, $out, $in]);
        return $blocks === 0;
    }

    /** All 12 rooms (optionally one category) with availability for the chosen dates. */
    public static function roomsWithAvailability(?string $in, ?string $out, ?int $categoryId = null, ?int $excludeBookingId = null): array
    {
        $hasDates = $in && $out && valid_date($in) && valid_date($out) && $out > $in;
        $sel = 'SELECT r.room_id, r.room_number, r.floor, r.is_active, r.notes, c.category_id, c.name AS category_name, c.rate,
                       c.capacity_min, c.capacity_max, c.free_breakfast, c.has_balcony, c.amenities, COALESCE(NULLIF(r.photo_url, \'\'), c.photo_url) AS photo_url, c.description';
        $params = [];
        if ($hasDates) {
            $sel .= ", (SELECT COUNT(*) FROM bookings b WHERE b.room_id = r.room_id AND b.status IN (" . self::ACTIVE . ") AND b.check_in < ? AND b.check_out > ?" . ($excludeBookingId ? ' AND b.booking_id <> ?' : '') . ") AS booked_cnt,
                       (SELECT COUNT(*) FROM room_blocks k WHERE k.room_id = r.room_id AND k.start_date < ? AND k.end_date >= ?) AS block_cnt";
            array_push($params, $out, $in);
            if ($excludeBookingId) $params[] = $excludeBookingId;
            array_push($params, $out, $in);
        }
        $sql = $sel . ' FROM rooms r JOIN room_categories c ON c.category_id = r.category_id';
        if ($categoryId) { $sql .= ' WHERE c.category_id = ?'; $params[] = $categoryId; }
        $sql .= ' ORDER BY r.floor, CAST(r.room_number AS UNSIGNED)';
        $rows = Database::all($sql, $params);
        foreach ($rows as &$r) {
            $r['available'] = false;
            $r['reason'] = '';
            if (!(int)$r['is_active'])                       $r['reason'] = 'Not in service';
            elseif ($hasDates && (int)$r['block_cnt'] > 0)   $r['reason'] = 'Under maintenance';
            elseif ($hasDates && (int)$r['booked_cnt'] > 0)  $r['reason'] = 'Booked for these dates';
            elseif ($hasDates)                               $r['available'] = true;
        }
        return $rows;
    }

    /** Room status for one day: Available, Pending Verification, Reserved, Occupied, Under Maintenance. */
    public static function roomStatuses(?string $date = null): array
    {
        $date = $date ?: today();
        $rooms = Database::all('SELECT r.room_id, r.room_number, r.floor, r.is_active, c.name AS category_name, c.rate, c.capacity_max
                                FROM rooms r JOIN room_categories c ON c.category_id = r.category_id
                                ORDER BY r.floor, CAST(r.room_number AS UNSIGNED)');
        $blocks = Database::all('SELECT room_id, reason FROM room_blocks WHERE start_date <= ? AND end_date >= ?', [$date, $date]);
        $blocked = [];
        foreach ($blocks as $b) $blocked[(int)$b['room_id']] = $b['reason'];

        $bk = Database::all("SELECT b.booking_id, b.booking_ref, b.room_id, b.status, b.check_in, b.check_out, g.full_name, g.phone
                             FROM bookings b JOIN guests g ON g.guest_id = b.guest_id
                             WHERE (b.status = 'Checked-in' AND b.check_in <= ?)
                                OR (b.status IN ('Pending','Confirmed') AND b.check_in <= ? AND b.check_out > ?)", [$date, $date, $date]);
        $byRoom = [];
        foreach ($bk as $b) {
            $rid = (int)$b['room_id'];
            $rank = ['Checked-in' => 3, 'Confirmed' => 2, 'Pending' => 1][$b['status']];
            if (!isset($byRoom[$rid]) || $rank > $byRoom[$rid]['rank']) $byRoom[$rid] = $b + ['rank' => $rank];
        }
        $out = [];
        foreach ($rooms as $r) {
            $rid = (int)$r['room_id'];
            $status = 'Available';
            $b = $byRoom[$rid] ?? null;
            if (!(int)$r['is_active'] || isset($blocked[$rid])) $status = 'Under Maintenance';
            elseif ($b) $status = ['Checked-in' => 'Occupied', 'Confirmed' => 'Reserved', 'Pending' => 'Pending Verification'][$b['status']];
            $r['status'] = $status;
            $r['booking'] = $status === 'Under Maintenance' ? null : $b;
            $r['block_reason'] = $blocked[$rid] ?? null;
            $out[$rid] = $r;
        }
        return $out;
    }

    // ------------------------------------------------------------------ creating a booking
    private static function newReference(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        for ($try = 0; $try < 20; $try++) {
            $suffix = '';
            for ($i = 0; $i < 4; $i++) $suffix .= $chars[random_int(0, strlen($chars) - 1)];
            $ref = 'HB-' . date('Ymd') . '-' . $suffix;
            if (!Database::value('SELECT 1 FROM bookings WHERE booking_ref = ?', [$ref])) return $ref;
        }
        throw new RuntimeException('Could not generate a booking reference.');
    }

    public static function validatePhone(string $p): bool
    {
        $digits = preg_replace('/\D/', '', $p);
        return (bool)preg_match('/^\+?[0-9][0-9\s\-().]{5,24}$/', $p) && strlen($digits) >= 7 && strlen($digits) <= 15;
    }

    /**
     * Server-side validation shared by guest booking, staff booking and admin edits.
     * @return array{0:string[],1:?array,2:?array} [errors, room, quote]
     */
    public static function validateStay(array $d, ?int $excludeBookingId = null, bool $checkDatesFuture = true): array
    {
        $errors = [];
        $room = self::room((int)($d['room_id'] ?? 0));
        if (!$room) { return [['Choose a room.'], null, null]; }
        $in = (string)($d['check_in'] ?? '');
        $out = (string)($d['check_out'] ?? '');
        if (!valid_date($in) || !valid_date($out)) {
            $errors[] = 'Choose valid check-in and check-out dates.';
        } else {
            if ($checkDatesFuture && $in < today()) $errors[] = 'Check-in cannot be in the past.';
            $maxAdv = (int)Settings::get('max_advance_days', '365');
            if ($in > date('Y-m-d', strtotime("+{$maxAdv} day"))) $errors[] = "Bookings can be made up to {$maxAdv} days ahead.";
        }
        $quote = Pricing::quote($room, $in, $out, (int)($d['guests'] ?? 0), (int)($d['extra_beds'] ?? 0), (int)($d['breakfast'] ?? 0),
                                (float)($d['other_charges'] ?? 0));
        foreach ($quote['errors'] as $er) if (!in_array($er, $errors, true)) $errors[] = $er;
        if (!$errors && !self::isRoomFree((int)$room['room_id'], $in, $out, $excludeBookingId)) {
            $errors[] = 'Room ' . $room['room_number'] . ' is not available for those dates. Pick other dates or another room.';
        }
        return [$errors, $room, $quote];
    }

    /**
     * Creates a booking request (status Pending = "Pending Verification").
     * The overlap check and the insert run in ONE transaction with a lock on the room row,
     * so two people cannot take the same room for overlapping dates (FR-09, FR-10, NFR-05).
     */
    public static function create(array $d, ?array $idFile, ?int $userId, string $source = 'online'): array
    {
        self::expirePending();
        $errors = [];
        $name = trim((string)($d['full_name'] ?? ''));
        $phone = trim((string)($d['phone'] ?? ''));
        $email = trim((string)($d['email'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $errors[] = 'Enter the guest\'s full name.';
        if (!self::validatePhone($phone)) $errors[] = 'Enter an active phone number (7 to 15 digits).';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'The email address is not valid.';
        $up = Upload::check($idFile);
        if (!$up['ok']) $errors[] = $up['error'];

        [$stayErrors, $room, $quote] = self::validateStay($d);
        $errors = array_merge($errors, $stayErrors);
        if ($errors) return ['ok' => false, 'errors' => $errors];

        $pdo = Database::pdo();
        $stored = null;
        try {
            $pdo->beginTransaction();
            // lock this room's row: concurrent bookings for the same room queue up here
            Database::one('SELECT room_id FROM rooms WHERE room_id = ? FOR UPDATE', [$room['room_id']]);
            if (!self::isRoomFree((int)$room['room_id'], $d['check_in'], $d['check_out'])) {
                $pdo->rollBack();
                return ['ok' => false, 'errors' => ['Sorry, room ' . $room['room_number'] . ' was just taken for those dates. Please choose other dates or another room.']];
            }
            $guestId = Database::value('SELECT guest_id FROM guests WHERE phone = ? AND LOWER(full_name) = LOWER(?) ORDER BY guest_id LIMIT 1', [$phone, $name]);
            if ($guestId) {
                $guestId = (int)$guestId;
                if ($email !== '') Database::run('UPDATE guests SET email = ? WHERE guest_id = ?', [$email, $guestId]);
            } else {
                $guestId = Database::insert('INSERT INTO guests (full_name, phone, email) VALUES (?,?,?)', [$name, $phone, $email !== '' ? $email : null]);
            }
            $ref = self::newReference();
            $bookingId = Database::insert(
                'INSERT INTO bookings (booking_ref, guest_id, room_id, check_in, check_out, nights, num_guests, status, payment_status, source,
                                       special_requests, room_charge, extra_bed_charge, breakfast_charge, other_charges, tax_amount, total_amount, created_by)
                 VALUES (?,?,?,?,?,?,?,\'Pending\',\'Unpaid\',?,?,?,?,?,0,?,?,?)',
                [$ref, $guestId, $room['room_id'], $d['check_in'], $d['check_out'], $quote['nights'], (int)$d['guests'], $source,
                 trim((string)($d['special_requests'] ?? '')) ?: null, $quote['room_charge'], $quote['extra_bed_charge'],
                 $quote['breakfast_charge'], $quote['tax_amount'], $quote['total'], $userId]);

            if (!empty($d['customer_id'])) {
                Database::run('UPDATE bookings SET customer_id = ? WHERE booking_id = ?', [(int)$d['customer_id'], $bookingId]);
            }

            $beds = (int)($d['extra_beds'] ?? 0);
            if ($beds > 0) {
                $unit = Settings::num('extra_bed_price', 150);
                $approved = $userId !== null; // staff-entered bookings are approved by the staff member
                Database::insert('INSERT INTO extra_bed_requests (booking_id, quantity, unit_price, amount, status, reviewed_by, reviewed_at) VALUES (?,?,?,?,?,?,?)',
                    [$bookingId, $beds, $unit, $quote['extra_bed_charge'], $approved ? 'Approved' : 'Pending', $approved ? $userId : null, $approved ? nowdt() : null]);
            }
            $bf = (int)($d['breakfast'] ?? 0);
            if ($bf > 0) {
                Database::insert('INSERT INTO breakfast_requests (booking_id, persons, free_allowance, extra_persons, nights, unit_price, amount) VALUES (?,?,?,?,?,?,?)',
                    [$bookingId, $bf, $quote['breakfast_free'], $quote['breakfast_extra_persons'], $quote['nights'],
                     Settings::num('breakfast_price', 150), $quote['breakfast_charge']]);
            }
            $stored = Upload::store($idFile, $up['ext']);
            Database::insert('INSERT INTO guest_ids (guest_id, booking_id, stored_name, original_name, mime_type, file_size) VALUES (?,?,?,?,?,?)',
                [$guestId, $bookingId, $stored, mb_substr((string)$idFile['name'], 0, 255), $up['mime'], (int)$idFile['size']]);
            self::history($bookingId, null, 'Pending', $userId, $source === 'online' ? 'Booking request submitted by guest' : 'Booking entered by staff (' . $source . ')');
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($stored) Upload::delete($stored);
            error_log('Booking failed: ' . $ex->getMessage());
            return ['ok' => false, 'errors' => ['Something went wrong while saving the booking. Nothing was saved. Please try again.']];
        }

        Log::add($userId, 'booking_created', 'booking', $bookingId, "$ref room {$room['room_number']} {$d['check_in']} to {$d['check_out']} ($source)");
        $mailBody = "Hello $name,\n\nWe received your booking request at " . APP_NAME . ".\n\nBooking reference: $ref\nRoom: {$room['room_number']} ({$room['category_name']})\n"
            . "Check-in: " . fmt_date($d['check_in']) . "\nCheck-out: " . fmt_date($d['check_out']) . "\nTotal: " . money($quote['total'])
            . "\n\nYour booking is PENDING VERIFICATION. It is not a confirmed reservation until our staff verifies your ID and approves it. "
            . "Keep your reference number to check the status online.\n";
        Mailer::send($email ?: null, 'Booking request ' . $ref, $mailBody);

        return ['ok' => true, 'errors' => [], 'booking_id' => $bookingId, 'ref' => $ref];
    }

    // ------------------------------------------------------------------ editing
    /** Staff edit: guest details, stay dates, room, guests, extras. Overlap check excludes the booking itself. */
    public static function update(int $id, array $d, int $userId): array
    {
        $b = self::booking($id);
        if (!$b) return ['ok' => false, 'errors' => ['Booking not found.']];
        if (in_array($b['status'], ['Cancelled', 'Rejected', 'Checked-out', 'No-show'], true)) {
            return ['ok' => false, 'errors' => ['This booking is closed and can no longer be edited.']];
        }
        $name = trim((string)($d['full_name'] ?? ''));
        $phone = trim((string)($d['phone'] ?? ''));
        $email = trim((string)($d['email'] ?? ''));
        $errors = [];
        if (mb_strlen($name) < 2) $errors[] = 'Enter the guest\'s full name.';
        if (!self::validatePhone($phone)) $errors[] = 'Enter an active phone number (7 to 15 digits).';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'The email address is not valid.';

        $locked = $b['status'] === 'Checked-in'; // stay already started: room and check-in stay fixed
        if ($locked) { $d['room_id'] = $b['room_id']; $d['check_in'] = $b['check_in']; }
        $d['other_charges'] = (float)Database::value('SELECT COALESCE(SUM(amount),0) FROM booking_charges WHERE booking_id = ?', [$id]);
        [$stayErrors, $room, $quote] = self::validateStay($d, $id, !$locked && ($d['check_in'] ?? '') !== $b['check_in']);
        $errors = array_merge($errors, $stayErrors);
        if ($errors) return ['ok' => false, 'errors' => $errors];

        $pdo = Database::pdo();
        try {
            $pdo->beginTransaction();
            Database::one('SELECT room_id FROM rooms WHERE room_id = ? FOR UPDATE', [$room['room_id']]);
            if (!self::isRoomFree((int)$room['room_id'], $d['check_in'], $d['check_out'], $id)) {
                $pdo->rollBack();
                return ['ok' => false, 'errors' => ['That room is no longer free for those dates.']];
            }
            Database::run('UPDATE guests SET full_name = ?, phone = ?, email = ? WHERE guest_id = ?', [$name, $phone, $email !== '' ? $email : null, $b['guest_id']]);
            Database::run('UPDATE bookings SET room_id = ?, check_in = ?, check_out = ?, nights = ?, num_guests = ?, special_requests = ? WHERE booking_id = ?',
                [$room['room_id'], $d['check_in'], $d['check_out'], $quote['nights'], (int)$d['guests'], trim((string)($d['special_requests'] ?? '')) ?: null, $id]);

            $beds = (int)($d['extra_beds'] ?? 0);
            $existing = Database::one('SELECT * FROM extra_bed_requests WHERE booking_id = ?', [$id]);
            if ($beds > 0) {
                if ($existing) Database::run("UPDATE extra_bed_requests SET quantity = ?, unit_price = ?, status = 'Approved', reviewed_by = ?, reviewed_at = NOW() WHERE booking_id = ?",
                    [$beds, Settings::num('extra_bed_price', 150), $userId, $id]);
                else Database::insert("INSERT INTO extra_bed_requests (booking_id, quantity, unit_price, amount, status, reviewed_by, reviewed_at) VALUES (?,?,?,0,'Approved',?,NOW())",
                    [$id, $beds, Settings::num('extra_bed_price', 150), $userId]);
            } elseif ($existing) {
                Database::run('DELETE FROM extra_bed_requests WHERE booking_id = ?', [$id]);
            }
            self::saveBreakfast($id, (int)($d['breakfast'] ?? 0), (int)$room['free_breakfast'], (int)$quote['nights']);
            self::recalculate($id);
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Booking update failed: ' . $ex->getMessage());
            return ['ok' => false, 'errors' => ['The booking could not be saved. Nothing was changed.']];
        }
        Log::add($userId, 'booking_edited', 'booking', $id, "{$b['booking_ref']} edited");
        return ['ok' => true, 'errors' => []];
    }

    private static function saveBreakfast(int $id, int $persons, int $free, int $nights): void
    {
        if ($persons > 0) {
            $ex = Database::value('SELECT request_id FROM breakfast_requests WHERE booking_id = ?', [$id]);
            if ($ex) Database::run('UPDATE breakfast_requests SET persons = ?, free_allowance = ?, nights = ? WHERE booking_id = ?', [$persons, $free, $nights, $id]);
            else Database::insert('INSERT INTO breakfast_requests (booking_id, persons, free_allowance, extra_persons, nights, unit_price, amount) VALUES (?,?,?,0,?,?,0)',
                [$id, $persons, $free, $nights, Settings::num('breakfast_price', 150)]);
        } else {
            Database::run('DELETE FROM breakfast_requests WHERE booking_id = ?', [$id]);
        }
    }

    /** Re-computes every charge of a booking from its parts and refreshes the payment status. */
    public static function recalculate(int $id): void
    {
        $b = self::booking($id);
        if (!$b) return;
        $beds = ($b['bed_qty'] !== null && $b['bed_status'] !== 'Rejected') ? (int)$b['bed_qty'] : 0;
        $bfPersons = (int)($b['bf_persons'] ?? 0);
        $other = (float)Database::value('SELECT COALESCE(SUM(amount),0) FROM booking_charges WHERE booking_id = ?', [$id]);
        $cat = Database::one('SELECT * FROM room_categories WHERE category_id = ?', [$b['category_id']]);
        $q = Pricing::quote($cat, $b['check_in'], $b['check_out'], (int)$b['num_guests'], $beds, min($bfPersons, (int)$b['num_guests']), $other);
        Database::run('UPDATE bookings SET nights = ?, room_charge = ?, extra_bed_charge = ?, breakfast_charge = ?, other_charges = ?, tax_amount = ?, total_amount = ? WHERE booking_id = ?',
            [$q['nights'], $q['room_charge'], $q['extra_bed_charge'], $q['breakfast_charge'], $q['other_charges'], $q['tax_amount'], $q['total'], $id]);
        if ($b['bed_qty'] !== null) {
            Database::run('UPDATE extra_bed_requests SET amount = ?, unit_price = ? WHERE booking_id = ?',
                [$b['bed_status'] === 'Rejected' ? 0 : $q['extra_bed_charge'], Settings::num('extra_bed_price', 150), $id]);
        }
        if ($b['bf_persons'] !== null) {
            Database::run('UPDATE breakfast_requests SET extra_persons = ?, nights = ?, amount = ?, free_allowance = ? WHERE booking_id = ?',
                [$q['breakfast_extra_persons'], $q['nights'], $q['breakfast_charge'], $q['breakfast_free'], $id]);
        }
        self::refreshPayment($id);
    }

    public static function refreshPayment(int $id): void
    {
        $paid = (float)Database::value('SELECT COALESCE(SUM(amount),0) FROM payments WHERE booking_id = ?', [$id]);
        $total = (float)Database::value('SELECT total_amount FROM bookings WHERE booking_id = ?', [$id]);
        Database::run('UPDATE bookings SET amount_paid = ?, payment_status = ? WHERE booking_id = ?', [$paid, Pricing::paymentStatus($total, $paid), $id]);
    }

    // ------------------------------------------------------------------ status workflow
    public const TRANSITIONS = [
        'Pending'    => ['Confirmed', 'Rejected', 'Cancelled'],
        'Confirmed'  => ['Checked-in', 'Cancelled', 'No-show'],
        'Checked-in' => ['Checked-out'],
    ];

    public static function history(int $bookingId, ?string $old, string $new, ?int $userId, ?string $note = null): void
    {
        Database::insert('INSERT INTO booking_status_history (booking_id, old_status, new_status, changed_by, note) VALUES (?,?,?,?,?)',
            [$bookingId, $old, $new, $userId, $note ? mb_substr($note, 0, 255) : null]);
    }

    /** Confirm / reject / cancel / no-show. Check-in and check-out have their own methods. */
    public static function changeStatus(int $id, string $to, ?int $userId, string $note = ''): array
    {
        $b = self::booking($id);
        if (!$b) return ['ok' => false, 'msg' => 'Booking not found.'];
        $from = $b['status'];
        if (!in_array($to, self::TRANSITIONS[$from] ?? [], true) || in_array($to, ['Checked-in', 'Checked-out'], true)) {
            return ['ok' => false, 'msg' => 'A booking that is ' . status_label($from) . ' cannot be changed to ' . status_label($to) . '.'];
        }
        if ($to === 'Confirmed') {
            if ($b['id_status'] !== 'Verified') return ['ok' => false, 'msg' => 'Verify the guest\'s ID before confirming this booking.'];
            self::expirePending();
            if (!self::isRoomFree((int)$b['room_id'], $b['check_in'], $b['check_out'], $id)) {
                return ['ok' => false, 'msg' => 'The room is no longer free for these dates (maintenance block added).'];
            }
        }
        if ($to === 'No-show' && $b['check_in'] > today()) return ['ok' => false, 'msg' => 'A booking can only be marked No-show on or after its check-in date.'];
        Database::run('UPDATE bookings SET status = ? WHERE booking_id = ?', [$to, $id]);
        self::history($id, $from, $to, $userId, $note ?: null);
        Log::add($userId, 'booking_' . strtolower($to), 'booking', $id, $b['booking_ref'] . ($note ? ': ' . $note : ''));
        if ($to === 'Confirmed') {
            Mailer::send($b['email'], 'Booking confirmed ' . $b['booking_ref'],
                "Hello {$b['full_name']},\n\nYour reservation {$b['booking_ref']} is CONFIRMED: room {$b['room_number']} ({$b['category_name']}), " .
                fmt_date($b['check_in']) . ' to ' . fmt_date($b['check_out']) . ".\nTotal: " . money($b['total_amount']) . "\nPlease bring the same valid ID you uploaded.\n");
        } elseif ($to === 'Rejected') {
            Mailer::send($b['email'], 'Booking not approved ' . $b['booking_ref'], "Hello {$b['full_name']},\n\nWe could not approve booking {$b['booking_ref']}." . ($note ? "\nReason: $note" : '') . "\n");
        }
        return ['ok' => true, 'msg' => 'Booking is now ' . status_label($to) . '.'];
    }

    public static function verifyId(int $bookingId, string $result, int $userId, string $remarks = ''): array
    {
        if (!in_array($result, ['Verified', 'Rejected'], true)) return ['ok' => false, 'msg' => 'Invalid choice.'];
        $b = self::booking($bookingId);
        if (!$b || !$b['id_doc_id']) return ['ok' => false, 'msg' => 'No ID on file for this booking.'];
        // once an ID has been checked the decision is final (a rejected ID is replaced when the guest sends a new picture)
        $already = 'This ID was already checked (' . $b['id_status'] . ') and cannot be marked again.';
        if ($b['id_status'] !== 'Pending') return ['ok' => false, 'msg' => $already];
        // the WHERE clause also stops a double click or two staff members from saving twice
        $n = Database::run("UPDATE guest_ids SET verification = ?, verified_by = ?, verified_at = NOW(), remarks = ? WHERE id_doc_id = ? AND verification = 'Pending'",
            [$result, $userId, $remarks !== '' ? mb_substr($remarks, 0, 255) : null, $b['id_doc_id']]);
        if ($n < 1) return ['ok' => false, 'msg' => $already];
        Log::add($userId, 'id_' . strtolower($result), 'booking', $bookingId, $b['booking_ref']);
        return ['ok' => true, 'msg' => 'ID marked ' . $result . '.'];
    }

    public static function checkIn(int $id, int $userId, bool $idChecked, string $refTyped): array
    {
        $b = self::booking($id);
        if (!$b) return ['ok' => false, 'msg' => 'Booking not found.'];
        if ($b['status'] !== 'Confirmed') return ['ok' => false, 'msg' => 'Only a Confirmed reservation can be checked in.'];
        if (strtoupper(trim($refTyped)) !== $b['booking_ref']) return ['ok' => false, 'msg' => 'The booking reference you typed does not match.'];
        if (!$idChecked) return ['ok' => false, 'msg' => 'Tick the box to confirm you checked the guest\'s identity.'];
        if ($b['id_status'] !== 'Verified') return ['ok' => false, 'msg' => 'The guest\'s ID has not been verified.'];
        if ($b['check_in'] > today()) return ['ok' => false, 'msg' => 'Check-in is on ' . fmt_date($b['check_in']) . '. The guest cannot check in before that date.'];
        if ($b['check_out'] <= today()) return ['ok' => false, 'msg' => 'The stay dates have already passed. Edit the booking dates first.'];
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::insert('INSERT INTO stay_records (booking_id, checked_in_at, checked_in_by, id_checked) VALUES (?,?,?,1)', [$id, nowdt(), $userId]);
            Database::run("UPDATE bookings SET status = 'Checked-in' WHERE booking_id = ?", [$id]);
            self::history($id, 'Confirmed', 'Checked-in', $userId, 'Guest checked in');
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => 'Check-in could not be saved.'];
        }
        Log::add($userId, 'check_in', 'booking', $id, $b['booking_ref'] . ' room ' . $b['room_number']);
        return ['ok' => true, 'msg' => 'Checked in. Room ' . $b['room_number'] . ' is now Occupied.'];
    }

    public static function checkOut(int $id, int $userId, bool $allowBalance): array
    {
        $b = self::booking($id);
        if (!$b) return ['ok' => false, 'msg' => 'Booking not found.'];
        if ($b['status'] !== 'Checked-in') return ['ok' => false, 'msg' => 'Only a checked-in guest can be checked out.'];
        $balance = round((float)$b['total_amount'] - (float)$b['amount_paid'], 2);
        if ($balance > 0.004 && !$allowBalance) {
            return ['ok' => false, 'msg' => 'There is an unpaid balance of ' . money($balance) . '. Record the payment first, or tick the box to check out with a balance.'];
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::run('UPDATE stay_records SET checked_out_at = ?, checked_out_by = ? WHERE booking_id = ?', [nowdt(), $userId, $id]);
            Database::run("UPDATE bookings SET status = 'Checked-out' WHERE booking_id = ?", [$id]);
            self::history($id, 'Checked-in', 'Checked-out', $userId, 'Guest checked out' . ($balance > 0.004 ? ' with balance ' . money($balance) : ''));
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => 'Check-out could not be saved.'];
        }
        Log::add($userId, 'check_out', 'booking', $id, $b['booking_ref'] . ' room ' . $b['room_number']);
        return ['ok' => true, 'msg' => 'Checked out. Room ' . $b['room_number'] . ' is Available again.'];
    }

    // ------------------------------------------------------------------ extras, charges, payments
    public static function reviewExtraBed(int $bookingId, string $decision, int $userId): array
    {
        if (!in_array($decision, ['Approved', 'Rejected'], true)) return ['ok' => false, 'msg' => 'Invalid choice.'];
        $b = self::booking($bookingId);
        if (!$b || $b['bed_qty'] === null) return ['ok' => false, 'msg' => 'No extra bed request found.'];
        if ($b['bed_status'] === 'Approved' && $decision === 'Rejected') return ['ok' => false, 'msg' => 'This extra bed request is already approved and cannot be rejected.'];
        Database::run('UPDATE extra_bed_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE booking_id = ?', [$decision, $userId, $bookingId]);
        self::recalculate($bookingId);
        Log::add($userId, 'extra_bed_' . strtolower($decision), 'booking', $bookingId, $b['booking_ref']);
        $note = $decision === 'Rejected' && (int)$b['num_guests'] > (int)$b['capacity_min']
            ? ' The guest count is above the room\'s base capacity, so edit the booking guest count if needed.' : '';
        return ['ok' => true, 'msg' => 'Extra bed request ' . strtolower($decision) . '.' . $note];
    }

    public static function setBreakfast(int $bookingId, int $persons, int $userId): array
    {
        $b = self::booking($bookingId);
        if (!$b) return ['ok' => false, 'msg' => 'Booking not found.'];
        if ($persons < 0 || $persons > (int)$b['capacity_max']) return ['ok' => false, 'msg' => 'Breakfast count must be between 0 and ' . (int)$b['capacity_max'] . ' for this room.'];
        if (in_array($b['status'], ['Cancelled', 'Rejected', 'Checked-out', 'No-show'], true)) return ['ok' => false, 'msg' => 'This booking is closed.'];
        self::saveBreakfast($bookingId, $persons, (int)$b['free_breakfast'], (int)$b['nights']);
        self::recalculate($bookingId);
        Log::add($userId, 'breakfast_updated', 'booking', $bookingId, $b['booking_ref'] . ": $persons person(s)");
        return ['ok' => true, 'msg' => 'Breakfast request updated.'];
    }

    public static function addCharge(int $bookingId, string $desc, float $amount, int $userId): array
    {
        $b = self::booking($bookingId);
        if (!$b) return ['ok' => false, 'msg' => 'Booking not found.'];
        if (!in_array($b['status'], ['Pending', 'Confirmed', 'Checked-in'], true)) return ['ok' => false, 'msg' => 'Charges can only be added before check-out.'];
        if ($desc === '' || mb_strlen($desc) > 150) return ['ok' => false, 'msg' => 'Describe the charge (up to 150 characters).'];
        if ($amount <= 0 || $amount > 1000000) return ['ok' => false, 'msg' => 'Enter an amount greater than zero.'];
        Database::insert('INSERT INTO booking_charges (booking_id, description, amount, added_by) VALUES (?,?,?,?)', [$bookingId, $desc, round($amount, 2), $userId]);
        self::recalculate($bookingId);
        Log::add($userId, 'charge_added', 'booking', $bookingId, $b['booking_ref'] . ": $desc " . money($amount));
        return ['ok' => true, 'msg' => 'Charge added.'];
    }

    public static function deleteCharge(int $bookingId, int $chargeId, int $userId): array
    {
        $b = self::booking($bookingId);
        if (!$b || !in_array($b['status'], ['Pending', 'Confirmed', 'Checked-in'], true)) return ['ok' => false, 'msg' => 'Charges can only be removed before check-out.'];
        Database::run('DELETE FROM booking_charges WHERE charge_id = ? AND booking_id = ?', [$chargeId, $bookingId]);
        self::recalculate($bookingId);
        Log::add($userId, 'charge_removed', 'booking', $bookingId, $b['booking_ref']);
        return ['ok' => true, 'msg' => 'Charge removed.'];
    }

    public static function addPayment(int $bookingId, float $amount, string $method, string $refNo, string $note, int $userId): array
    {
        $b = self::booking($bookingId);
        if (!$b) return ['ok' => false, 'msg' => 'Booking not found.'];
        if (in_array($b['status'], ['Cancelled', 'Rejected', 'No-show'], true)) return ['ok' => false, 'msg' => 'Payments cannot be recorded on a ' . status_label($b['status']) . ' booking.'];
        if (!in_array($method, ['Cash', 'GCash', 'Bank Transfer', 'Card', 'Other'], true)) return ['ok' => false, 'msg' => 'Choose a payment method.'];
        $amount = round($amount, 2);
        $balance = round((float)$b['total_amount'] - (float)$b['amount_paid'], 2);
        if ($amount <= 0) return ['ok' => false, 'msg' => 'Enter an amount greater than zero.'];
        if ($amount > $balance + 0.004) return ['ok' => false, 'msg' => 'The amount is more than the remaining balance of ' . money($balance) . '.'];
        $pid = Database::insert('INSERT INTO payments (booking_id, amount, method, reference_no, note, received_by) VALUES (?,?,?,?,?,?)',
            [$bookingId, $amount, $method, $refNo !== '' ? mb_substr($refNo, 0, 60) : null, $note !== '' ? mb_substr($note, 0, 255) : null, $userId]);
        self::refreshPayment($bookingId);
        Log::add($userId, 'payment_recorded', 'booking', $bookingId, $b['booking_ref'] . ' ' . money($amount) . " ($method)");
        return ['ok' => true, 'msg' => 'Payment of ' . money($amount) . ' recorded.', 'payment_id' => $pid];
    }

    // ------------------------------------------------------------------ maintenance
    public static function addBlock(int $roomId, string $from, string $to, string $reason, int $userId): array
    {
        if (!valid_date($from) || !valid_date($to) || $to < $from) return ['ok' => false, 'msg' => 'Choose a valid maintenance period (the end date cannot be before the start).'];
        $room = self::room($roomId);
        if (!$room) return ['ok' => false, 'msg' => 'Room not found.'];
        $conf = Database::all('SELECT booking_ref, check_in, check_out FROM bookings WHERE room_id = ? AND status IN (' . self::ACTIVE . ')
                               AND check_in <= ? AND check_out > ?', [$roomId, $to, $from]);
        if ($conf) {
            $list = implode(', ', array_map(fn($c) => $c['booking_ref'] . ' (' . fmt_date($c['check_in']) . ' to ' . fmt_date($c['check_out']) . ')', $conf));
            return ['ok' => false, 'msg' => 'Room ' . $room['room_number'] . ' has bookings in that period: ' . $list . '. Move or cancel them first.'];
        }
        Database::insert('INSERT INTO room_blocks (room_id, start_date, end_date, reason, created_by) VALUES (?,?,?,?,?)',
            [$roomId, $from, $to, $reason !== '' ? mb_substr($reason, 0, 255) : null, $userId]);
        Log::add($userId, 'maintenance_added', 'room', $roomId, "Room {$room['room_number']} $from to $to " . $reason);
        return ['ok' => true, 'msg' => 'Room ' . $room['room_number'] . ' is Under Maintenance from ' . fmt_date($from) . ' to ' . fmt_date($to) . '.'];
    }

    // ------------------------------------------------------------------ search for the admin list
    public static function search(array $f, int $limit = 200): array
    {
        $w = ['1=1'];
        $p = [];
        if (($q = trim((string)($f['q'] ?? ''))) !== '') {
            $w[] = '(g.full_name LIKE ? OR g.phone LIKE ? OR b.booking_ref LIKE ? OR r.room_number = ?)';
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
            array_push($p, $like, $like, $like, $q);
        }
        if (!empty($f['status']))   { $w[] = 'b.status = ?'; $p[] = $f['status']; }
        if (!empty($f['category'])) { $w[] = 'c.category_id = ?'; $p[] = (int)$f['category']; }
        if (!empty($f['floor']))    { $w[] = 'r.floor = ?'; $p[] = (int)$f['floor']; }
        if (!empty($f['from']) && valid_date($f['from'])) { $w[] = 'b.check_out > ?'; $p[] = $f['from']; }
        if (!empty($f['to']) && valid_date($f['to']))     { $w[] = 'b.check_in <= ?'; $p[] = $f['to']; }
        $sql = 'SELECT b.*, g.full_name, g.phone, r.room_number, r.floor, c.name AS category_name, d.verification AS id_status
                FROM bookings b JOIN guests g ON g.guest_id = b.guest_id JOIN rooms r ON r.room_id = b.room_id
                JOIN room_categories c ON c.category_id = r.category_id LEFT JOIN guest_ids d ON d.booking_id = b.booking_id
                WHERE ' . implode(' AND ', $w) . ' ORDER BY b.created_at DESC, b.booking_id DESC LIMIT ' . (int)$limit;
        return Database::all($sql, $p);
    }

    // ------------------------------------------------------------------ guest self-service
    // ------------------------------------------------------------------ guest self-service: access
    /** True when the signed-in guest owns the booking, or the guest already proved ownership on "Find my booking". */
    public static function guestCanAccess(array $b): bool
    {
        $cid = Account::id();
        if ($cid && (int)($b['customer_id'] ?? 0) === $cid) return true;
        return !empty($_SESSION['guest_ok'][$b['booking_ref']]);
    }

    /** Whether the quote/availability APIs may ignore this booking's own dates (staff or the booking's guest). */
    public static function mayExclude(int $bookingId): bool
    {
        if (Auth::user()) return true;
        $b = self::booking($bookingId);
        return $b !== null && self::guestCanAccess($b);
    }

    /** Guests can change or cancel online until the day of check-in. */
    public static function guestEditable(array $b): bool
    {
        return in_array($b['status'], ['Pending', 'Confirmed'], true) && $b['check_in'] > today();
    }

    // ------------------------------------------------------------------ guest self-service: cancel with a reason
    public const CANCEL_REASONS = [
        'plans'       => 'My plans changed',
        'dates'       => 'I can no longer travel on these dates',
        'other_place' => 'I found another place to stay',
        'emergency'   => 'Family or health emergency',
        'mistake'     => 'I booked by mistake or chose the wrong dates',
        'budget'      => 'Payment or budget problem',
        'other'       => 'Other (please explain)',
    ];
    public const CANCEL_TEXT_MAX = 150;

    /** Null when the explanation is acceptable. A blank text is only acceptable when $required is false. */
    public static function cancelReasonProblem(string $text, bool $required): ?string
    {
        $t = trim((string)preg_replace('/\s+/u', ' ', $text));
        if ($t === '') return $required ? 'Please explain why you are cancelling.' : null;
        if (mb_strlen($t) > self::CANCEL_TEXT_MAX) return 'Keep the explanation under ' . self::CANCEL_TEXT_MAX . ' characters.';
        $letters = (string)preg_replace('/[^\p{L}]/u', '', $t);
        $distinct = count(array_unique(mb_str_split(mb_strtolower($letters))));
        $words = count(array_filter(explode(' ', $t), fn($w) => mb_strlen($w) > 1));
        if (mb_strlen($letters) < 8 || $words < 2 || $distinct < 5) {
            return 'Please write a real reason in a short sentence (for example: "My flight was cancelled").';
        }
        return null;
    }

    public static function guestCancel(array $b, string $code, string $text): array
    {
        if (!self::guestEditable($b)) return ['ok' => false, 'msg' => 'This booking can no longer be cancelled online. Please call the resort.'];
        if (!isset(self::CANCEL_REASONS[$code])) return ['ok' => false, 'msg' => 'Choose a reason for cancelling.'];
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));
        if ($p = self::cancelReasonProblem($text, $code === 'other')) return ['ok' => false, 'msg' => $p];
        $reason = self::CANCEL_REASONS[$code] . ($text !== '' ? ': ' . $text : '');
        $r = self::changeStatus((int)$b['booking_id'], 'Cancelled', null, 'Cancelled by guest. Reason: ' . $reason);
        if ($r['ok']) {
            Database::run('UPDATE bookings SET cancel_reason = ? WHERE booking_id = ?', [mb_substr($reason, 0, 255), (int)$b['booking_id']]);
            return ['ok' => true, 'msg' => 'Your booking was cancelled.'];
        }
        return $r;
    }

    // ------------------------------------------------------------------ guest self-service: change dates and room
    /** The guest changes dates, room, guests and extras of a Pending/Confirmed booking before check-in. */
    public static function guestChangeStay(int $id, array $d): array
    {
        $b = self::booking($id);
        if (!$b) return ['ok' => false, 'errors' => ['Booking not found.']];
        if (!self::guestEditable($b)) return ['ok' => false, 'errors' => ['This booking can no longer be changed online. Please call the resort.']];

        $curBeds = ($b['bed_qty'] !== null && $b['bed_status'] !== 'Rejected') ? (int)$b['bed_qty'] : 0;
        $curBf = (int)($b['bf_persons'] ?? 0);
        $new = [
            'room_id' => (int)($d['room_id'] ?? 0), 'check_in' => (string)($d['check_in'] ?? ''), 'check_out' => (string)($d['check_out'] ?? ''),
            'guests' => (int)($d['guests'] ?? 0), 'extra_beds' => (int)($d['extra_beds'] ?? 0), 'breakfast' => (int)($d['breakfast'] ?? 0),
        ];
        if ($new['room_id'] === (int)$b['room_id'] && $new['check_in'] === $b['check_in'] && $new['check_out'] === $b['check_out']
            && $new['guests'] === (int)$b['num_guests'] && $new['extra_beds'] === $curBeds && $new['breakfast'] === $curBf) {
            return ['ok' => false, 'errors' => ['You have not changed anything yet.']];
        }
        $new['other_charges'] = (float)Database::value('SELECT COALESCE(SUM(amount),0) FROM booking_charges WHERE booking_id = ?', [$id]);
        [$errors, $room, $quote] = self::validateStay($new, $id, true);
        if ($errors) return ['ok' => false, 'errors' => $errors];

        $pdo = Database::pdo();
        try {
            $pdo->beginTransaction();
            Database::one('SELECT room_id FROM rooms WHERE room_id = ? FOR UPDATE', [$room['room_id']]);
            if (!self::isRoomFree((int)$room['room_id'], $new['check_in'], $new['check_out'], $id)) {
                $pdo->rollBack();
                return ['ok' => false, 'errors' => ['Sorry, room ' . $room['room_number'] . ' was just taken for those dates. Nothing was changed.']];
            }
            Database::run('UPDATE bookings SET room_id = ?, check_in = ?, check_out = ?, nights = ?, num_guests = ? WHERE booking_id = ?',
                [$room['room_id'], $new['check_in'], $new['check_out'], $quote['nights'], $new['guests'], $id]);

            // extra beds: any change goes back to staff for approval, like a new request
            $beds = $new['extra_beds'];
            $existing = Database::one('SELECT * FROM extra_bed_requests WHERE booking_id = ?', [$id]);
            $unit = Settings::num('extra_bed_price', 150);
            if ($beds > 0) {
                if (!$existing) {
                    Database::insert("INSERT INTO extra_bed_requests (booking_id, quantity, unit_price, amount, status) VALUES (?,?,?,0,'Pending')", [$id, $beds, $unit]);
                } elseif ((int)$existing['quantity'] !== $beds || $existing['status'] === 'Rejected') {
                    Database::run("UPDATE extra_bed_requests SET quantity = ?, unit_price = ?, status = 'Pending', reviewed_by = NULL, reviewed_at = NULL WHERE booking_id = ?", [$beds, $unit, $id]);
                }
            } elseif ($existing && $existing['status'] !== 'Rejected') {
                Database::run('DELETE FROM extra_bed_requests WHERE booking_id = ?', [$id]);
            }
            self::saveBreakfast($id, $new['breakfast'], (int)$room['free_breakfast'], (int)$quote['nights']);
            self::recalculate($id);

            $changes = [];
            if ($new['room_id'] !== (int)$b['room_id']) $changes[] = 'room ' . $b['room_number'] . ' to ' . $room['room_number'];
            if ($new['check_in'] !== $b['check_in'] || $new['check_out'] !== $b['check_out']) {
                $changes[] = 'dates ' . fmt_date($b['check_in']) . ' - ' . fmt_date($b['check_out']) . ' to ' . fmt_date($new['check_in']) . ' - ' . fmt_date($new['check_out']);
            }
            if ($new['guests'] !== (int)$b['num_guests']) $changes[] = 'guests ' . $b['num_guests'] . ' to ' . $new['guests'];
            if ($new['extra_beds'] !== $curBeds) $changes[] = 'extra beds ' . $curBeds . ' to ' . $beds;
            if ($new['breakfast'] !== $curBf) $changes[] = 'breakfast ' . $curBf . ' to ' . $new['breakfast'];
            self::history($id, $b['status'], $b['status'], null, 'Changed by guest: ' . implode('; ', $changes));
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Guest booking change failed: ' . $ex->getMessage());
            return ['ok' => false, 'errors' => ['The change could not be saved. Nothing was changed. Please try again.']];
        }
        Log::add(null, 'booking_changed_by_guest', 'booking', $id, $b['booking_ref'] . ': ' . implode('; ', $changes));
        $a = self::booking($id);
        Mailer::send($a['email'], 'Booking updated ' . $a['booking_ref'],
            "Hello {$a['full_name']},\n\nYour booking {$a['booking_ref']} was updated.\nRoom: {$a['room_number']} ({$a['category_name']})\n"
            . 'Check-in: ' . fmt_date($a['check_in']) . "\nCheck-out: " . fmt_date($a['check_out']) . "\nNew total: " . money($a['total_amount']) . "\n"
            . ($a['status'] === 'Pending' ? "\nIt is still pending ID verification.\n" : '')
            . ($curBeds !== $new['extra_beds'] && $beds > 0 ? "\nYour extra bed request is waiting for staff approval.\n" : ''));
        return ['ok' => true, 'errors' => []];
    }

    // ------------------------------------------------------------------ guest self-service: send / re-send the ID
    /** Replaces the ID picture. Allowed until staff verifies it; a rejected ID goes back to "Pending" for review. */
    public static function guestSendId(array $b, ?array $file): array
    {
        if (!in_array($b['status'], ['Pending', 'Confirmed'], true)) return ['ok' => false, 'msg' => 'An ID can only be sent for an active booking.'];
        if ($b['id_status'] === 'Verified') return ['ok' => false, 'msg' => 'Your ID is already verified. Nothing more to send.'];
        $up = Upload::check($file);
        if (!$up['ok']) return ['ok' => false, 'msg' => $up['error']];

        $id = (int)$b['booking_id'];
        $oldStored = null;
        $stored = null;
        $pdo = Database::pdo();
        try {
            $pdo->beginTransaction();
            $stored = Upload::store($file, $up['ext']);
            $orig = mb_substr((string)$file['name'], 0, 255);
            if ($b['id_doc_id']) {
                $oldStored = (string)Database::value('SELECT stored_name FROM guest_ids WHERE id_doc_id = ?', [$b['id_doc_id']]);
                $n = Database::run("UPDATE guest_ids SET stored_name = ?, original_name = ?, mime_type = ?, file_size = ?, verification = 'Pending',
                                    verified_by = NULL, verified_at = NULL, remarks = NULL, uploaded_at = NOW()
                                    WHERE id_doc_id = ? AND verification <> 'Verified'", [$stored, $orig, $up['mime'], (int)$file['size'], $b['id_doc_id']]);
                if ($n < 1) throw new RuntimeException('ID was verified in the meantime.');
            } else {
                Database::insert('INSERT INTO guest_ids (guest_id, booking_id, stored_name, original_name, mime_type, file_size) VALUES (?,?,?,?,?,?)',
                    [$b['guest_id'], $id, $stored, $orig, $up['mime'], (int)$file['size']]);
            }
            self::history($id, $b['status'], $b['status'], null, 'Guest sent an ID picture');
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($stored) Upload::delete($stored);
            error_log('Guest ID upload failed: ' . $ex->getMessage());
            return ['ok' => false, 'msg' => 'The ID could not be saved. Please try again.'];
        }
        if ($oldStored) Upload::delete($oldStored);
        Log::add(null, 'id_sent_by_guest', 'booking', $id, $b['booking_ref']);
        return ['ok' => true, 'msg' => 'Your ID picture was sent. Our staff will check it shortly.'];
    }

    public static function lookup(string $ref, string $contact): ?array
    {
        $b = self::bookingByRef($ref);
        if (!$b) return null;
        $contact = trim($contact);
        if ($contact === '') return null;
        $digits = preg_replace('/\D/', '', $contact);
        $okEmail = $b['email'] && strcasecmp($b['email'], $contact) === 0;
        $okPhone = $digits !== '' && strlen($digits) >= 7 && preg_replace('/\D/', '', $b['phone']) === $digits;
        return ($okEmail || $okPhone) ? $b : null;
    }
}
