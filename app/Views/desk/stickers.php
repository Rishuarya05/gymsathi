<?php /** @var array $rows @var array $gym */ ?>
<div class="sheet-bar no-print"><span><?= count($rows) ?> stickers. Print on A4, cut and stick one on each machine.</span><button class="btn btn-primary" type="button" data-print><?= icon('printer') ?> Print</button></div>
<div class="stickers">
  <?php foreach ($rows as $m): ?>
    <div class="sticker">
      <div class="qr" data-qr="<?= e(full_url('/fix/' . $m['code'])) ?>"></div>
      <div><b><?= e($m['name']) ?></b><span>Not working? Scan and tell us.</span><small><?= e($gym['name']) ?></small></div>
    </div>
  <?php endforeach; ?>
</div>
