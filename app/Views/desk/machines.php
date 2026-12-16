<?php /** @var array $rows @var array $faults */ ?>
<div class="page-head">
  <div><h1>Machines</h1><p>Put a small sticker on each machine. When something breaks, a member scans it and tells you. No more “nobody told me”.</p></div>
  <div class="page-actions">
    <?php if ($rows): ?><a class="btn btn-secondary" href="<?= url('/machines/stickers') ?>" target="_blank"><?= icon('printer') ?> Print stickers</a><?php endif; ?>
    <button class="btn btn-primary" type="button" data-modal-open="add"><?= icon('plus') ?> Add machines</button>
  </div>
</div>

<?php if ($faults): ?>
<section class="card mb-3" style="border-color:var(--warn-line)">
  <div class="card-head"><div><h2><?= icon('triangle-alert') ?> Waiting to be fixed</h2><p>Reported by members</p></div></div>
  <div class="list mt-1">
    <?php foreach ($faults as $f): ?>
      <div class="list-row"><span class="ico warn"><?= icon('wrench') ?></span>
        <div class="list-main"><span class="list-title"><?= e($f['name']) ?>: <?= e($f['problem']) ?></span><span class="list-sub"><?= e(time_ago($f['reported_at'])) ?><?= $f['reports'] > 1 ? ' · told by ' . (int) $f['reports'] . ' people' : '' ?></span></div>
        <form method="post" action="<?= url('/machines') ?>"><?= csrf_field() ?><input type="hidden" name="do" value="fixed"><input type="hidden" name="id" value="<?= (int) $f['id'] ?>"><button class="btn btn-secondary btn-sm" type="submit"><?= icon('check') ?> Fixed</button></form>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="card">
  <?php if (!$rows): ?>
    <div class="empty"><?= illus('gym') ?><h3>No machines added</h3><p>Type your machines, one on each line. Then print the stickers.</p><button class="btn btn-primary" type="button" data-modal-open="add">Add machines</button></div>
  <?php else: ?>
  <div class="table-wrap"><table class="table table-cards">
    <thead><tr><th>Machine</th><th>Problems</th><th>Next service</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $m): $due = $m['service_on'] && $m['service_on'] <= add_days(today(), 7); ?>
      <tr>
        <td class="cell-first medium"><?= e($m['name']) ?></td>
        <td data-label="Problems"><?= $m['faults'] ? '<span class="badge badge-expiring">' . (int) $m['faults'] . ' open</span>' : '<span class="subtle">None</span>' ?></td>
        <td data-label="Service">
          <form method="post" action="<?= url('/machines') ?>" class="row" style="gap:6px"><?= csrf_field() ?><input type="hidden" name="do" value="service"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
            <input class="input<?= $due ? ' is-invalid' : '' ?>" type="date" name="service_on" value="<?= e($m['service_on'] ?? '') ?>" style="height:30px;width:auto" data-auto-submit aria-label="Next service date"></form>
        </td>
        <td><div class="table-actions"><form method="post" action="<?= url('/machines') ?>" data-confirm="Remove <?= e(named($m['name'])) ?>?" data-confirm-yes="Remove"><?= csrf_field() ?><input type="hidden" name="do" value="remove"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><button class="btn btn-ghost btn-sm" type="submit">Remove</button></form></div></td>
      </tr>
    <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</section>

<dialog class="modal" id="add">
  <form method="post" action="<?= url('/machines') ?>"><?= csrf_field() ?><input type="hidden" name="do" value="add">
    <div class="modal-head"><div><h2>Add machines</h2><p>One machine on each line.</p></div></div>
    <div class="modal-body"><textarea class="textarea" name="names" rows="8" required placeholder="Treadmill 1&#10;Treadmill 2&#10;Leg press&#10;Cable crossover"></textarea></div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Add</button></div>
  </form>
</dialog>
