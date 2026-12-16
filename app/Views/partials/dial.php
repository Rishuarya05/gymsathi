<?php
/**
 * The gym's day as a 24-hour dial: one bar for each hour (how many usually come then), a hand for now,
 * and the number of people inside in the middle.
 * @var array $hours hour => usual visits @var int $inside
 */
$top = max([...array_values($hours), 0]) ?: 1;
$peak = $hours ? array_search(max($hours), $hours, true) : -1;
$nowDeg = ((int) date('G') + (int) date('i') / 60) * 15;
$at = static fn(int $h): string => date('g a', mktime($h, 0, 0));
?>
<svg class="dial" viewBox="0 0 260 260" role="img" aria-label="<?= $inside ?> in the gym now<?= $hours ? '. Busiest around ' . $at((int) $peak) : '' ?>">
  <?php for ($h = 0; $h < 24; $h++): $v = (float) ($hours[$h] ?? 0); $len = 5 + $v / $top * 44; ?>
    <line class="b<?= $h === $peak ? ' is-peak' : '' ?>" x1="130" x2="130" y1="62" y2="<?= round(62 - $len, 1) ?>" style="--h:<?= $h ?>"><title><?= $at($h) ?>: usually <?= round($v, 1) ?> visits</title></line>
  <?php endfor; ?>
  <circle class="core" cx="130" cy="130" r="60"/>
  <g class="hand" style="--now:<?= round($nowDeg, 1) ?>deg"><line x1="130" x2="130" y1="72" y2="30"/><circle class="pulse" cx="130" cy="28" r="4.5"/><circle cx="130" cy="28" r="4.5"/></g>
  <text class="n" x="130" y="137" data-live="in"><?= $inside ?></text>
  <text class="s" x="130" y="157">in the gym now</text>
</svg>
