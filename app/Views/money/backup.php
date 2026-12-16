<?php /** @var array $files */ ?>
<div class="page-head">
  <div><h1>Excel download</h1><p>All your data is yours. Download it any time as one Excel file: members, plans, payments, expenses and visits.</p></div>
  <div class="page-actions"><a class="btn btn-primary" href="<?= url('/backup/now') ?>"><?= icon('download') ?> Download Excel now</a></div>
</div>
<div class="grid grid-main">
  <section class="card">
    <div class="card-head"><div><h2>Saved every day by itself</h2><p>A copy is made each day and the last 7 days are kept. Photos are not included, so the files stay small.</p></div></div>
    <?php if (!$files): ?><div class="empty empty-sm"><p>The first copy is made today.</p></div><?php else: ?>
    <div class="list mt-2">
      <?php foreach ($files as $f): ?>
        <a class="list-item" href="<?= url('/backup/' . $f['day']) ?>"><span class="ico ico-sm good"><?= icon('file-text') ?></span>
          <span class="list-main"><span class="list-title"><?= fmt_date($f['day'], 'l, j F Y') ?></span><span class="list-sub"><?= max(1, round($f['size'] / 1024)) ?> KB</span></span>
          <span class="btn btn-secondary btn-sm"><?= icon('download') ?> Download</span></a>
      <?php endforeach; ?>
    </div><?php endif; ?>
  </section>
  <section class="card card-body">
    <h2>Good to know</h2>
    <ul class="stack small muted mt-2" style="gap:8px">
      <li>The file opens in Excel, Google Sheets or WPS on a phone.</li>
      <li>Payments can’t be deleted in <?= e(config('app_name')) ?>, so your records always add up.</li>
      <li>Keep one download a month on your own computer or Google Drive for extra safety.</li>
    </ul>
  </section>
</div>
