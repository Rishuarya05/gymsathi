<?php /** @var array $plans */ ?>
<div class="page-head">
  <div>
    <h1>Plans & pricing</h1>
    <p>What you sell to members. Changing a price never changes what existing members already paid.</p>
  </div>
  <div class="page-actions">
    <button class="btn btn-primary" type="button" data-modal-open="plan-new"><?= icon('plus') ?> New plan</button>
  </div>
</div>

<?php if (!$plans): ?>
  <div class="card empty">
    <?= illus('gym') ?>
    <h3>No plans yet</h3>
    <p>Create plans like Monthly, Quarterly or Yearly to start billing members.</p>
    <button class="btn btn-primary" type="button" data-modal-open="plan-new"><?= icon('plus') ?> Create a plan</button>
  </div>
<?php else: ?>
  <div class="grid grid-3">
    <?php foreach ($plans as $p): $perMonth = $p['duration_unit'] === 'month' && $p['duration_value'] > 1 ? $p['price'] / $p['duration_value'] : null; ?>
      <div class="card" style="<?= $p['is_active'] ? '' : 'opacity:.62' ?>">
        <div class="card-body">
          <div class="row-between">
            <span class="badge <?= $p['is_active'] ? 'badge-brand' : '' ?>"><?= e(plan_duration($p['duration_value'], $p['duration_unit'])) ?></span>
            <?php if (!$p['is_active']): ?><span class="badge">Hidden</span><?php endif; ?>
          </div>
          <h2 class="mt-2"><?= e($p['name']) ?></h2>
          <div class="row mt-1" style="align-items:baseline;gap:6px">
            <span style="font-size:28px;font-weight:700;letter-spacing:-.03em"><?= money($p['price']) ?></span>
            <?php if ($perMonth): ?><span class="small subtle"><?= money(round($perMonth)) ?>/month</span><?php endif; ?>
          </div>
          <div class="small muted mt-1"><?= (float) $p['admission_fee'] > 0 ? '+ ' . money($p['admission_fee']) . ' admission for new members' : 'No admission fee' ?></div>
          <?php if ($p['description']): ?><p class="small muted mt-1"><?= e($p['description']) ?></p><?php endif; ?>
          <div class="chip mt-2"><?= icon('users') ?> <?= (int) $p['active_members'] ?> active <?= plural((int) $p['active_members'], 'member') ?></div>
        </div>
        <div class="card-foot row">
          <button class="btn btn-sm btn-secondary" type="button" data-modal-open="plan-<?= (int) $p['id'] ?>"><?= icon('pencil') ?> Edit</button>
          <form method="post" action="<?= url('/plans/' . $p['id'] . '/toggle') ?>" style="margin-left:auto"><?= csrf_field() ?>
            <button class="btn btn-sm btn-ghost" type="submit"><?= icon($p['is_active'] ? 'eye-off' : 'eye') ?> <?= $p['is_active'] ? 'Hide' : 'Show' ?></button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php
$planModal = static function (?array $p) {
    $id = $p ? 'plan-' . (int) $p['id'] : 'plan-new';
    $failed = old('_modal') === $id; // this form was submitted and had errors
    $v = static fn($k, $d = '') => $failed ? old($k, $d) : ($p[$k] ?? $d);
    $err = static fn($k) => $failed ? field_error($k) : '';
    ?>
  <dialog class="modal" id="<?= $id ?>" <?= $failed ? 'data-autoopen' : '' ?>>
    <form method="post" action="<?= url($p ? '/plans/' . $p['id'] : '/plans') ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="_modal" value="<?= $id ?>">
      <div class="modal-head"><div><h2><?= $p ? 'Edit plan' : 'New plan' ?></h2><p>Members see this name on their receipts.</p></div></div>
      <div class="modal-body">
        <div class="fields">
          <div class="field field-full">
            <label class="label">Plan name</label>
            <input class="input" name="name" value="<?= e($v('name')) ?>" required maxlength="80" placeholder="e.g. Quarterly, Couple monthly, PT 12 sessions">
            <?= $err('name') ?>
          </div>
          <div class="field">
            <label class="label">Duration</label>
            <div class="row" style="gap:8px">
              <input class="input" name="duration_value" type="number" min="1" max="1000" value="<?= e($v('duration_value', 1)) ?>" required inputmode="numeric" style="width:90px">
              <select class="select" name="duration_unit">
                <option value="month" <?= $v('duration_unit', 'month') === 'month' ? 'selected' : '' ?>>Months</option>
                <option value="day" <?= $v('duration_unit') === 'day' ? 'selected' : '' ?>>Days</option>
              </select>
            </div>
            <?= $err('duration_value') ?>
          </div>
          <div class="field half">
            <label class="label">Price</label>
            <div class="input-group"><span class="prefix">₹</span><input class="input" name="price" type="number" min="0" step="1" value="<?= e($v('price', '') === '' ? '' : (float) $v('price')) ?>" required inputmode="numeric"></div>
            <?= $err('price') ?>
          </div>
          <div class="field half">
            <label class="label">Admission fee</label>
            <div class="input-group"><span class="prefix">₹</span><input class="input" name="admission_fee" type="number" min="0" step="1" value="<?= e((float) $v('admission_fee', 0)) ?>" inputmode="numeric"></div>
            <?= $err('admission_fee') ?>
          </div>
          <div class="field">
            <label class="label">Note <span class="opt">optional</span></label>
            <input class="input" name="description" value="<?= e($v('description')) ?>" maxlength="255" placeholder="e.g. Includes cardio">
          </div>
        </div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn-primary"><?= $p ? 'Save plan' : 'Create plan' ?></button>
      </div>
    </form>
  </dialog>
<?php };
$planModal(null);
foreach ($plans as $p) {
    $planModal($p);
}
?>
