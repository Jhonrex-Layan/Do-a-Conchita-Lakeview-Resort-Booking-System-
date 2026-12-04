<?php
/** Shared view helpers for room cards. */

/** Picks an icon class (see ICONS in assets/css/app.css) for an amenity line such as "Free breakfast for 2 persons". */
function amenity_icon(string $text): string
{
    $t = strtolower($text);
    if (str_contains($t, 'breakfast')) return 'bi-breakfast';
    if (str_contains($t, 'extra bed')) return 'bi-single-bed';
    if (str_contains($t, 'balcony')) return 'bi-balcony';
    if (str_contains($t, 'bed')) return 'bi-bed';
    if (str_contains($t, 'group') || str_contains($t, 'famil')) return 'bi-groups';
    return 'bi-check-circle';
}

function room_card(array $r, string $in = '', string $out = '', int $guests = 2): string
{
    $hasDates = valid_date($in) && valid_date($out) && $out > $in;
    $avail = !empty($r['available']);
    $badge = $hasDates
        ? ($avail ? '<span class="chip chip-available">Available</span>' : '<span class="chip chip-' . ($r['reason'] === 'Under maintenance' ? 'maint' : 'occupied') . '">' . e($r['reason'] ?: 'Unavailable') . '</span>')
        : '';
    $feat = array_filter(array_map('trim', explode(',', (string)$r['amenities'])));
    $q = http_build_query(['room' => $r['room_id'], 'check_in' => $hasDates ? $in : '', 'check_out' => $hasDates ? $out : '', 'guests' => $guests]);
    $mustLogin = !empty($GLOBALS['CONFIG']['accounts']['require_login_to_book']) && !Account::user();
    ob_start(); ?>
    <div class="col-md-6 col-xl-4">
      <article class="room-card <?= $hasDates && !$avail ? 'unavailable' : '' ?>">
        <div class="photo">
          <img src="<?= url($r['photo_url'] ?: 'assets/img/room-matrimonial.svg') ?>" alt="<?= e($r['category_name']) ?> room photo" loading="lazy">
          <?= $badge ?>
          <span class="roomno">Room <?= e($r['room_number']) ?></span>
        </div>
        <div class="body">
          <div class="d-flex justify-content-between align-items-baseline gap-2">
            <h3 class="m-0"><?= e($r['category_name']) ?></h3>
            <div class="price"><?= money_short($r['rate']) ?> <small>/ night</small></div>
          </div>
          <div class="meta"><?= e(ordinal_floor((int)$r['floor'])) ?> · Sleeps <?= (int)$r['capacity_min'] ?>–<?= (int)$r['capacity_max'] ?> guests</div>
          <ul class="feature-list">
            <?php foreach ($feat as $f): ?><li><i class="bi <?= e(amenity_icon($f)) ?>" aria-hidden="true"></i><span><?= e($f) ?></span></li><?php endforeach; ?>
            <li><i class="bi bi-single-bed" aria-hidden="true"></i><span>Extra bed ₱<?= number_format(Settings::num('extra_bed_price', 150)) ?> · extra breakfast ₱<?= number_format(Settings::num('breakfast_price', 150)) ?> per person</span></li>
          </ul>
          <div class="mt-auto pt-2">
            <a class="d-block text-center small mb-2" href="<?= url('room_type.php?' . http_build_query(['id' => $r['category_id'], 'check_in' => $hasDates ? $in : '', 'check_out' => $hasDates ? $out : '', 'guests' => $guests])) ?>">View details &amp; price <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            <?php if ($hasDates && !$avail): ?>
              <button class="btn btn-secondary w-100" disabled>Not available for these dates</button>
            <?php else: ?>
              <a class="btn btn-oxblood w-100" href="<?= url('book.php?' . $q) ?>"><?= $mustLogin ? '<i class="bi bi-person-lock"></i> Sign in to book' . ($hasDates ? ' room ' . e($r['room_number']) : '') : ($hasDates ? 'Book room ' . e($r['room_number']) : 'Choose dates and book') ?></a>
            <?php endif; ?>
          </div>
        </div>
      </article>
    </div>
    <?php return ob_get_clean();
}

/** Reads and validates the common date/guest search inputs. */
function search_inputs(): array
{
    $in = get('check_in');
    $out = get('check_out');
    $guests = max(1, min(10, (int)get('guests', '2')));
    $err = '';
    if ($in !== '' || $out !== '') {
        if (!valid_date($in) || !valid_date($out)) { $err = 'Choose valid check-in and check-out dates.'; }
        elseif ($in < today()) { $err = 'Check-in cannot be in the past.'; }
        elseif ($out <= $in) { $err = 'Check-out must be after check-in.'; }
        if ($err) { $in = ''; $out = ''; }
    }
    return [$in, $out, $guests, $err];
}
