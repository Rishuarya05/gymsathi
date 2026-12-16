<?php /** @var array $offers @var array $plans @var int $limit @var int $referral */ ?>
<div class="page-head">
  <div><h1>Offers</h1><p>Make an offer once. While taking a payment, pick it from the list and it is worked out by itself. Prices stay in whole rupees.</p></div>
  <div class="page-actions"><button class="btn btn-primary" type="button" data-modal-open="add"><?= icon('plus') ?> New offer</button></div>
</div>
<div class="grid grid-main">
  <section class="card">
    <?php if (!$offers): ?>
      <div class="empty"><?= illus('gym') ?><h3>No offers yet</h3><p>For example: “Diwali 10% off”, “₹500 off yearly”, or “15 days free on quarterly”.</p><button class="btn btn-primary" type="button" data-modal-open="add">New offer</button></div>
    <?php else: ?>
    <div class="list">
      <?php foreach ($offers as $o): $ended = $o['ends_on'] && $o['ends_on'] < today(); ?>
        <div class="list-row">
          <span class="ico <?= $o['is_active'] && !$ended ? 'info' : '' ?>"><?= icon('gift') ?></span>
          <div class="list-main"><span class="list-title"><?= e($o['name']) ?></span>
            <span class="list-sub"><?= e(App\Services\Offers::label($o)) ?> · <?= $o['plan_name'] ? e($o['plan_name']) . ' only' : 'any plan' ?> · <?= $o['starts_on'] || $o['ends_on'] ? ($o['starts_on'] ? fmt_date($o['starts_on'], 'j M') : 'now') . ' to ' . ($o['ends_on'] ? fmt_date($o['ends_on'], 'j M') : 'no end') : 'no end date' ?> · used <?= (int) $o['used'] ?> <?= plural((int) $o['used'], 'time') ?></span></div>
          <span class="badge <?= $o['is_active'] && !$ended ? 'badge-active' : '' ?>"><?= $ended ? 'Ended' : ($o['is_active'] ? 'On' : 'Off') ?></span>
          <?php if (!$ended): ?><form method="post" action="<?= url('/offers/' . $o['id'] . '/toggle') ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit"><?= $o['is_active'] ? 'Turn off' : 'Turn on' ?></button></form><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </section>
  <?php if (App\Core\Auth::can('settings.manage')): ?>
  <section class="card">
    <div class="card-head"><div><h2>Rules for staff</h2><p>Only you can change these.</p></div></div>
    <form class="card-body stack" method="post" action="<?= url('/offers/rules') ?>"><?= csrf_field() ?>
      <div class="field"><label class="label" for="dl">Most discount staff can give without an offer</label><div class="input-group"><input class="input" id="dl" name="discount_limit" type="number" min="0" max="100" value="<?= $limit ?>" style="padding-left:11px;padding-right:30px"><span class="prefix" style="left:auto;right:11px">%</span></div>
        <span class="hint">They must also write why. A discount of a quarter or more is sent to your phone.</span></div>
      <div class="field"><label class="label" for="rd">Free days for bringing a friend</label><input class="input" id="rd" name="referral_days" type="number" min="0" max="90" value="<?= $referral ?>">
        <span class="hint">Given by itself to the member who brought someone, after the friend pays. 0 = off.</span></div>
      <button class="btn btn-secondary" type="submit">Save rules</button>
    </form>
  </section>
  <?php endif; ?>
</div>

<dialog class="modal" id="add"<?= error_for('name') || error_for('value') || error_for('ends_on') ? ' data-autoopen' : '' ?>>
  <form method="post" action="<?= url('/offers') ?>"><?= csrf_field() ?>
    <div class="modal-head"><div><h2>New offer</h2><p>It shows in the offer list while taking payments, between the dates you pick.</p></div></div>
    <div class="modal-body stack">
      <div class="field"><label class="label" for="o_name">Name</label><input class="input<?= invalid('name') ?>" id="o_name" name="name" maxlength="80" required value="<?= e(old('name')) ?>" placeholder="For example: Diwali offer"><?= field_error('name') ?></div>
      <div class="field"><span class="label">Kind</span><div class="seg seg-fill">
        <?php foreach (['percent' => '% off', 'flat' => '₹ off', 'days' => 'Free days'] as $k => $l): ?><label><input type="radio" name="kind" value="<?= $k ?>" <?= old('kind', 'percent') === $k ? 'checked' : '' ?>><span><?= $l ?></span></label><?php endforeach; ?></div></div>
      <div class="fields keep-2">
        <div class="field"><label class="label" for="o_val">How much</label><input class="input<?= invalid('value') ?>" id="o_val" name="value" type="number" min="1" step="1" required value="<?= e(old('value')) ?>" placeholder="10"><?= field_error('value') ?></div>
        <div class="field"><label class="label" for="o_plan">For</label><select class="select" id="o_plan" name="plan_id"><option value="">Any plan</option><?php foreach ($plans as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label class="label" for="o_from">From <span class="opt">optional</span></label><input class="input" id="o_from" type="date" name="starts_on" value="<?= e(old('starts_on')) ?>"></div>
        <div class="field"><label class="label" for="o_to">Till <span class="opt">optional</span></label><input class="input<?= invalid('ends_on') ?>" id="o_to" type="date" name="ends_on" value="<?= e(old('ends_on')) ?>"><?= field_error('ends_on') ?></div>
      </div>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Save offer</button></div>
  </form>
</dialog>
