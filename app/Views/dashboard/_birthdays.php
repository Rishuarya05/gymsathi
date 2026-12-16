<?php /** @var array $birthdays @var array $gym */ ?>
<div class="list">
  <?php if (!$birthdays): ?><p class="small subtle" style="padding:8px 10px">None this week.</p><?php endif; ?>
  <?php foreach ($birthdays as $m): ?>
    <div class="list-item">
      <?= avatar($m['name'], member_photo_url($m), 'sm') ?>
      <span class="list-main"><a class="list-title" href="<?= url('/members/' . $m['id']) ?>"><?= e($m['name']) ?></a><span class="list-sub"><?= $m['in_days'] === 0 ? 'Today' : fmt_date(add_days(today(), $m['in_days']), 'D, j M') ?>, turns <?= $m['turns'] ?></span></span>
      <?php if ($m['in_days'] === 0 && App\Core\Auth::can('reminders.send')): ?><a class="btn btn-wa btn-sm" target="_blank" rel="noopener" href="<?= e(wa_link($m['phone'], 'Happy birthday ' . first_name($m['name']) . '! 🎂 Have a strong and healthy year ahead. From everyone at ' . $gym['name'] . '.')) ?>">Wish</a><?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
