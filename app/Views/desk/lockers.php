<?php /** @var array $rows */ $used = count(array_filter($rows, static fn($l) => $l['member_id'])); ?>
<div class="page-head">
  <div><h1>Lockers</h1><p><?= $rows ? $used . ' of ' . count($rows) . ' in use. ' : '' ?>Tap a locker to give it to a member or free it. A locker is freed by itself when its date passes.</p></div>
  <div class="page-actions">
    <form class="row" method="post" action="<?= url('/lockers') ?>"><?= csrf_field() ?><input type="hidden" name="do" value="make">
      <input class="input" type="number" name="count" min="1" max="200" value="<?= $rows ? 5 : 20 ?>" style="width:80px" aria-label="How many"><button class="btn btn-secondary" type="submit"><?= icon('plus') ?> Add lockers</button></form>
  </div>
</div>
<?php if (!$rows): ?>
  <section class="card empty"><?= illus('gym') ?><h3>No lockers added</h3><p>Type how many lockers your gym has and press Add. They get numbers 1, 2, 3 and so on.</p></section>
<?php else: ?>
<div class="lockers rise">
  <?php foreach ($rows as $l): $taken = (bool) $l['member_id']; ?>
    <button class="locker <?= $taken ? 'is-used' : '' ?>" type="button" data-modal-open="<?= $taken ? 'free' : 'give' ?>" data-values="<?= e(json_encode(['id' => $l['id']])) ?>" data-what="Locker <?= e($l['number']) ?><?= $taken ? ', ' . e($l['name']) : '' ?>">
      <b><?= e($l['number']) ?></b><small><?= $taken ? e(first_name($l['name'])) . ($l['till'] ? ' · ' . fmt_date($l['till'], 'j M') : '') : 'Free' ?></small>
    </button>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<dialog class="modal" id="give">
  <form method="post" action="<?= url('/lockers') ?>"><?= csrf_field() ?><input type="hidden" name="id"><input type="hidden" name="do" value="give">
    <div class="modal-head"><div><h2 data-fill="what">Locker</h2><p>Give it to a member.</p></div></div>
    <div class="modal-body stack">
      <div class="field"><label class="label" for="l_who">Member ID or mobile</label><input class="input" id="l_who" name="who" required placeholder="M-0012 or 98765 43210"></div>
      <div class="field"><label class="label" for="l_till">Till <span class="opt">empty = till their plan ends</span></label><input class="input" id="l_till" type="date" name="till" min="<?= today() ?>"></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Give locker</button></div>
  </form>
</dialog>
<dialog class="modal" id="free">
  <form method="post" action="<?= url('/lockers') ?>"><?= csrf_field() ?><input type="hidden" name="id"><input type="hidden" name="do" value="free">
    <div class="modal-head"><div><h2 data-fill="what">Locker</h2><p>Make this locker free again?</p></div></div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Free it</button></div>
  </form>
</dialog>
