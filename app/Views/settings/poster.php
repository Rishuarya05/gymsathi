<?php /** @var array $gym @var string $joinUrl */ $logo = photo_url('g/' . $gym['slug'] . '/image/logo', $gym['logo_path']); ?>
<div class="sheet-bar no-print">
  <a class="btn btn-ghost" href="<?= url('/settings/join') ?>"><?= icon('arrow-left') ?> Back</a>
  <span class="small">A4 poster. Prints well in colour or black and white.</span>
  <button class="btn btn-primary" type="button" data-print><?= icon('printer') ?> Print</button>
</div>
<div class="poster">
  <div class="poster-top">
    <?= $logo ? '<img class="poster-logo" src="' . e($logo) . '" alt="">' : '<span class="poster-logo">' . e(initials($gym['name'])) . '</span>' ?>
    <div><div class="poster-gym"><?= e($gym['name']) ?></div><div class="poster-city"><?= e($gym['city'] ?: '') ?></div></div>
  </div>
  <h1 class="poster-title">Join in 2 minutes</h1>
  <p class="poster-sub">Scan with your phone camera and fill the form. No app needed.</p>
  <div class="poster-qr"><div class="qr" data-qr="<?= e($joinUrl) ?>"></div></div>
  <div class="poster-steps"><div><span>1</span>Scan the code</div><div><span>2</span>Fill the form</div><div><span>3</span>Pay by UPI or at the desk</div></div>
  <div class="poster-alt">
    <div class="qr" data-qr="<?= e(wa_link($gym['phone'], 'JOIN')) ?>"></div>
    <div><strong>Prefer WhatsApp?</strong><br>Scan this, or send <strong>JOIN</strong> to <?= e(fmt_phone($gym['phone'])) ?></div>
  </div>
  <div class="poster-foot">Made with <?= e(config('app_name')) ?></div>
</div>
