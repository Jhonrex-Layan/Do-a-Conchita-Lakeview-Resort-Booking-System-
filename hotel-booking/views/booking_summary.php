<?php
/** Charge breakdown table. Expects $b (full booking row). Used by guest pages and print documents. */
$free = (int)$b['free_breakfast'];
?>
<table class="table table-sm mb-0">
  <tbody>
    <tr><td>Room <?= e($b['room_number']) ?> (<?= e($b['category_name']) ?>) · <?= (int)$b['nights'] ?> night<?= (int)$b['nights'] === 1 ? '' : 's' ?> at <?= money($b['base_rate']) ?></td><td class="text-end"><?= money($b['room_charge']) ?></td></tr>
    <?php if ($b['bed_qty'] !== null): ?>
      <tr><td>Extra bed × <?= (int)$b['bed_qty'] ?> <span class="text-muted">(<?= e($b['bed_status']) ?>)</span></td><td class="text-end"><?= money($b['extra_bed_charge']) ?></td></tr>
    <?php endif; ?>
    <?php if ($b['bf_persons'] !== null): ?>
      <tr><td>Breakfast for <?= (int)$b['bf_persons'] ?> per day · <?= min((int)$b['bf_persons'], $free) ?> free, <?= (int)$b['bf_extra'] ?> extra × <?= (int)$b['nights'] ?> day(s)</td><td class="text-end"><?= (int)$b['bf_extra'] > 0 ? money($b['breakfast_charge']) : 'Free' ?></td></tr>
    <?php endif; ?>
    <?php if ((float)$b['other_charges'] > 0): ?>
      <tr><td>Additional services</td><td class="text-end"><?= money($b['other_charges']) ?></td></tr>
    <?php endif; ?>
    <?php if ((float)$b['tax_amount'] > 0): ?>
      <tr><td>Taxes and fees</td><td class="text-end"><?= money($b['tax_amount']) ?></td></tr>
    <?php endif; ?>
    <tr class="fw-bold"><td>Total amount</td><td class="text-end"><?= money($b['total_amount']) ?></td></tr>
    <tr><td>Amount paid</td><td class="text-end"><?= money($b['amount_paid']) ?></td></tr>
    <tr class="fw-bold"><td>Remaining balance <?= pay_badge($b['payment_status']) ?></td><td class="text-end"><?= money(max(0, (float)$b['total_amount'] - (float)$b['amount_paid'])) ?></td></tr>
  </tbody>
</table>
