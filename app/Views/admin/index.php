<?php
/** @var array $gyms @var array $stats @var string $filter */
$tabs = ['all' => 'All', 'trial' => 'On trial', 'active' => 'Paying', 'due' => 'Due in 7 days', 'suspended' => 'Suspended'];
$badge = static function (array $g): string {
    return match (true) {
        $g['status'] === 'suspended' => '<span class="badge badge-expired">' . icon('ban') . 'Suspended</span>',
        $g['access'] === 'readonly'  => '<span class="badge badge-expired">' . icon('lock') . 'Ended</span>',
        $g['access'] === 'grace'     => '<span class="badge badge-expiring">' . icon('triangle-alert') . 'Grace</span>',
        $g['status'] === 'trial'     => '<span class="badge badge-brand">' . icon('sparkles') . 'Trial</span>',
        default                      => '<span class="badge badge-active">' . icon('circle-check') . 'Paying</span>',
    };
};
?>
<div class="page-head">
  <div><h1>Your gyms</h1><p>Every gym on <?= e(config('app_name')) ?>. Collect renewals in cash or UPI and record them here.</p></div>
</div>

<?php foreach ($forgot as $f): ?>
  <div class="banner banner-warn mb-3"><?= icon('key') ?>
    <div><strong><?= e($f['name']) ?></strong> (<?= e($f['gym_name']) ?>) forgot their password <?= e(time_ago($f['asked_at'])) ?>.</div>
    <form method="post" action="<?= url('/admin/gyms/' . $f['gym_id'] . '/login-link') ?>" target="_blank" style="margin-left:auto"><?= csrf_field() ?><button class="btn btn-sm btn-wa" type="submit"><?= icon('message-circle') ?> Send new link</button></form>
  </div>
<?php endforeach; ?>

<section class="card stats mb-3">
  <div class="stat"><div class="stat-top"><span class="stat-label">Gyms</span><span class="stat-icon"><?= icon('building-2') ?></span></div>
    <div class="stat-value"><?= $stats['total'] ?></div><div class="stat-meta"><?= $stats['trial'] ?> on trial · <?= $stats['paying'] ?> paying</div></div>
  <div class="stat"><div class="stat-top"><span class="stat-label">Monthly recurring</span><span class="stat-icon"><?= icon('repeat') ?></span></div>
    <div class="stat-value"><?= money($stats['mrr']) ?></div><div class="stat-meta">From paying gyms</div></div>
  <div class="stat"><div class="stat-top"><span class="stat-label">Collected this month</span><span class="stat-icon"><?= icon('wallet') ?></span></div>
    <div class="stat-value"><?= money($stats['month']) ?></div><div class="stat-meta">Cash + UPI recorded</div></div>
  <a class="stat" href="<?= url('/admin', ['filter' => 'due']) ?>"><div class="stat-top"><span class="stat-label">Renewals due</span><span class="stat-icon"><?= icon('clock') ?></span></div>
    <div class="stat-value"><?= $stats['due'] ?></div><div class="stat-meta">Trials or plans ending within 7 days</div></a>
</section>

<div class="card">
  <div class="toolbar">
    <nav class="tabs">
      <?php foreach ($tabs as $k => $lbl): ?>
        <a class="tab <?= $filter === $k ? 'is-active' : '' ?>" href="<?= url('/admin', ['filter' => $k === 'all' ? null : $k]) ?>"><?= e($lbl) ?></a>
      <?php endforeach; ?>
    </nav>
    <span class="small subtle" style="margin-left:auto"><?= number_format($stats['members']) ?> members across all gyms</span>
  </div>
  <?php if (!$gyms): ?>
    <div class="empty"><?= illus('gym') ?><h3>No gyms here</h3><p>When gym owners sign up at <?= e(full_url('/signup')) ?>, they appear here.</p></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table table-cards">
        <thead><tr><th>Gym</th><th>Owner</th><th>Status</th><th>Plan</th><th>Ends</th><th class="num">Members</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($gyms as $g): ?>
            <tr>
              <td class="cell-first">
                <div class="cell-member">
                  <?= avatar($g['name'], null) ?>
                  <div><a class="name" href="<?= url('/admin/gyms/' . $g['id']) ?>"><?= e($g['name']) ?></a><div class="sub"><?= e($g['city'] ?: '—') ?> · joined <?= fmt_date($g['created_at'], 'j M Y') ?></div></div>
                </div>
              </td>
              <td data-label="Owner"><?= e($g['owner_name']) ?><div class="small subtle"><?= e(fmt_phone($g['phone'])) ?></div></td>
              <td><?= $badge($g) ?></td>
              <td data-label="Plan"><?= e($g['plan_name'] ?? '—') ?></td>
              <td data-label="Ends" class="nowrap"><?= fmt_date($g['period_end']) ?><div class="small <?= ($g['days_left'] ?? 99) <= 7 ? 'text-bad strong' : 'subtle' ?>"><?= e(relative_day($g['period_end'])) ?></div></td>
              <td class="num"><?= (int) $g['members'] ?></td>
              <td><div class="table-actions">
                <a class="btn btn-sm btn-wa" aria-label="Message the owner on WhatsApp" title="Message the owner on WhatsApp" href="<?= e(wa_link($g['phone'], 'Namaste ' . first_name($g['owner_name']) . ' 🙏')) ?>" target="_blank" rel="noopener"><?= icon('message-circle') ?></a>
                <a class="btn btn-sm btn-secondary" href="<?= url('/admin/gyms/' . $g['id']) ?>">Open</a>
              </div></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
