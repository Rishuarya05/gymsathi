<?php
/** @var string $day @var array $boxes @var array $past */
use App\Core\Auth;
?>
<div class="page-head">
  <div><h1>Count the cash</h1><p>At closing time, count the cash in the box and type it here. We tell you at once if it matches.</p></div>
  <form class="page-actions" method="get" action="<?= url('/closing') ?>" data-free>
    <label class="sr-only" for="day">Day</label>
    <input class="input" type="date" id="day" name="day" max="<?= today() ?>" value="<?= e($day) ?>" data-auto-submit style="width:auto">
  </form>
</div>

<?php if (!$boxes): ?>
  <section class="card empty"><?= illus('money') ?><h3>No cash <?= $day === today() ? 'today' : 'on ' . fmt_date($day, 'j M') ?></h3><p>When someone takes cash for a fee or a shop sale, their box shows up here to count.</p></section>
<?php endif; ?>

<div class="grid grid-2">
<?php foreach ($boxes as $b): $exp = (float) $b['expected']; $done = (bool) $b['closed_at']; $diff = $done ? (float) $b['counted'] - (float) $b['closed_expected'] : 0; ?>
  <section class="card">
    <div class="card-head"><div><h2><?= avatar($b['name'], null, 'sm') ?> <?= e($b['name']) ?>’s cash</h2><p><?= fmt_date($day, 'l, j M') ?></p></div>
      <?php if ($done): ?><span class="badge <?= abs($diff) < 1 ? 'badge-active' : ($diff < 0 ? 'badge-expired' : 'badge-expiring') ?>"><?= abs($diff) < 1 ? 'Correct' : money(abs($diff)) . ($diff < 0 ? ' short' : ' extra') ?></span><?php endif; ?></div>
    <div class="card-body">
      <div class="summary-line"><span>Cash taken</span><strong><?= money($b['taken']) ?></strong></div>
      <div class="summary-line"><span>Cash paid out for expenses</span><strong><?= money($b['spent']) ?></strong></div>
      <div class="summary-total"><span class="medium">Should be in the box</span><span class="amt"><?= money($exp) ?></span></div>
      <?php if ((float) $b['spent'] > (float) $b['taken']): ?><p class="small muted mt-1">More cash went out than came in, so <?= money($b['spent'] - $b['taken']) ?> was paid from earlier cash. Count only today’s money here.</p><?php endif; ?>
      <?php if ($done): ?>
        <p class="small muted mt-2">Counted <?= money($b['counted']) ?> by <?= e($b['closed_by'] ?? 'staff') ?> at <?= date('g:i a', strtotime($b['closed_at'])) ?><?= $b['note'] ? '. Note: ' . e($b['note']) : '' ?></p>
      <?php else: ?>
        <form class="mt-3 stack" style="gap:10px" method="post" action="<?= url('/closing') ?>"><?= csrf_field() ?>
          <input type="hidden" name="day" value="<?= e($day) ?>"><input type="hidden" name="user_id" value="<?= (int) $b['id'] ?>">
          <div class="field"><label class="label" for="c<?= (int) $b['id'] ?>">Cash counted in the box</label><div class="input-group"><span class="prefix">₹</span><input class="input" id="c<?= (int) $b['id'] ?>" name="counted" type="number" min="0" step="1" inputmode="numeric" required></div></div>
          <div class="field"><label class="label" for="n<?= (int) $b['id'] ?>">Note <span class="opt">needed only if it doesn’t match</span></label><input class="input" id="n<?= (int) $b['id'] ?>" name="note" maxlength="160"></div>
          <button class="btn btn-primary" type="submit">Save the count</button>
        </form>
      <?php endif; ?>
    </div>
  </section>
<?php endforeach; ?>
</div>

<?php if ($past): ?>
<section class="card mt-3">
  <div class="card-head"><div><h2>Past counts</h2><p>A short count is also sent to the owner’s phone.</p></div></div>
  <div class="table-wrap mt-2"><table class="table table-cards">
    <thead><tr><th>Day</th><th>Whose box</th><th class="num">Should be</th><th class="num">Counted</th><th>Result</th></tr></thead>
    <tbody><?php foreach ($past as $p): $d = (float) $p['counted'] - (float) $p['expected']; ?>
      <tr><td class="cell-first"><?= fmt_date($p['day'], 'j M Y') ?></td><td data-label="Whose box"><?= e($p['name']) ?></td><td data-label="Should be" class="num"><?= money($p['expected']) ?></td><td data-label="Counted" class="num"><?= money($p['counted']) ?></td>
        <td class="cell-status"><span class="badge <?= abs($d) < 1 ? 'badge-active' : ($d < 0 ? 'badge-expired' : 'badge-expiring') ?>"><?= abs($d) < 1 ? 'Correct' : money(abs($d)) . ($d < 0 ? ' short' : ' extra') ?></span></td></tr>
    <?php endforeach; ?></tbody></table></div>
</section>
<?php endif; ?>
