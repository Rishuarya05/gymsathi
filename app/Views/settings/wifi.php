<?php
/** @var array $gym @var bool $running @var int $seenAt @var int $paired @var int $active @var int $week @var bool $https */
$pct = $active ? min(100, round($paired / $active * 100)) : 0;
?>
<div class="page-head">
  <div><h1>Automatic attendance</h1><p>Visits are counted from members’ phones on your gym’s Wi-Fi. Nobody scans or taps anything at the door.</p></div>
  <div class="page-actions"><span class="statusline"><span class="live-dot <?= $running ? '' : 'off' ?>"></span><?= $running ? 'Running now' : ($seenAt ? 'Not running. Last seen ' . time_ago(date('Y-m-d H:i:s', $seenAt)) : 'Not set up yet') ?></span></div>
</div>

<section class="kpis mb-3">
  <div class="kpi"><span class="kpi-l"><?= icon('smartphone') ?> Phones connected</span><span class="kpi-v"><?= $paired ?></span><span class="kpi-m">of <?= $active ?> members with a plan</span><div class="meter mt-1"><span style="width:<?= max(2, $pct) ?>%"></span></div></div>
  <div class="kpi"><span class="kpi-l"><?= icon('door-open') ?> Visits counted by itself</span><span class="kpi-v"><?= $week ?></span><span class="kpi-m">In the last 7 days</span></div>
</section>

<div class="stack">
  <details class="card fold" <?= $running && $paired ? '' : 'open' ?>>
    <summary><div><b>Set it up once, in 3 steps</b><p>Takes about 5 minutes. Free, no machine to buy.</p></div><?= $running && $paired ? '<span class="badge badge-active"><span class="dot"></span>Done</span>' : '' ?><?= icon('chevron-down', 'tpl-chev') ?></summary>
    <div class="card-body">
      <ol class="howto">
        <li><strong>On the computer at your desk, download the program.</strong> The computer must be on the same Wi-Fi or router your members use.
          <div class="mt-2"><a class="btn btn-primary" href="<?= url('/settings/wifi/download') ?>"><?= icon('download') ?> Download for Windows</a></div></li>
        <li><strong>Double-click the file and keep the window open.</strong> If Windows asks about the network, press “Allow”. Put a shortcut in the Startup folder so it opens when the computer starts.</li>
        <li><strong>Each member connects their phone once.</strong> At the gym, on your Wi-Fi, they open their own page and tap “Connect my phone”. Staff can help the first time. After that, walking in is enough.</li>
      </ol>
    </div>
  </details>
  <details class="card fold">
    <summary><div><b>Questions people ask</b><p>Privacy, phones that are off, iPhones.</p></div><?= icon('chevron-down', 'tpl-chev') ?></summary>
    <div class="card-body qa">
      <p><b>Can anyone find a member’s phone from this?</b> No. Only a one-way code of each phone leaves your gym. Phones nobody connected are ignored.</p>
      <p><b>What if a phone is off or not on Wi-Fi?</b> Staff tap “Came today” on the member’s profile.</p>
      <p><b>A member with an iPhone stopped being counted?</b> Some iPhones change their Wi-Fi address now and then. They tap “Connect my phone” again.</p>
      <p><b>What if someone comes without a running plan?</b> The desk gets a notification at once.</p>
    </div>
  </details>
  <details class="card fold">
    <summary><div><b>Program shared by mistake?</b><p>Make a new key, so the old program stops working.</p></div><?= icon('chevron-down', 'tpl-chev') ?></summary>
    <div class="card-body">
      <form method="post" action="<?= url('/settings/wifi/key') ?>" data-confirm="Make a new key?" data-confirm-note="The program on your computer stops working until you download it again." data-confirm-yes="Make new key"><?= csrf_field() ?><button class="btn btn-secondary" type="submit">Make a new key</button></form>
    </div>
  </details>
</div>
