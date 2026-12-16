<?php /** @var array $rows @var int $now */ ?>
<div class="page-head">
  <div><h1>Holidays</h1><p>Gym closed for Holi, Chhath or repairs? Add the days here. Every running plan gets the same number of days added at the end, by itself.</p></div>
</div>
<div class="grid grid-main">
  <section class="card">
    <div class="card-head"><div><h2>Past and coming holidays</h2></div></div>
    <?php if (!$rows): ?><div class="empty empty-sm"><p>No holidays added yet.</p></div><?php else: ?>
    <div class="list mt-1">
      <?php foreach ($rows as $h): $d = days_between($h['from_date'], $h['to_date']) + 1; ?>
        <div class="list-row">
          <span class="ico <?= $h['undone_at'] ? '' : 'info' ?>"><?= icon('calendar-off') ?></span>
          <div class="list-main"><span class="list-title"><?= e($h['name']) ?><?= $h['undone_at'] ? ' <span class="badge badge-void">Taken back</span>' : '' ?></span>
            <span class="list-sub"><?= fmt_date($h['from_date'], 'j M') ?><?= $d > 1 ? ' to ' . fmt_date($h['to_date'], 'j M Y') : ' ' . date('Y', strtotime($h['from_date'])) ?> · <?= $d ?> <?= plural($d, 'day') ?> added to <?= (int) $h['members'] ?> <?= plural((int) $h['members'], 'plan') ?> · by <?= e($h['by_name'] ?? 'staff') ?></span></div>
          <?php if (!$h['undone_at']): ?><form method="post" action="<?= url('/holidays/' . $h['id'] . '/undo') ?>" data-confirm="Take back “<?= e(named($h['name'])) ?>”?" data-confirm-note="Every plan gets its old last day again." data-confirm-yes="Take back"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Take back</button></form><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div><?php endif; ?>
  </section>
  <section class="card">
    <div class="card-head"><div><h2>Add a holiday</h2><p>Members see the new last day on their own page.</p></div></div>
    <form class="card-body stack" method="post" action="<?= url('/holidays') ?>"><?= csrf_field() ?>
      <div class="field"><label class="label" for="h_name">Name</label><input class="input" id="h_name" name="name" maxlength="80" placeholder="For example: Holi"></div>
      <div class="fields keep-2">
        <div class="field"><label class="label" for="h_from">First day closed</label><input class="input" id="h_from" type="date" name="from" required value="<?= today() ?>"></div>
        <div class="field"><label class="label" for="h_to">Last day closed</label><input class="input" id="h_to" type="date" name="to" value="<?= today() ?>"></div>
      </div>
      <button class="btn btn-primary" type="submit">Add days to every plan</button>
    </form>
  </section>
</div>
