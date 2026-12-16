<?php
/** @var array $gym @var float $prevDue */
?>
<div data-billing-summary>
  <div class="summary-line"><span data-out="plan-name">No plan selected</span><strong data-out="price">₹0</strong></div>
  <div class="summary-line" data-row="admission"><span>Admission fee</span><strong data-out="admission">₹0</strong></div>
  <div class="summary-line" data-row="free"><span>Free days from the offer</span><strong class="text-good" data-out="free">0</strong></div>
  <div class="summary-line" data-row="discount"><span>Discount</span><strong class="text-good" data-out="discount">₹0</strong></div>
  <?php if ($prevDue > 0): ?>
    <div class="summary-line"><span>Previous dues</span><strong class="text-bad"><?= money($prevDue) ?></strong></div>
  <?php endif; ?>
  <div class="summary-line"><span>Valid till</span><strong data-out="end">—</strong></div>
  <div class="summary-total"><span class="strong">Total payable</span><span class="amt tnum" data-out="total">₹0</span></div>
  <div class="summary-line mt-1"><span>Receiving now</span><strong data-out="paying">₹0</strong></div>
  <div class="summary-line" data-row="balance"><span>Will be added to dues</span><strong class="text-bad" data-out="balance">₹0</strong></div>

  <?php if (!empty($gym['upi_id'])): ?>
    <div class="qr-box" data-upi-box hidden>
      <div class="qr" data-upi-qr></div>
      <div>
        <div class="strong">Scan to pay <span data-out="paying">₹0</span></div>
        <p class="small muted mt-1">Any UPI app works. The money goes straight to <strong><?= e($gym['upi_id']) ?></strong>.</p>
        <p class="small subtle mt-1">Check your UPI app or sound box, then save.</p>
      </div>
    </div>
  <?php else: ?>
    <div class="banner banner-info" data-upi-box hidden>
      <?= icon('qr-code') ?><div class="small"><?php if (App\Core\Auth::can('settings.manage')): ?>Add your UPI ID in <a href="<?= url('/settings#payments') ?>" class="strong">Settings</a><?php else: ?>Ask the owner to add the gym’s UPI ID in Settings<?php endif; ?> to show a ready-to-scan QR with the amount filled in.</div>
    </div>
  <?php endif; ?>
</div>
