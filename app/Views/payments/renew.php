<?php
/** @var array $member @var array $plans @var array $gym @var string $defaultStart @var bool $chargeAdmission @var ?int $selectedPlan @var array $offers @var int $limit @var array $fill */
$s = member_status($member);
?>
<div class="page-head">
  <div>
    <div class="crumbs"><a href="<?= url('/members') ?>">Members</a><?= icon('chevron-right') ?><a href="<?= url('/members/' . $member['id']) ?>"><?= e($member['name']) ?></a><?= icon('chevron-right') ?><?= $s['key'] === 'new' ? 'Start plan' : 'Renew' ?></div>
    <h1><?= $s['key'] === 'new' ? 'Start a plan' : 'Renew membership' ?></h1>
  </div>
</div>

<?php if (!$plans): ?>
  <div class="card empty">
    <?= illus('gym') ?>
    <h3>Create a plan first</h3>
    <p>Plans are what you sell: Monthly, Quarterly, Yearly and so on.</p>
    <a class="btn btn-primary" href="<?= url('/plans') ?>">Go to plans</a>
  </div>
<?php else: ?>
<form method="post" action="<?= url('/members/' . $member['id'] . '/renew') ?>" novalidate
      data-billing data-prev-due="<?= e((float) $member['due_amount']) ?>"
      data-upi="<?= e($gym['upi_id'] ?? '') ?>" data-payee="<?= e($gym['upi_name'] ?: $gym['name']) ?>"
      data-note="<?= e('Renewal ' . $member['member_code']) ?>">
  <?= csrf_field() ?>
  <div class="grid grid-main">
    <div class="card">
      <div class="card-body">
        <div class="row mb-3">
          <?= avatar($member['name'], member_photo_url($member), 'lg') ?>
          <div>
            <div class="strong" style="font-size:16px"><?= e($member['name']) ?></div>
            <div class="small subtle"><?= e($member['member_code']) ?> ·
              <span><?= !$member['expires_on'] ? 'No plan yet' : ($s['key'] === 'expired' ? 'Ended ' : 'Valid till ') . fmt_date($member['expires_on']) ?></span><?php if ($member['due_amount'] > 0): ?> · <span>Owes <?= money($member['due_amount']) ?></span><?php endif; ?>
            </div>
          </div>
          <span style="margin-left:auto"><?= status_badge($member) ?></span>
        </div>
        <?php if ($s['key'] === 'active' || $s['key'] === 'expiring'): ?>
          <div class="banner banner-info mb-3" style="margin-top:0"><?= icon('info') ?><div class="small">Their plan is still running, so the new one starts the day after it ends. No day is lost.</div></div>
        <?php endif; ?>
        <?php $showSkip = false; require APP_PATH . '/Views/partials/billing_fields.php'; ?>
      </div>
    </div>
    <div>
      <div class="card summary" data-summary-card>
        <div class="card-head"><h2>Summary</h2></div>
        <div class="card-body">
          <?php $prevDue = (float) $member['due_amount']; require APP_PATH . '/Views/partials/billing_summary.php'; ?>
          <button class="btn btn-primary btn-lg btn-block mt-3" type="submit"><?= icon('check') ?> Save</button>
          <button class="btn btn-secondary btn-block mt-1" type="submit" name="then" value="print"><?= icon('printer') ?> Save and print receipt</button>
          <a class="btn btn-ghost btn-block mt-1" href="<?= url('/members/' . $member['id']) ?>">Cancel</a>
        </div>
      </div>
    </div>
  </div>
</form>
<?php endif; ?>
