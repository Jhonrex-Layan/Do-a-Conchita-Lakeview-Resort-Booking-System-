<?php
declare(strict_types=1);

/**
 * Price rule (from the project papers):
 *   Total = (Room rate x nights) + Extra bed charges + Additional breakfast charges (+ other charges, tax, service charge)
 * Breakfast included in the room package is never charged.
 */
class Pricing
{
    /** Nightly rate for a date: seasonal rule > weekend rule (Fri/Sat night) > category rate. */
    public static function nightlyRate(array $category, string $date, array $rules): float
    {
        $base = (float)$category['rate'];
        $dow = (int)date('N', strtotime($date)); // 5 = Fri, 6 = Sat
        $weekend = null;
        foreach ($rules as $r) {
            if ((int)$r['category_id'] !== (int)$category['category_id']) continue;
            if ($r['rate_type'] === 'seasonal' && $r['start_date'] && $r['end_date']
                && $date >= $r['start_date'] && $date <= $r['end_date']) {
                return (float)$r['rate_amount'];
            }
            if ($r['rate_type'] === 'weekend' && ($dow === 5 || $dow === 6)) {
                $weekend = (float)$r['rate_amount'];
            }
        }
        return $weekend ?? $base;
    }

    /**
     * @return array{ok:bool, errors:string[], nights:int, room_charge:float, extra_bed_charge:float,
     *   breakfast_free:int, breakfast_extra_persons:int, breakfast_charge:float, other_charges:float,
     *   subtotal:float, service_charge:float, tax_amount:float, total:float, nightly:array, max_extra_beds:int}
     */
    /** Most extra beds a room may request: Presidential Suite 5, Matrimonial and Superior Room 2. */
    public static function maxExtraBeds(array $category): int
    {
        $name = (string)($category['category_name'] ?? $category['name'] ?? '');
        return stripos($name, 'presid') !== false || stripos($name, 'resid') !== false ? 5 : 2;
    }

    /** Largest party the room can take: its capacity, limited by the extra beds it may add. */
    public static function maxGuests(array $category): int
    {
        return min((int)$category['capacity_max'], (int)$category['capacity_min'] + self::maxExtraBeds($category));
    }

    public static function quote(array $category, string $in, string $out, int $guests, int $extraBeds, int $breakfastPersons, float $otherCharges = 0.0): array
    {
        $errors = [];
        $nights = 0;
        if (!valid_date($in) || !valid_date($out)) {
            $errors[] = 'Choose valid check-in and check-out dates.';
        } else {
            $nights = days_between($in, $out);
            if ($nights < 1) $errors[] = 'Check-out must be at least one day after check-in.';
        }
        $capMax = self::maxGuests($category);
        $capMin = (int)$category['capacity_min'];
        $maxExtra = self::maxExtraBeds($category);
        if ($guests < 1) $errors[] = 'Enter the number of guests.';
        if ($guests > $capMax) $errors[] = "This room holds at most {$capMax} guests.";
        if ($extraBeds < 0) $errors[] = 'Extra beds cannot be negative.';
        if ($extraBeds > $maxExtra) $errors[] = "This room can take at most {$maxExtra} extra bed(s).";
        if ($guests > $capMin + $extraBeds && $guests <= $capMax) {
            $errors[] = 'Add ' . ($guests - $capMin - $extraBeds) . ' more extra bed(s) to fit ' . $guests . ' guests.';
        }
        // Extra breakfast may be ordered even for a small party (e.g. 2 guests can ask for 4), up to the room's capacity.
        $maxBf = (int)$category['capacity_max'];
        if ($breakfastPersons < 0 || $breakfastPersons > $maxBf) $errors[] = "Breakfast can be for at most {$maxBf} people in this room.";

        $rules = $nights > 0 ? Database::all('SELECT * FROM rates WHERE category_id = ?', [$category['category_id']]) : [];
        $room = 0.0;
        $nightly = [];
        for ($i = 0; $i < $nights; $i++) {
            $d = date('Y-m-d', strtotime($in . " +{$i} day"));
            $rate = self::nightlyRate($category, $d, $rules);
            $nightly[] = ['date' => $d, 'rate' => $rate];
            $room += $rate;
        }

        $bedPrice = Settings::num('extra_bed_price', 150);
        $bedMode = Settings::get('extra_bed_mode', 'per_stay');
        $bed = $extraBeds > 0 ? $extraBeds * $bedPrice * ($bedMode === 'per_night' ? max($nights, 1) : 1) : 0.0;

        $free = (int)$category['free_breakfast'];
        $extraPersons = max(0, $breakfastPersons - $free);
        $bf = $extraPersons * Settings::num('breakfast_price', 150) * max($nights, 0);

        $subtotal = $room + $bed + $bf + $otherCharges;
        $service = round($subtotal * Settings::num('service_charge', 0) / 100, 2);
        $tax = round(($subtotal + $service) * Settings::num('tax_rate', 0) / 100, 2);

        return [
            'ok' => !$errors, 'errors' => $errors, 'nights' => $nights,
            'room_charge' => round($room, 2), 'extra_bed_charge' => round($bed, 2),
            'breakfast_free' => $free, 'breakfast_extra_persons' => $extraPersons, 'breakfast_charge' => round($bf, 2),
            'other_charges' => round($otherCharges, 2), 'subtotal' => round($subtotal, 2),
            'service_charge' => $service, 'tax_amount' => round($service + $tax, 2),
            'total' => round($subtotal + $service + $tax, 2), 'nightly' => $nightly, 'max_extra_beds' => $maxExtra,
        ];
    }

    public static function paymentStatus(float $total, float $paid): string
    {
        if ($paid <= 0.004) return 'Unpaid';
        return $paid + 0.004 >= $total ? 'Fully Paid' : 'Partially Paid';
    }
}
