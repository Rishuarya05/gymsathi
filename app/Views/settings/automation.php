<?php
/**
 * @var array $gym @var array $auto @var string $alertUrl @var int $seenAt @var int $tickAt @var array $alerts
 * @var bool $mail @var array $summary @var array $done @var bool $wifi @var ?array $backup
 */
$seen = $seenAt > 0;
$running = $tickAt > time() - 1800;
$local = (bool) preg_match('#//(localhost|127\.|192\.168\.|10\.)#', $alertUrl);
$json = "{\n  \"from\": \"%from%\",\n  \"text\": \"%text%\"\n}";
$rules = [
    ['approve', 'user-check', 'Accept new members without asking me', 'Off: you look at each joining form and tap Accept. On: they become members at once (a number you already have still waits for you).', $done['joined'] ? $done['joined'] . ' accepted by itself in the last 30 days' : ''],
    ['pay', 'badge-indian-rupee', 'Confirm UPI payments from the bank message', 'Your bank’s SMS is matched with the amount the member paid. Receipt, plan and dues update in seconds.', $seen ? $done['paid'] . ' in the last 30 days' : 'Needs the one-time setup below'],
    ['voice', 'mic', 'Say each payment out loud', 'The desk computer says “Rahul se 1500 rupaye mile” when a payment is saved or confirmed.', ''],
    ['summary', 'chart-column', 'Evening summary on my phone', 'Money in, visits and new members, at 8:30 pm. Turn on alerts on the Reminders page first.', ''],
];
?>
<div class="page-head">
  <div>
    <h1>What runs by itself</h1>
    <p>What the system does for you. Everything here is free.</p>
  </div>
</div>

<div class="grid grid-main">
  <div class="stack">
    <form class="card" method="post" action="<?= url('/settings/automation') ?>">
      <?= csrf_field() ?>
      <div class="card-head"><div><h2>Runs by itself</h2><p>Turn off anything you’d rather do by hand.</p></div></div>
      <div class="card-body">
        <div class="rules">
          <?php foreach ($rules as [$k, $ico, $title, $sub, $count]): ?>
            <div class="rule <?= $auto[$k] ? 'is-on' : '' ?>">
              <span class="rule-ico"><?= icon($ico) ?></span>
              <div class="rule-main">
                <div class="rule-title"><?= e($title) ?></div>
                <div class="rule-sub"><?= e($sub) ?></div>
                <?php if ($count !== ''): ?><div class="small strong mt-1 <?= $k === 'pay' && !$seen ? 'text-warn' : 'text-good' ?>"><?= e($count) ?></div><?php endif; ?>
              </div>
              <label class="switch" title="<?= e($title) ?>">
                <input type="checkbox" name="<?= $k ?>" value="1" <?= $auto[$k] ? 'checked' : '' ?> aria-label="<?= e($title) ?>" data-rule-toggle>
                <span class="switch-track"><span class="switch-thumb"></span></span>
              </label>
            </div>
          <?php endforeach; ?>
          <div class="rule is-on">
            <span class="rule-ico"><?= icon('bell-ring') ?></span>
            <div class="rule-main">
              <div class="rule-title">Reminders go out on time</div>
              <div class="rule-sub">By phone notification<?= $mail ? ' or email' : '' ?>. <?= $summary['subscribed'] ?> of <?= $summary['members'] ?> members are reached this way; the rest are one tap on WhatsApp.</div>
              <div class="small strong mt-1 text-good"><?= $done['sent'] ?> in the last 30 days</div>
            </div>
            <a class="btn btn-sm btn-secondary" href="<?= url('/settings/reminders') ?>">Choose</a>
          </div>
        </div>
      </div>
      <div class="card-foot row"><button class="btn btn-primary" type="submit" style="margin-left:auto"><?= icon('check') ?> Save</button></div>
    </form>

    <details class="card fold" id="pay">
      <summary>
        <div><b>Set up: confirm UPI payments from the bank message</b><p>Once, about 5 minutes, on the Android phone that gets your bank SMS.</p></div>
        <?= $seen ? '<span class="badge badge-active"><span class="dot"></span>Connected</span>' : '<span class="badge badge-expiring"><span class="dot"></span>Not connected</span>' ?>
      <?= icon('chevron-down', 'tpl-chev') ?></summary>
      <div class="card-body">
        <?php if ($local): ?>
          <div class="banner banner-warn mb-3" style="margin-top:0"><?= icon('info') ?><div class="small">This address is on your own computer, so a phone can’t reach it yet. It will work once the site is on the internet.</div></div>
        <?php endif; ?>
        <ol class="howto">
          <li><strong>Install an SMS forwarding app</strong> that can send messages to a web address. Search the Play Store or F-Droid for “SMS to URL forwarder”. Free ones are enough.</li>
          <li><strong>Add a rule</strong> for your bank’s sender name, for example <span class="mono">*HDFCBK*</span> or <span class="mono">*SBIUPI*</span>, so only bank messages are sent.</li>
          <li>
            <strong>Paste this address.</strong> Keep it private: anyone who has it could send fake alerts.
            <div class="input-group mt-1">
              <input class="input mono" id="alert-url" value="<?= e($alertUrl) ?>" readonly style="padding-left:13px;padding-right:90px" aria-label="Your private address">
              <button class="btn btn-sm btn-soft" type="button" data-copy="#alert-url" style="position:absolute;right:5px;top:5px">Copy</button>
            </div>
          </li>
          <li>
            <strong>If it asks what to send</strong>, use this. Change the words between % signs to the ones your app shows for sender and message.
            <div class="row mt-1" style="align-items:flex-start"><textarea class="textarea mono" id="alert-json" rows="4" readonly style="min-height:0" aria-label="Message format"><?= e($json) ?></textarea>
            <button class="btn btn-sm btn-soft" type="button" data-copy="#alert-json">Copy</button></div>
          </li>
          <li><strong>Ask someone to pay you ₹1.</strong> The alert should show up on the right within a few seconds.</li>
        </ol>
        <details class="mt-3"><summary class="strong" style="cursor:pointer">How it decides, and when it asks you</summary>
          <ul class="small muted dots">
            <li>It confirms only when one member has tapped “I’ve paid” and your bank reports exactly that amount.</li>
            <li>If two members claim the same amount, it uses the payer’s name. If that isn’t clear, it waits for you on the Reminders page.</li>
            <li>One bank message can confirm one payment only. Messages from ordinary phone numbers and chat apps are ignored.</li>
            <li>You get an alert for every payment it confirms, and you can cancel the receipt if something looks wrong.</li>
          </ul>
        </details>
      </div>
      <div class="card-foot row wrap">
        <span class="small muted">Shared the address by mistake?</span>
        <form method="post" action="<?= url('/settings/automation/address') ?>" data-confirm="Make a new address?" data-confirm-note="The app on your phone must be given the new one." data-confirm-yes="Make new address"><?= csrf_field() ?><button class="link-btn" type="submit">Make a new one</button></form>
      </div>
    </details>
  </div>

  <div class="stack">
    <div class="card">
      <div class="card-head"><div><h2>Also running</h2><p>Set up on their own pages</p></div></div>
      <div class="list">
        <a class="list-item" href="<?= url('/settings/wifi') ?>"><span class="ico <?= $wifi ? 'good' : '' ?>"><?= icon('wifi') ?></span><span class="list-main"><span class="list-title">Attendance from Wi-Fi</span><span class="list-sub"><?= $wifi ? 'Running now. ' . $done['checkins'] . ' visits counted in 30 days.' : 'Not running. Set it up once.' ?></span></span><?= icon('chevron-right') ?></a>
        <a class="list-item" href="<?= url('/backup') ?>"><span class="ico <?= $backup ? 'good' : '' ?>"><?= icon('download') ?></span><span class="list-main"><span class="list-title">Daily Excel backup</span><span class="list-sub"><?= $backup ? 'Last copy ' . e(fmt_date($backup['day'], 'j M')) : 'First copy today' ?></span></span><?= icon('chevron-right') ?></a>
        <a class="list-item" href="<?= url('/settings/reminders') ?>"><span class="ico good"><?= icon('bell-ring') ?></span><span class="list-main"><span class="list-title">Reminders</span><span class="list-sub"><?= $done['sent'] ?> sent by itself in 30 days</span></span><?= icon('chevron-right') ?></a>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><div><h2>Latest bank alerts</h2><p>Only “money received” messages are kept.</p></div></div>
      <?php if (!$alerts): ?>
        <div class="empty" style="padding:26px 20px"><?= illus('members') ?><h3>None yet</h3><p class="small"><?= $seen ? 'Your phone is connected. The last message wasn’t a payment.' : 'They appear here after the setup.' ?></p></div>
      <?php else: ?>
        <div class="list mt-2">
          <?php foreach ($alerts as $a): ?>
            <div class="list-item">
              <div class="list-main"><span class="list-title"><?= money($a['amount']) ?><?= $a['payer'] ? ' · ' . e($a['payer']) : '' ?></span><div class="list-sub"><?= e($a['sender']) ?> · <?= e(time_ago($a['received_at'])) ?></div></div>
              <?php if ($a['status'] === 'matched'): ?><a class="badge badge-active" href="<?= url('/payments/' . $a['payment_id'] . '/receipt') ?>"><span class="dot"></span>Receipt made</a>
              <?php elseif ($a['status'] === 'duplicate'): ?><span class="badge">Repeat</span>
              <?php else: ?><span class="badge" title="Nobody has tapped “I’ve paid” for this amount">No match</span><?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <div class="card-head"><h2>Background worker</h2></div>
      <div class="card-body">
        <div class="row"><span class="badge <?= $running ? 'badge-active' : 'badge-expiring' ?>"><span class="dot"></span><?= $running ? 'Running' : 'Asleep' ?></span><span class="small muted"><?= $tickAt ? 'Last ran ' . e(time_ago(date('Y-m-d H:i:s', $tickAt))) : 'Not run yet' ?></span></div>
        <p class="small muted mt-2">It sends reminders and alerts whenever anyone has a page open. Your host’s scheduled job keeps it going the rest of the time.</p>
      </div>
    </div>
  </div>
</div>
