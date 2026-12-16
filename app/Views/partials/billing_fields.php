<?php
/**
 * Plan picker + payment fields, driven by assets/js/billing.js.
 * @var array  $plans
 * @var bool   $showSkip       offer "Skip for now" (add member form)
 * @var string $defaultStart
 * @var bool   $chargeAdmission default state of the admission checkbox
 * @var ?int   $selectedPlan
 * @var array  $offers  offers that can be used today
 * @var int    $limit   most discount (percent) this person may give without an offer
 * @var array  $fill    amount / method already known (from "say it", or a suggestion)
 */
$selectedPlan = (int) old('plan_id', $selectedPlan ?? ($showSkip ? 0 : ($plans[0]['id'] ?? 0)));
$method = old('method', $fill['method'] ?? 'cash');
$offers ??= [];
?>
<div class="field field-full">
  <span class="label">Choose a plan</span>
  <div class="choice-grid" role="radiogroup" aria-label="Plan">
    <?php if ($showSkip): ?>
      <label class="choice">
        <input type="radio" name="plan_id" value="0" <?= $selectedPlan === 0 ? 'checked' : '' ?>>
        <span class="choice-body">
          <span class="choice-title">Skip for now</span>
          <span class="choice-meta">Just save their details</span>
        </span>
        <span class="choice-tick"></span>
      </label>
    <?php endif; ?>
    <?php foreach ($plans as $p): ?>
      <label class="choice">
        <input type="radio" name="plan_id" value="<?= (int) $p['id'] ?>" <?= $selectedPlan === (int) $p['id'] ? 'checked' : '' ?>
               data-name="<?= e($p['name']) ?>" data-price="<?= e($p['price']) ?>" data-admission="<?= e($p['admission_fee']) ?>"
               data-value="<?= (int) $p['duration_value'] ?>" data-unit="<?= e($p['duration_unit']) ?>">
        <span class="choice-body">
          <span class="choice-title"><?= e($p['name']) ?></span>
          <span class="choice-meta"><?= e(plan_duration($p['duration_value'], $p['duration_unit'])) ?></span>
          <span class="choice-price"><?= money($p['price']) ?></span>
          <?php if ((float) $p['admission_fee'] > 0): ?><span class="choice-meta">+ <?= money($p['admission_fee']) ?> admission</span><?php endif; ?>
        </span>
        <span class="choice-tick"></span>
      </label>
    <?php endforeach; ?>
  </div>
  <?= field_error('plan_id') ?>
</div>

<div class="fields mt-3" data-billing-details>
  <label class="check field-full" data-admission-row>
    <input type="checkbox" name="admission" value="1" <?= old_checked('admission', (bool) $chargeAdmission) ? 'checked' : '' ?>>
    <span><span class="strong">Charge admission fee</span> <span class="muted">(<span data-out="admission-fee">₹0</span>, one time)</span></span>
  </label>
  <div class="field">
    <label class="label" for="amount_paid">Amount received now</label>
    <div class="input-group"><span class="prefix">₹</span>
      <input class="input<?= invalid('amount_paid') ?>" type="number" min="0" step="1" inputmode="numeric" id="amount_paid" name="amount_paid" value="<?= e(old('amount_paid', $fill['amount'] ?? '')) ?>">
    </div>
    <span class="hint">Less than the total? The rest is saved as dues. <button class="link-btn" type="button" data-show="#paid-on-box">Paid on an earlier day?</button></span>
    <?= field_error('amount_paid') ?>
  </div>
  <div class="field field-full">
    <span class="label">Paid by</span>
    <div class="seg seg-fill" role="radiogroup" aria-label="Payment method">
      <?php foreach (['cash' => ['Cash', 'banknote'], 'upi' => ['UPI', 'smartphone'], 'card' => ['Card', 'credit-card'], 'bank' => ['Bank', 'landmark']] as $way => [$lbl, $ico]): ?>
        <label><input type="radio" name="method" value="<?= $way ?>" <?= $method === $way ? 'checked' : '' ?>><span><?= icon($ico) ?><?= $lbl ?></span></label>
      <?php endforeach; ?>
    </div>
    <?= field_error('method') ?>
  </div>
  <div class="field" id="paid-on-box" <?= old('paid_on', today()) !== today() || error_for('paid_on') ? '' : 'hidden' ?>>
    <label class="label" for="paid_on">Date the money was paid</label>
    <input class="input<?= invalid('paid_on') ?>" type="date" id="paid_on" name="paid_on" max="<?= today() ?>" value="<?= e(old('paid_on', today())) ?>">
    <?= field_error('paid_on') ?>
  </div>
  <details class="more-fields field-full" <?= old('discount', '') || old('offer_id', '') || error_for('start_date') || error_for('discount') || error_for('offer_id') || error_for('discount_reason') ? 'open' : '' ?>>
    <summary><span><b>Give a discount, or start on another day</b></span><?= icon('chevron-down', 'tpl-chev') ?></summary>
    <div class="fields">
  <div class="field half">
    <label class="label" for="start_date">Starts on</label>
    <input class="input<?= invalid('start_date') ?>" type="date" id="start_date" name="start_date" value="<?= e(old('start_date', $defaultStart)) ?>">
    <span class="hint">Ends on <strong data-out="end">—</strong></span>
    <?= field_error('start_date') ?>
  </div>
  <?php if ($offers): ?>
  <div class="field half">
    <label class="label" for="offer_id">Offer</label>
    <select class="select<?= invalid('offer_id') ?>" id="offer_id" name="offer_id">
      <option value="">No offer</option>
      <?php foreach ($offers as $o): ?><option value="<?= (int) $o['id'] ?>" data-kind="<?= e($o['kind']) ?>" data-value="<?= e((float) $o['value']) ?>" data-plan="<?= (int) $o['plan_id'] ?>" <?= (string) old('offer_id', '') === (string) $o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?>: <?= e(App\Services\Offers::label($o)) ?><?= $o['plan_name'] ? ' (' . e($o['plan_name']) . ' only)' : '' ?></option><?php endforeach; ?>
    </select>
    <span class="hint" data-offer-note></span>
    <?= field_error('offer_id') ?>
  </div>
  <?php endif; ?>
  <div class="field<?= $offers ? '' : ' half' ?>" data-discount-box>
    <label class="label" for="discount">Discount <span class="opt"><?= ($limit ?? 10) < 100 ? 'optional, up to ' . (int) $limit . '%' : 'optional' ?></span></label>
    <div class="input-group"><span class="prefix">₹</span>
      <input class="input<?= invalid('discount') ?>" type="number" min="0" step="1" inputmode="numeric" id="discount" name="discount" value="<?= e(old('discount', '')) ?>" placeholder="0" data-limit="<?= (int) ($limit ?? 10) ?>">
    </div>
    <?= field_error('discount') ?>
  </div>
  <div class="field" data-row="reason" <?= old('discount', '') ? '' : 'hidden' ?>>
    <label class="label" for="discount_reason">Why the discount</label>
    <input class="input<?= invalid('discount_reason') ?>" id="discount_reason" name="discount_reason" maxlength="120" value="<?= e(old('discount_reason', '')) ?>" placeholder="For example: student, two family members">
    <?= field_error('discount_reason') ?>
  </div>
    </div>
  </details>
</div>
