<?php
/**
 * Columns over time, with a number on hover and the same data as a table.
 *
 * @var array  $points  [['day' => 'Y-m-d', 'total' => number], …] oldest first
 * @var string $chartId
 * @var string $per     'day' or 'month'
 * @var string $what    'money' or the word for a count, e.g. 'visit'
 * @var string $aria    what the chart shows, in words
 */
$max = (float) max(array_column($points, 'total') ?: [0]);
$isMoney = $what === 'money';
$target = $max > 0 ? $max / 3 : ($isMoney ? 1000 : 2);
$mag = 10 ** floor(log10(max($target, 1)));
$step = $mag * 10;
foreach ($isMoney ? [1, 2, 2.5, 5, 10] : [1, 2, 5, 10] as $f) {
    if ($f * $mag >= $target) {
        $step = $f * $mag;
        break;
    }
}
$top = max($step * 2, ceil($max / $step) * $step);
$show = static fn(float $v): string => $isMoney ? money($v) : (int) $v . ' ' . plural((int) $v, $what);
$axis = static fn(float $v): string => !$isMoney ? (string) (int) $v
    : ($v >= 1e5 ? '₹' . rtrim(rtrim(number_format($v / 1e5, 1), '0'), '.') . 'L' : ($v >= 1e3 ? '₹' . rtrim(rtrim(number_format($v / 1e3, 1), '0'), '.') . 'K' : '₹' . (int) $v));
$long = static fn(string $d): string => $per === 'month' ? date('F Y', strtotime($d)) : date('D, j M', strtotime($d));
$n = count($points);
$last = $n - 1;
$every = $per === 'month' ? 1 : max(1, (int) ceil($n / 6));
?>
<div class="chart" id="<?= e($chartId) ?>">
  <div role="img" aria-label="<?= e($aria) ?>">
    <div class="cols">
      <?php for ($t = 0.0; $t <= $top + .001; $t += $step): ?><div class="cols-grid" style="--p:<?= round($t / $top * 100, 2) ?>"><span><?= e($axis($t)) ?></span></div><?php endfor; ?>
      <div class="cols-in">
        <?php foreach ($points as $i => $p): ?>
          <div class="col<?= $i === $last ? ' is-now' : '' ?>" style="--v:<?= round($p['total'] / $top * 100, 2) ?>;--i:<?= $i ?>" data-value="<?= e($show((float) $p['total'])) ?>" data-label="<?= e($long($p['day']) . ($i === $last ? ($per === 'month' ? ', so far' : ', today') : '')) ?>"><?php if ($p['total'] > 0): ?><i></i><?php endif; ?></div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="cols-x">
      <?php foreach ($points as $i => $p): ?><span class="is-wide"><?= ($last - $i) % $every === 0 ? ($per === 'month' ? date('M', strtotime($p['day'])) : date('j M', strtotime($p['day']))) : '' ?></span><?php endforeach; ?>
    </div>
  </div>
  <div class="chart-tip" aria-hidden="true"></div>
</div>
<details class="as-table">
  <summary>Show as a table</summary>
  <div class="table-wrap" style="max-height:240px;overflow:auto">
    <table class="table"><thead><tr><th><?= $per === 'month' ? 'Month' : 'Day' ?></th><th class="num"><?= $isMoney ? 'Received' : ucfirst($what) . 's' ?></th></tr></thead>
      <tbody><?php foreach (array_reverse($points) as $p): ?><tr><td><?= $long($p['day']) ?></td><td class="num"><?= $isMoney ? money($p['total']) : (int) $p['total'] ?></td></tr><?php endforeach; ?></tbody></table>
  </div>
</details>
