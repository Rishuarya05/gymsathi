<?php
/** @var string $ym @var array $r @var ?array $next @var array $gym */
$t = $r['totals'];
$p = $r['prev'];
$path = '/reports';
$change = static function (float $now, float $before): string {
    if ($before <= 0) {
        return '';
    }
    $d = (int) round(($now - $before) / $before * 100);
    return '<span class="' . ($d >= 0 ? 'up' : 'down') . '">' . ($d >= 0 ? '▲' : '▼') . ' ' . abs($d) . '%</span> from last month';
};
$month = date('F Y', strtotime($r['from']));
?>
<div class="page-head">
  <div><h1>Month by month</h1><p><?= e($gym['name']) ?>, <?= $month ?><?= $ym === date('Y-m') ? ', so far' : '' ?>. Everything on one page, ready to print or send to your accountant.</p></div>
  <div class="page-actions no-print">
    <?php require APP_PATH . '/Views/money/_month.php'; ?>
    <a class="btn btn-secondary" href="<?= url('/reports/excel', ['month' => $ym]) ?>"><?= icon('download') ?> Excel</a>
    <button class="btn btn-secondary" type="button" data-print><?= icon('printer') ?> Print</button>
  </div>
</div>

<section class="kpis rise mb-3">
  <div class="kpi"><span class="kpi-l"><?= icon('indian-rupee') ?> Came in</span><span class="kpi-v" data-countup><?= money($t['in']) ?></span><span class="kpi-m"><?= $change($t['in'], $p['in']) ?: 'Fees and shop' ?></span></div>
  <div class="kpi"><span class="kpi-l"><?= icon('arrow-down') ?> Spent</span><span class="kpi-v"><?= money($t['out']) ?></span><span class="kpi-m"><?= $change($t['out'], $p['out']) ?: 'All expenses' ?></span></div>
  <div class="kpi"><span class="kpi-l"><?= icon('trending-up') ?> Profit</span><span class="kpi-v <?= $t['profit'] < 0 ? 'text-bad' : '' ?>"><?= money($t['profit']) ?></span><span class="kpi-m"><?= $change($t['profit'], $p['profit']) ?: 'Came in minus spent' ?></span></div>
  <div class="kpi"><span class="kpi-l"><?= icon('user-plus') ?> New members</span><span class="kpi-v"><?= (int) $r['joined'] ?></span><span class="kpi-m"><?= (int) $r['renewed'] ?> renewed, <?= (int) $r['left'] ?> did not</span></div>
  <div class="kpi"><span class="kpi-l"><?= icon('door-open') ?> Visits</span><span class="kpi-v"><?= (int) $r['visits'] ?></span><span class="kpi-m">Counted in the month</span></div>
</section>

<div class="grid grid-2">
  <section class="card">
    <div class="card-head"><div><h2>Money in</h2></div></div>
    <div class="card-body">
      <div class="summary-line"><span>Membership fees</span><strong><?= money($t['fees']) ?></strong></div>
      <div class="summary-line"><span>Shop sales</span><strong><?= money($t['sales']) ?></strong></div>
      <?php foreach ($r['methods'] as $m => $a): ?><div class="summary-line"><span>By <?= e(payment_method_label($m)) ?></span><strong><?= money($a) ?></strong></div><?php endforeach; ?>
      <div class="summary-total"><span class="medium">Total</span><span class="amt"><?= money($t['in']) ?></span></div>
      <?php if ($r['tax']): ?>
        <div class="summary-line mt-2"><span>Value before GST</span><strong><?= money($r['tax']['taxable']) ?></strong></div>
        <div class="summary-line"><span>CGST 9%</span><strong><?= money($r['tax']['cgst']) ?></strong></div>
        <div class="summary-line"><span>SGST 9%</span><strong><?= money($r['tax']['sgst']) ?></strong></div>
      <?php endif; ?>
      <?php if ((int) $r['voided']['n'] > 0): ?><p class="small text-warn mt-2"><?= (int) $r['voided']['n'] ?> <?= plural((int) $r['voided']['n'], 'receipt') ?> cancelled this month, <?= money($r['voided']['total']) ?>. <a href="<?= url('/activity', ['show' => 'check']) ?>">See why</a></p><?php endif; ?>
    </div>
  </section>
  <section class="card">
    <div class="card-head"><div><h2>Money out</h2></div></div>
    <div class="card-body">
      <?php if (!$r['expenses']): ?><p class="small subtle">No expenses entered. <a href="<?= url('/expenses') ?>">Add them</a> to see real profit.</p><?php endif; ?>
      <?php foreach ($r['expenses'] as $e): ?><div class="summary-line"><span><?= e($e['category']) ?></span><strong><?= money($e['total']) ?></strong></div><?php endforeach; ?>
      <div class="summary-total"><span class="medium">Total</span><span class="amt"><?= money($t['out']) ?></span></div>
    </div>
  </section>
  <section class="card">
    <div class="card-head"><div><h2>Plans sold</h2></div></div>
    <div class="table-wrap mt-2"><table class="table">
      <thead><tr><th>Plan</th><th class="num">Sold</th><th class="num">Discount</th><th class="num">Billed</th></tr></thead>
      <tbody><?php foreach ($r['plans'] as $pl): ?><tr><td><?= e($pl['plan_name']) ?></td><td class="num"><?= (int) $pl['n'] ?></td><td class="num"><?= money($pl['off']) ?></td><td class="num"><?= money($pl['total']) ?></td></tr><?php endforeach; ?>
      <?php if (!$r['plans']): ?><tr><td colspan="4" class="subtle">None this month.</td></tr><?php endif; ?></tbody></table></div>
  </section>
  <section class="card">
    <div class="card-head"><div><h2>Taken by each person</h2></div></div>
    <div class="table-wrap mt-2"><table class="table">
      <thead><tr><th>Who</th><th class="num">Payments</th><th class="num">Amount</th></tr></thead>
      <tbody><?php foreach ($r['staff'] as $s): ?><tr><td><?= e($s['name']) ?></td><td class="num"><?= (int) $s['n'] ?></td><td class="num"><?= money($s['total']) ?></td></tr><?php endforeach; ?>
      <?php if (!$r['staff']): ?><tr><td colspan="3" class="subtle">No payments.</td></tr><?php endif; ?></tbody></table></div>
  </section>
</div>

<?php if ($next): ?>
<section class="card card-body mt-3 no-print">
  <h2>Next 30 days</h2>
  <p class="muted mt-1"><?= $next['plans'] ?> <?= plural($next['plans'], 'plan') ?> end, worth <?= money($next['worth']) ?>.<?= $next['rate'] !== null ? ' About ' . $next['rate'] . '% of members usually renew here, so expect around ' . money($next['likely']) . '.' : '' ?> Dues still to collect: <?= money($next['dues']) ?>.</p>
</section>
<?php endif; ?>
