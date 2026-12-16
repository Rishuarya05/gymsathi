<?php
/** @var array $rows @var array $booked */
use App\Controllers\DeskController;
?>
<div class="page-head">
  <div><h1>Classes</h1><p>Zumba, yoga, cardio batches. Members book a seat from their own page; you see who is coming.</p></div>
  <div class="page-actions"><button class="btn btn-primary" type="button" data-modal-open="add"><?= icon('plus') ?> Add class</button></div>
</div>
<?php if (!$rows): ?>
  <section class="card empty"><?= illus('calendar') ?><h3>No classes yet</h3><p>Add a class with its days, time and seats. Members can then book from their phone, and it fills up by itself.</p><button class="btn btn-primary" type="button" data-modal-open="add">Add class</button></section>
<?php endif; ?>
<div class="grid grid-2">
<?php foreach ($rows as $c): $days = array_map('intval', explode(',', $c['days'])); ?>
  <section class="card">
    <div class="card-head">
      <div><h2><?= e($c['name']) ?></h2><p><?= date('g:i a', strtotime($c['starts_at'])) ?>, <?= (int) $c['minutes'] ?> min · <?= e(implode(', ', array_map(static fn($d) => DeskController::DAYS[$d], $days))) ?><?= $c['trainer'] ? ' · ' . e($c['trainer']) : '' ?></p></div>
      <form method="post" action="<?= url('/classes/' . $c['id'] . '/remove') ?>" data-confirm="Remove <?= e(named($c['name'])) ?>?" data-confirm-yes="Remove"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Remove</button></form>
    </div>
    <div class="list mt-1">
      <?php for ($i = 0; $i < 7; $i++): $day = add_days(today(), $i); if (!in_array((int) date('N', strtotime($day)), $days, true)) { continue; } $who = $booked[$c['id']][$day] ?? []; ?>
        <div class="list-item">
          <span class="list-main"><span class="list-title"><?= $i === 0 ? 'Today' : ($i === 1 ? 'Tomorrow' : fmt_date($day, 'l, j M')) ?></span>
            <span class="list-sub"><?= $who ? e(implode(', ', array_map(static fn($b) => first_name($b['name']), array_slice($who, 0, 8)))) . (count($who) > 8 ? ' and ' . (count($who) - 8) . ' more' : '') : 'No bookings yet' ?></span></span>
          <span class="badge <?= count($who) >= $c['seats'] ? 'badge-expiring' : '' ?>"><?= count($who) ?> / <?= (int) $c['seats'] ?></span>
        </div>
      <?php endfor; ?>
    </div>
  </section>
<?php endforeach; ?>
</div>

<dialog class="modal" id="add"<?= error_for('name') || error_for('days') || error_for('starts_at') ? ' data-autoopen' : '' ?>>
  <form method="post" action="<?= url('/classes') ?>"><?= csrf_field() ?>
    <div class="modal-head"><div><h2>Add a class</h2></div></div>
    <div class="modal-body stack">
      <div class="fields keep-2">
        <div class="field"><label class="label" for="c_name">Name</label><input class="input<?= invalid('name') ?>" id="c_name" name="name" required maxlength="80" value="<?= e(old('name')) ?>" placeholder="For example: Zumba"><?= field_error('name') ?></div>
        <div class="field"><label class="label" for="c_tr">Trainer <span class="opt">optional</span></label><input class="input" id="c_tr" name="trainer" maxlength="80" value="<?= e(old('trainer')) ?>"></div>
        <div class="field"><label class="label" for="c_at">Starts at</label><input class="input<?= invalid('starts_at') ?>" id="c_at" type="time" name="starts_at" required value="<?= e(old('starts_at', '07:00')) ?>"><?= field_error('starts_at') ?></div>
        <div class="field"><label class="label" for="c_min">Minutes</label><input class="input" id="c_min" type="number" name="minutes" min="10" max="300" value="<?= e(old('minutes', 60)) ?>"></div>
        <div class="field"><label class="label" for="c_seats">Seats</label><input class="input" id="c_seats" type="number" name="seats" min="1" max="500" value="<?= e(old('seats', 20)) ?>"></div>
      </div>
      <div class="field"><span class="label">Days</span><div class="days-pick"><?php foreach (DeskController::DAYS as $n => $d): ?><label><input type="checkbox" name="days[]" value="<?= $n ?>" <?= $n <= 6 ? 'checked' : '' ?>><span><?= $d ?></span></label><?php endforeach; ?></div><?= field_error('days') ?></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
  </form>
</dialog>
