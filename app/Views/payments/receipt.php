<?php
use App\Core\Auth;

/** @var array $payment @var array $member @var array $items @var array $gym @var ?string $collector @var ?string $voider @var bool $isNew @var bool $print @var bool $voice */
$void = $payment['status'] === 'void';
$first = first_name($member['name']);
$logo = photo_url('g/' . $gym['slug'] . '/image/logo', $gym['logo_path']);
$waText = 'Hi ' . $first . ', thank you for your payment at ' . $gym['name'] . '.' . "\n"
        . 'Receipt #' . $payment['receipt_no'] . ': ' . money($payment['amount']) . ' by ' . payment_method_label($payment['method']) . "\n"
        . ($member['expires_on'] ? 'Your plan is valid till ' . fmt_date($member['expires_on']) . "\n" : '')
        . ($member['due_amount'] > 0 ? 'Still to pay: ' . money($member['due_amount']) . "\n" : '')
        . 'Your page: ' . member_link($member);
$gst = $gym['gst_enabled'] && $gym['gstin'];
?>
<?php if ($isNew && $voice && !$void): ?><span hidden data-say-paid="<?= e(json_encode(['id' => (int) $payment['id'], 'name' => $first, 'amount' => (float) $payment['amount']])) ?>"></span><?php endif; ?>
<?php if ($print): ?><span hidden data-print-now></span><?php endif; ?>
<div class="page-head no-print">
  <div>
    <div class="crumbs"><a href="<?= url('/payments') ?>">Payments</a><?= icon('chevron-right') ?>Receipt #<?= (int) $payment['receipt_no'] ?></div>
    <h1><?= $isNew ? 'Payment saved' : 'Receipt #' . (int) $payment['receipt_no'] ?></h1>
    <?php if ($isNew): ?><p>Send it to <?= e($first) ?> on WhatsApp, or print it.</p><?php endif; ?>
  </div>
  <div class="page-actions">
    <a class="btn btn-wa" href="<?= e(wa_link($member['phone'], $waText)) ?>" target="_blank" rel="noopener"><?= icon('message-circle') ?> Send on WhatsApp</a>
    <button class="btn btn-secondary" type="button" data-print><?= icon('printer') ?> Print</button>
    <a class="btn btn-secondary" href="<?= url('/members/' . $member['id']) ?>"><?= icon('user') ?> <?= e($first) ?></a>
  </div>
</div>

<?php if ($isNew && !$void): ?>
  <div class="paid-hero no-print" data-confetti>
    <svg viewBox="0 0 46 46" aria-hidden="true"><circle cx="23" cy="23" r="23"/><path d="M13 24l7 7 13-15"/></svg>
    <div><b><?= money($payment['amount']) ?> received from <?= e($first) ?></b><span><?= $member['expires_on'] ? 'Plan valid till ' . fmt_date($member['expires_on']) . '. ' : '' ?>Receipt #<?= (int) $payment['receipt_no'] ?> is ready to send.</span></div>
  </div>
<?php endif; ?>
<article class="card receipt rise">
  <?php if ($void): ?><div class="void-ribbon">CANCELLED</div><?php endif; ?>
  <div class="receipt-in">
    <div class="row-between" style="align-items:flex-start">
      <div class="row" style="align-items:flex-start">
        <?php if ($logo): ?><img class="receipt-logo" src="<?= e($logo) ?>" alt=""><?php endif; ?>
        <div>
          <h2 style="font-size:17px"><?= e($gym['name']) ?></h2>
          <div class="small muted"><?= e(implode(', ', array_filter([$gym['address'], $gym['city']]))) ?></div>
          <div class="small muted"><?= e(fmt_phone($gym['phone'])) ?><?= $gst ? ' · GSTIN ' . e($gym['gstin']) : '' ?></div>
        </div>
      </div>
      <div style="text-align:right">
        <div class="small subtle"><?= $gst ? 'Tax receipt' : 'Receipt' ?></div>
        <div style="font-size:19px;font-weight:600" class="tnum">#<?= (int) $payment['receipt_no'] ?></div>
        <div class="small muted"><?= fmt_datetime($payment['paid_at']) ?></div>
      </div>
    </div>

    <hr>
    <div class="row">
      <?= avatar($member['name'], member_photo_url($member)) ?>
      <div><div class="medium"><?= e($member['name']) ?></div><div class="small muted"><?= e($member['member_code']) ?> · <?= e(fmt_phone($member['phone'])) ?></div></div>
    </div>

    <table>
      <thead><tr><th>For</th><th>Dates</th><th class="num">Amount</th></tr></thead>
      <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><span class="medium"><?= e($it['plan_name']) ?></span>
            <?php if ((float) $it['admission_fee'] > 0): ?><div class="small subtle">with <?= money($it['admission_fee']) ?> joining fee</div><?php endif; ?>
            <?php if ((float) $it['discount'] > 0): ?><div class="small subtle"><?= money($it['discount']) ?> off<?= $it['discount_reason'] ? ' (' . e($it['discount_reason']) . ')' : '' ?></div><?php endif; ?>
          </td>
          <td class="small"><?= fmt_date($it['start_date'], 'j M Y') ?> to <?= fmt_date($it['valid_till'], 'j M Y') ?></td>
          <td class="num"><?= money($it['applied']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$items): ?><tr><td colspan="3" class="subtle">Membership fee</td></tr><?php endif; ?>
      </tbody>
    </table>

    <div class="summary-total"><span class="medium">Received by <?= e(payment_method_label($payment['method'])) ?></span><span class="amt"><?= money($payment['amount']) ?></span></div>
    <?php if ($gst): $taxable = round((float) $payment['amount'] / 1.18, 2); $half = round(((float) $payment['amount'] - $taxable) / 2, 2); ?>
      <div class="summary-line"><span>Value before tax</span><strong><?= money($taxable) ?></strong></div>
      <div class="summary-line"><span>CGST 9% + SGST 9%</span><strong><?= money($half) ?> + <?= money($half) ?></strong></div>
    <?php endif; ?>
    <div class="summary-line"><span>Still to pay, as of today</span><strong class="<?= $member['due_amount'] > 0 ? 'text-bad' : 'text-good' ?>"><?= $member['due_amount'] > 0 ? money($member['due_amount']) : 'Nothing' ?></strong></div>
    <?php if ($member['expires_on']): ?><div class="summary-line"><span>Plan valid till</span><strong><?= fmt_date($member['expires_on']) ?></strong></div><?php endif; ?>

    <hr>
    <div class="row-between small subtle wrap"><span><?= $collector ? 'Taken by ' . e($collector) : 'Paid online, confirmed by itself' ?></span><span>Thank you for training with us</span></div>
    <?php if ($void): ?>
      <div class="banner banner-bad mt-2"><?= icon('ban') ?><div class="small"><strong>Cancelled</strong> by <?= e($voider ?? 'staff') ?> on <?= fmt_datetime($payment['voided_at']) ?>. Reason: <?= e($payment['void_reason']) ?></div></div>
    <?php endif; ?>
  </div>
</article>

<?php if (!$void && Auth::can('payments.void')): ?>
  <p class="no-print center mt-3">
    <button type="button" class="link-btn text-bad" data-modal-open="void-modal" data-action="<?= url('/payments/' . $payment['id'] . '/void') ?>"
            data-receipt="#<?= (int) $payment['receipt_no'] ?> · <?= e($member['name']) ?> · <?= e(money($payment['amount'])) ?>">Cancel this receipt</button>
  </p>
  <?php require APP_PATH . '/Views/payments/_void_modal.php'; ?>
<?php endif; ?>
