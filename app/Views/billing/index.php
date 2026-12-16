<?php
/** @var array $gym @var ?array $plan @var array $plans @var array $history @var int $members @var ?int $daysLeft @var string $access @var ?string $end */
$support = (string) config('support_phone');
$payMsg = 'Hi, I want to renew ' . config('app_name') . ' for ' . $gym['name'] . ' (code ' . $gym['join_code'] . ').';
$statusLabel = match (true) {
    $access === 'readonly' => ['Ended', 'badge-expired', 'lock'],
    $access === 'grace'    => ['Grace period', 'badge-expiring', 'triangle-alert'],
    $gym['status'] === 'trial' => ['Free trial', 'badge-brand', 'sparkles'],
    default => ['Active', 'badge-active', 'circle-check'],
};
?>
<div class="page-head">
  <div><h1>My subscription</h1><p>Your <?= e(config('app_name')) ?> plan and payment history.</p></div>
</div>

<div class="grid grid-main">
  <div class="stack">
    <div class="card">
      <div class="card-body">
        <div class="row-between wrap">
          <div>
            <span class="badge <?= $statusLabel[1] ?>"><?= icon($statusLabel[2]) ?><?= e($statusLabel[0]) ?></span>
            <h2 class="mt-2" style="font-size:22px"><?= e($plan['name'] ?? 'No plan') ?> plan</h2>
            <p class="muted mt-1">
              <?php if ($daysLeft !== null && $daysLeft >= 0): ?>
                <?= $gym['status'] === 'trial' ? 'Trial ends' : 'Renews' ?> on <strong><?= fmt_date($end) ?></strong> · <?= $daysLeft ?> <?= plural($daysLeft, 'day') ?> left
              <?php else: ?>
                Ended on <strong><?= fmt_date($end) ?></strong>
              <?php endif; ?>
            </p>
          </div>
          <div style="text-align:right">
            <div class="stat-value" style="margin:0"><?= $plan ? money($plan['price_monthly']) : '—' ?></div>
            <div class="small subtle">per month</div>
          </div>
        </div>
        <?php if ($plan && $plan['max_members']): ?>
          <div class="mt-3">
            <div class="row-between small"><span class="muted">Members used</span><span class="strong"><?= $members ?> / <?= (int) $plan['max_members'] ?></span></div>
            <div class="setup-progress" style="margin-top:6px"><span style="width: <?= min(100, round($members / max(1, $plan['max_members']) * 100)) ?>%"></span></div>
          </div>
        <?php endif; ?>
      </div>
      <div class="card-foot row wrap">
        <span class="small muted">Pay in cash or UPI to the <?= e(config('app_name')) ?> team, and we’ll extend your plan the same day.</span>
        <?php if ($support): ?>
          <a class="btn btn-wa" style="margin-left:auto" href="<?= e(wa_link($support, $payMsg)) ?>" target="_blank" rel="noopener"><?= icon('message-circle') ?> Renew on WhatsApp</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><div><h2>Payment history</h2></div></div>
      <?php if (!$history): ?>
        <div class="empty" style="padding:28px"><?= illus('money') ?><h3>No payments yet</h3><p class="small">You’re on the free trial.</p></div>
      <?php else: ?>
        <div class="table-wrap mt-2">
          <table class="table table-cards">
            <thead><tr><th>Date</th><th>Period</th><th>Method</th><th class="num">Amount</th></tr></thead>
            <tbody>
              <?php foreach ($history as $h): ?>
                <tr>
                  <td class="cell-first strong"><?= fmt_date($h['created_at']) ?></td>
                  <td data-label="Period"><?= fmt_date($h['period_start'], 'j M') ?> → <?= fmt_date($h['period_end']) ?> (<?= (int) $h['months'] ?> mo)</td>
                  <td data-label="Method"><?= e(payment_method_label($h['method'])) ?></td>
                  <td class="num strong"><?= money($h['amount']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="stack">
    <?php foreach ($plans as $p): $isCurrent = $plan && (int) $plan['id'] === (int) $p['id']; ?>
      <div class="card" style="<?= $isCurrent ? 'border-color:var(--brand);box-shadow:0 0 0 4px var(--brand-ring)' : '' ?>">
        <div class="card-body">
          <div class="row-between"><h3><?= e($p['name']) ?></h3><?= $isCurrent ? '<span class="badge badge-brand">Current</span>' : '' ?></div>
          <div class="mt-1"><span style="font-size:24px;font-weight:700"><?= money($p['price_monthly']) ?></span><span class="subtle">/month</span></div>
          <p class="small muted mt-1"><?= e($p['description']) ?></p>
          <ul class="small ticks">
            <li><?= $p['max_members'] ? 'Up to ' . (int) $p['max_members'] . ' members' : 'Unlimited members' ?></li>
            <li><?= $p['max_staff'] ? (int) $p['max_staff'] . ' staff logins' : 'Unlimited staff logins' ?></li>
            <li>Every feature, including automation</li>
          </ul>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
