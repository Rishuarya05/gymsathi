<?php /** @var array $gym @var array $screen @var string $joinUrl */ ?>
<div class="tv" data-tv="<?= e(App\Core\Request::path() . '/live') ?>">
  <header class="tv-top"><b><?= e($gym['name']) ?></b><span class="tv-clock" data-clock><?= date('g:i a') ?></span></header>
  <section class="tv-main">
    <div class="tv-card tv-big"><span class="tv-l">In the gym now</span><span class="tv-n" data-k="in"><?= (int) $screen['in'] ?></span><span class="tv-s"><span data-k="visits"><?= (int) $screen['visits'] ?></span> visits today</span></div>
    <div class="tv-card"><span class="tv-l">Welcome</span><ul class="tv-list" data-k="welcome"><?php foreach ($screen['welcome'] as $n): ?><li><?= e($n) ?></li><?php endforeach; ?></ul></div>
    <div class="tv-card"><span class="tv-l">Most visits this month</span><ol class="tv-list" data-k="regulars"><?php foreach ($screen['regulars'] as $r): ?><li><?= e($r['name']) ?> <small><?= (int) $r['n'] ?> days</small></li><?php endforeach; ?></ol></div>
    <div class="tv-card"><span class="tv-l">Today</span><ul class="tv-list" data-k="today">
      <?php foreach ($screen['birthdays'] as $b): ?><li>Happy birthday, <?= e($b) ?>!</li><?php endforeach; ?>
      <?php foreach ($screen['classes'] as $c): ?><li><?= e($c['name']) ?> <small><?= e($c['at']) ?></small></li><?php endforeach; ?>
      <?php foreach ($screen['offers'] as $o): ?><li><?= e($o['what']) ?> <small><?= e($o['name']) ?></small></li><?php endforeach; ?>
    </ul></div>
    <div class="tv-card tv-join"><div class="qr" data-qr="<?= e($joinUrl) ?>"></div><span>Bring a friend. Scan to join.</span></div>
  </section>
</div>

