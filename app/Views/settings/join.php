<?php
/** @var array $gym @var string $joinUrl @var string $greeting */
$waJoin = wa_link($gym['phone'], 'JOIN');
?>
<div class="page-head">
  <div>
    <h1>Let new members join themselves</h1>
    <p>No forms for your staff to fill. <?php if ($auto): ?>People scan, take a selfie, and they’re in. Only a number you already have waits in <a href="<?= url('/requests') ?>">Join requests</a>.<?php else: ?>People scan, take a selfie, and the request lands in <a href="<?= url('/requests') ?>">Join requests</a>.<?php endif; ?></p>
  </div>
  <div class="page-actions">
    <a class="btn btn-primary" href="<?= url('/settings/join/poster') ?>" target="_blank"><?= icon('printer') ?> Print poster</a>
  </div>
</div>

<div class="grid grid-main">
  <div class="stack">
    <div class="card">
      <div class="card-head"><div><h2>Your joining link and QR</h2><p>Works on any phone. Free, unlimited.</p></div></div>
      <div class="card-body">
        <div class="row wrap" style="gap:24px;align-items:center">
          <div class="qr qr-lg" data-qr="<?= e($joinUrl) ?>"></div>
          <div style="flex:1;min-width:240px">
            <label class="label" for="join-url">Link</label>
            <div class="input-group mt-1">
              <input class="input" id="join-url" value="<?= e($joinUrl) ?>" readonly style="padding-left:13px;padding-right:90px">
              <button class="btn btn-sm btn-soft" type="button" data-copy="#join-url" style="position:absolute;right:5px;top:5px">Copy</button>
            </div>
            <div class="row wrap mt-2">
              <a class="btn btn-secondary btn-sm" href="<?= e($joinUrl) ?>" target="_blank"><?= icon('external-link') ?> Preview form</a>
              <a class="btn btn-wa btn-sm" href="https://wa.me/?text=<?= rawurlencode('Join ' . $gym['name'] . ': fill this quick form: ' . $joinUrl) ?>" target="_blank" rel="noopener"><?= icon('share-2') ?> Share on WhatsApp</a>
            </div>
            <p class="hint mt-2">Your gym code is <strong><?= e($gym['join_code']) ?></strong>.</p>
          </div>
        </div>
      </div>
    </div>

    <details class="card fold">
      <summary><div><b>Reply on WhatsApp by itself</b><p>When someone messages your gym, they get the joining link by itself. Free, set up once.</p></div><?= icon('chevron-down', 'tpl-chev') ?></summary>
      <div class="card-body">
        <ol class="howto" style="margin-bottom:14px">
          <li>Install <strong>WhatsApp Business</strong> (free) on your gym phone.</li>
          <li>Open <strong>Settings → Business tools → Greeting message</strong> and turn it on.</li>
          <li>Paste the message below and save.</li>
        </ol>
        <textarea class="textarea" id="greeting" rows="6" readonly><?= e($greeting) ?></textarea>
        <div class="row mt-2">
          <button class="btn btn-soft" type="button" data-copy="#greeting"><?= icon('copy') ?> Copy message</button>
          <a class="btn btn-ghost" href="<?= e($waJoin) ?>" target="_blank" rel="noopener"><?= icon('send') ?> Test it</a>
        </div>
        <p class="hint mt-2">The poster also has a “Message us” QR that opens WhatsApp with <strong>JOIN</strong> already typed. They only press send.</p>
      </div>
    </details>
  </div>

  <div class="card" style="align-self:start">
    <div class="card-head"><h2>How it works</h2></div>
    <div class="card-body">
      <div class="timeline" style="padding:0">
        <?php foreach ([
            ['Scan or message', 'They scan the poster or message your WhatsApp.'],
            ['Fill the form', 'Selfie, details, health info and plan, in 2 minutes.'],
            $auto ? ['They’re a member', 'Their card and personal page open straight away.'] : ['You approve', 'Their request appears in Join requests with a photo.'],
            ['They pay', 'By UPI from their page, or cash at the desk.'],
        ] as $i => [$t, $d]): ?>
          <div class="tl-item <?= $i === 0 ? 'is-current' : '' ?>"><span class="tl-dot"></span><div class="strong"><?= e($t) ?></div><div class="small muted"><?= e($d) ?></div></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
