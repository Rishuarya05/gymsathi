<?php
/** One subject at a time. @var array $gym @var string $show @var array $s */
use App\Services\Insights;

$subjects = ['money' => 'Money', 'members' => 'Members', 'visits' => 'Visits', 'next' => 'Coming up'];
$diff = $s['last_same'] > 0 ? (int) round(($s['month'] - $s['last_same']) / $s['last_same'] * 100) : null;
$hr = static fn(int $x): string => date('g a', mktime($x, 0, 0));
?>
<div class="page-head">
  <div><h1>How it is going</h1><p>Pick a subject. Each one tells you one thing.</p></div>
  <nav class="tabs" aria-label="Subject"><?php foreach ($subjects as $k => $l): ?><a class="tab <?= $show === $k ? 'is-active' : '' ?>" href="<?= url('/overview', ['show' => $k === 'money' ? null : $k]) ?>"><?= $l ?></a><?php endforeach; ?></nav>
</div>

<?php if ($show === 'money'): ?>
  <div class="three">
    <div class="fig"><b data-countup><?= money($s['month']) ?></b><span>came in this month</span><?php if ($diff !== null): ?><small class="<?= $diff >= 0 ? 'text-good' : 'text-bad' ?>"><?= abs($diff) ?>% <?= $diff >= 0 ? 'more' : 'less' ?> than last month by this day</small><?php endif; ?></div>
    <a class="fig" href="<?= url('/expenses') ?>"><b data-countup><?= money($s['month_out']) ?></b><span>spent this month</span></a>
    <div class="fig"><b class="<?= $s['month_profit'] < 0 ? 'text-bad' : '' ?>" data-countup><?= money($s['month_profit']) ?></b><span>left over</span></div>
  </div>
  <section class="card" data-tabs>
    <div class="card-head"><div><h2>Money received</h2><p data-tab-note><?= money(array_sum(array_column($daily, 'total'))) ?> in the last 30 days</p></div>
      <div class="tabs" role="tablist"><button class="tab" type="button" role="tab" aria-selected="true" data-tab="c-daily" data-note="<?= e(money(array_sum(array_column($daily, 'total')))) ?> in the last 30 days">By day</button><button class="tab" type="button" role="tab" aria-selected="false" data-tab="c-monthly" data-note="<?= e(money(array_sum(array_column($monthly, 'total')))) ?> in the last 12 months">By month</button></div></div>
    <div class="card-body">
      <div id="c-daily"><?php $points = $daily; $chartId = 'ch-daily'; $per = 'day'; $what = 'money'; $aria = 'Money received on each of the last 30 days'; require APP_PATH . '/Views/partials/column_chart.php'; ?></div>
      <div id="c-monthly" hidden><?php $points = $monthly; $chartId = 'ch-monthly'; $per = 'month'; $what = 'money'; $aria = 'Money received in each of the last 12 months'; require APP_PATH . '/Views/partials/column_chart.php'; ?></div>
    </div>
  </section>
  <?php if ($methods): $sum = array_sum($methods); ?>
  <section class="card"><div class="card-head"><div><h2>How members paid this month</h2></div></div><div class="card-body"><div class="hbars">
    <?php foreach (array_slice($methods, 0, 5, true) as $k => $v): ?><div><div class="hbar-top"><span><?= e(payment_method_label($k)) ?></span><b><?= money($v) ?></b></div><div class="hbar-track"><span style="width:<?= round($v / $sum * 100, 1) ?>%"></span></div></div><?php endforeach; ?>
  </div></div></section>
  <?php endif; ?>

<?php elseif ($show === 'members'): ?>
  <div class="three">
    <a class="fig" href="<?= url('/members', ['filter' => 'active']) ?>"><b data-countup><?= $s['active'] ?></b><span>have a running plan</span></a>
    <div class="fig"><b data-countup><?= $s['joined'] ?></b><span>joined this month</span></div>
    <a class="fig" href="<?= url('/members', ['filter' => 'expired']) ?>"><b data-countup><?= $s['lapsed'] ?></b><span>did not renew in the last 30 days</span></a>
  </div>
  <section class="card"><div class="card-head"><div><h2>Which plans they have</h2><p>Running plans only</p></div></div><div class="card-body">
    <?php $total = max(1, array_sum(array_column($mix, 'n'))); if (!$mix): ?><p class="muted">No running plans yet.</p><?php endif; ?>
    <div class="hbars"><?php foreach ($mix as $m): ?><div><div class="hbar-top"><span><?= e($m['name']) ?></span><b><?= (int) $m['n'] ?></b></div><div class="hbar-track"><span style="width:<?= round($m['n'] / $total * 100, 1) ?>%"></span></div></div><?php endforeach; ?></div>
  </div></section>
  <section class="card"><div class="card-head"><div><h2>Regulars who stopped coming</h2><p>Their plan is running, but nobody has seen them for over a week</p></div></div>
    <div class="list">
      <?php if (!$slipping): ?><p class="muted" style="padding:10px 14px 16px">Nobody right now.</p><?php endif; ?>
      <?php foreach ($slipping as $m): ?><div class="list-item"><?= avatar($m['name'], member_photo_url($m)) ?><span class="list-main"><a class="list-title" href="<?= url('/members/' . $m['id']) ?>"><?= e($m['name']) ?></a><span class="list-sub">Last came <?= $m['away'] ?> days ago</span></span><a class="btn btn-wa" target="_blank" rel="noopener" href="<?= e(wa_link($m['phone'], Insights::slippingText($gym, $m))) ?>"><?= icon('message-circle') ?> Ask on WhatsApp</a></div><?php endforeach; ?>
    </div></section>

<?php elseif ($show === 'visits'): $peak = $hours ? (int) array_search(max($hours), $hours, true) : null; ?>
  <section class="hello is-wide" data-part="day">
    <div><h1><?= $s['visits'] ?> <?= plural($s['visits'], 'visit') ?> today</h1><p class="hello-sub"><?= $peak !== null ? 'Your gym is busiest from ' . $hr($peak) . ' to ' . $hr($peak + 1) . '. Each bar is one hour of the day; the red hand is now.' : 'Each bar is one hour of the day. They grow after the first few days of visits.' ?></p></div>
    <?php $inside = (int) $s['inside']; require APP_PATH . '/Views/partials/dial.php'; ?>
  </section>
  <section class="card"><div class="card-head"><div><h2>Visits, day by day</h2><p><?= array_sum(array_column($visits, 'total')) ?> in the last 30 days</p></div></div><div class="card-body"><?php $points = $visits; $chartId = 'ch-visits'; $per = 'day'; $what = 'visit'; $aria = 'Visits on each of the last 30 days'; require APP_PATH . '/Views/partials/column_chart.php'; ?></div></section>
  <section class="card"><div class="card-head"><div><h2>Who came today</h2></div></div><div class="list">
    <?php if (!$here): ?><p class="muted" style="padding:10px 14px 16px">Nobody yet.</p><?php endif; ?>
    <?php foreach ($here as $m): ?><a class="list-item" href="<?= url('/members/' . $m['member_id']) ?>"><?= avatar($m['name'], member_photo_url($m)) ?><span class="list-main"><span class="list-title"><?= e($m['name']) ?></span></span><span class="muted"><?= date('g:i a', strtotime($m['checked_in_at'])) ?></span></a><?php endforeach; ?>
  </div></section>

<?php else: ?>
  <section class="card card-body">
    <h2>Money likely to come in the next 30 days</h2>
    <div class="big-num" data-countup><?= money($forecast['likely'] + $forecast['dues']) ?></div>
    <p class="muted"><?= $forecast['plans'] ?> <?= plural($forecast['plans'], 'plan') ?> will end, worth <?= money($forecast['worth']) ?>.<?= $forecast['rate'] !== null ? ' About ' . $forecast['rate'] . ' of 100 members usually renew here.' : '' ?> Dues left to collect: <?= money($forecast['dues']) ?>. This is an estimate.</p>
  </section>
  <section class="card"><div class="card-head"><div><h2>Birthdays in the next 7 days</h2></div></div><?php require APP_PATH . '/Views/dashboard/_birthdays.php'; ?></section>
<?php endif; ?>
