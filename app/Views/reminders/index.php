<?php
use App\Core\Auth;
use App\Services\Reminders;

/** @var array $gym @var array $config @var array $manual @var array $auto @var array $claims @var array $summary @var array $history @var bool $readOnly @var ?string $vapid */
$tab = ($_GET['tab'] ?? '') === 'history' ? 'history' : 'today';
$sendAt = date('g:i A', strtotime($config['send_at']));
$nudgeAt = date('g:i A', strtotime($config['nudge_at']));
$autoPast = Reminders::inSendingHours($config);
$adoption = $summary['members'] > 0 ? min(100, (int) round($summary['subscribed'] / $summary['members'] * 100)) : 0;
$badgeClass = ['bad' => 'badge-expired', 'warn' => 'badge-expiring', 'brand' => 'badge-brand'];

$why = static function (array $r): string {
    return match ($r['kind']) {
        'renew_today' => 'Plan ends today',
        'renew_soon'  => 'Plan ends ' . relative_day($r['expires_on']),
        'renew_after' => 'Plan ended ' . relative_day($r['expires_on']),
        'dues'        => money($r['due_amount']) . ' pending',
        'welcome'     => 'Just joined',
        'birthday'    => 'Birthday today 🎂',
        default       => '',
    };
};
?>
<div class="page-head">
  <div>
    <h1>Send reminders</h1>
    <p><?= $manual ? count($manual) . ' ' . plural(count($manual), 'member') . ' to remind today. Press Send, and WhatsApp opens with the message ready.' : 'Nobody to remind right now.' ?></p>
  </div>
</div>

<?php if ($readOnly): ?>
  <div class="banner banner-bad mb-3"><?= icon('pause-circle') ?>
    <div><strong>Reminders are paused</strong> because your subscription has ended. Renew to start them again.</div>
    <?php if (Auth::can('settings.manage')): ?><a class="btn btn-sm btn-danger" href="<?= url('/billing') ?>">Renew</a><?php endif; ?>
  </div>
<?php endif; ?>

<div class="stack">

  <?php if ($claims): ?>
    <section class="card claims" id="claims">
      <div class="card-head">
        <div>
          <h2><?= icon('badge-indian-rupee') ?> Members say they’ve paid</h2>
          <p>Check your UPI app or bank SMS first. Confirming makes the receipt and tells the member.<?php if (Auth::can('settings.manage') && empty(App\Services\Automation::settings($gym)['hook_seen_at'])): ?> <a class="strong" href="<?= url('/settings/automation') ?>#pay">Have this done for you</a><?php endif; ?></p>
        </div>
        <span class="badge badge-expiring"><?= count($claims) ?> to check</span>
      </div>
      <div class="list mt-2">
        <?php foreach ($claims as $c): ?>
          <div class="list-item claim-item">
            <?= avatar($c['name'], member_photo_url($c)) ?>
            <div class="list-main">
              <a class="list-title" href="<?= url('/members/' . $c['member_id']) ?>"><?= e($c['name']) ?></a>
              <div class="list-sub">
                <?php if ($c['kind'] === 'renew'): ?><span><?= e($c['plan_name'] ?: 'Plan') ?></span> · <span>Renewal</span><?php if ((float) $c['dues_included'] > 0): ?> + <span><?= money($c['dues_included']) ?> dues</span><?php endif; ?><?php else: ?><span>Dues</span><?php endif; ?>
                · UPI · <span><?= e(time_ago($c['created_at'])) ?></span>
              </div>
            </div>
            <div class="claim-amt tnum"><?= money($c['amount']) ?></div>
            <div class="row claim-actions">
              <form method="post" action="<?= url('/claims/' . $c['id'] . '/reject') ?>" data-confirm="Mark as not received? <?= e(first_name($c['name'])) ?> will be told to check with the front desk.">
                <?= csrf_field() ?><button class="btn btn-sm btn-ghost" type="submit">Not received</button>
              </form>
              <form method="post" action="<?= url('/claims/' . $c['id'] . '/confirm') ?>">
                <?= csrf_field() ?><button class="btn btn-sm btn-primary" type="submit"><?= icon('check') ?> Confirm <?= money($c['amount']) ?></button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <div class="tabs" role="tablist" style="align-self:flex-start">
    <a class="tab <?= $tab === 'today' ? 'is-active' : '' ?>" href="<?= url('/reminders') ?>" role="tab" aria-selected="<?= $tab === 'today' ? 'true' : 'false' ?>">Today <span class="n" data-count="waiting"><?= $summary['waiting'] ?></span></a>
    <a class="tab <?= $tab === 'history' ? 'is-active' : '' ?>" href="<?= url('/reminders', ['tab' => 'history']) ?>" role="tab" aria-selected="<?= $tab === 'history' ? 'true' : 'false' ?>">Sent, last 7 days <span class="n"><?= count($history) ?></span></a>
  </div>

<?php if ($tab === 'today'): ?>
  <section class="card" id="wa-queue">
    <div class="card-head">
      <div>
        <h2>Today’s list</h2>
      </div>
      <?php if ($manual && !$readOnly): ?>
        <button class="btn btn-primary" type="button" data-send-all><?= icon('play') ?> Send one by one</button>
      <?php endif; ?>
    </div>

    <div class="rem-list mt-2" data-queue>
      <?php foreach ($manual as $r): $k = Reminders::KINDS[$r['kind']]; ?>
        <div class="rem-item" data-rem="<?= (int) $r['id'] ?>" data-name="<?= e($r['name']) ?>">
          <div class="rem-who">
            <?= avatar($r['name'], member_photo_url($r)) ?>
            <div class="list-main">
              <a class="list-title" href="<?= url('/members/' . $r['member_id']) ?>"><?= e($r['name']) ?></a>
              <div class="row rem-why" style="gap:6px;margin-top:3px;flex-wrap:wrap">
                <span class="badge <?= $badgeClass[$k['tone']] ?>"><?= icon($k['icon']) ?><?= e($k['label']) ?></span>
                <span class="list-sub"><?= e($why($r)) ?></span>
              </div>
            </div>
          </div>
          <details class="peek"><summary>See message</summary><div class="wa-bubble"><?= nl2br(e($r['text'])) ?></div></details>
          <div class="rem-actions">
            <?php if (!$readOnly): ?>
              <a class="btn btn-wa" href="<?= e(wa_link($r['phone'], $r['text'])) ?>" target="_blank" rel="noopener" data-send="<?= (int) $r['id'] ?>"><?= icon('send') ?> Send</a>
              <button class="btn btn-ghost btn-icon" type="button" data-skip="<?= (int) $r['id'] ?>" title="Skip this reminder" aria-label="Skip reminder for <?= e($r['name']) ?>"><?= icon('x') ?></button>
            <?php endif; ?>
            <span class="rem-done"><?= icon('check-circle-2') ?> Sent</span>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="empty" data-queue-empty <?= $manual ? 'hidden' : '' ?>>
      <?= illus('done') ?>
      <h3>All caught up</h3>
      <p class="small">Nobody is waiting for a WhatsApp reminder right now. New ones appear here every morning.</p>
    </div>
  </section>

  <?php if ($auto): ?>
    <section class="card">
      <div class="card-head">
        <div>
          <h2><?= icon('bell-ring') ?> Going automatically</h2>
          <p>These members turned on reminders on their phone. <?= $autoPast ? 'Sending now.' : 'Their notification goes out at ' . e($sendAt) . '. Nothing to do.' ?></p>
        </div>
      </div>
      <div class="list mt-2">
        <?php foreach ($auto as $r): $k = Reminders::KINDS[$r['kind']]; ?>
          <div class="list-item">
            <?= avatar($r['name'], member_photo_url($r)) ?>
            <div class="list-main">
              <a class="list-title" href="<?= url('/members/' . $r['member_id']) ?>"><?= e($r['name']) ?></a>
              <div class="list-sub"><?= e($k['label']) ?> · <?= e($why($r)) ?></div>
            </div>
            <span class="chip"><?= icon('clock') ?> <?= $autoPast ? 'Sending' : e($sendAt) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($vapid): ?>
    <section class="card card-body staff-push" data-push data-vapid="<?= e($vapid) ?>" data-push-url="<?= url('/push') ?>" data-on-message="Alerts are on for this phone">
      <div class="staff-push-ico"><?= icon('smartphone') ?></div>
      <div class="list-main">
        <div data-push-state="off">
          <h3>Get alerts on this phone</h3>
          <p class="muted small mt-1">A nudge at <?= e($nudgeAt) ?> if reminders are still waiting, and an instant alert when a member says they’ve paid or someone asks to join. Free.</p>
        </div>
        <div data-push-state="on" hidden>
          <h3><?= icon('check-circle-2', 'text-good') ?> Alerts are on for this phone</h3>
          <p class="muted small mt-1">You’ll get a nudge at <?= e($nudgeAt) ?> if anything is waiting.</p>
        </div>
        <div data-push-state="denied" hidden>
          <h3>Notifications are blocked</h3>
          <p class="muted small mt-1">Allow notifications for this site in your browser settings, then reload this page.</p>
        </div>
        <div data-push-state="unsupported ios" hidden>
          <h3>This browser can’t show alerts</h3>
          <p class="muted small mt-1">Open this page in Chrome on Android, or on iPhone add it to your Home Screen first.</p>
        </div>
      </div>
      <div data-push-state="off" class="staff-push-btn"><button class="btn btn-primary" type="button" data-push-on><?= icon('bell') ?> Turn on</button></div>
      <div data-push-state="on" class="staff-push-btn" hidden><button class="btn btn-ghost" type="button" data-push-off>Turn off</button></div>
    </section>
  <?php endif; ?>

<?php else: ?>
  <section class="card">
    <div class="card-head"><div><h2>Sent in the last 7 days</h2><p>Every reminder, how it went out, and who sent it.</p></div></div>
    <?php if (!$history): ?>
      <div class="empty"><?= illus('calendar') ?><h3>Nothing sent yet</h3><p class="small">Reminders you send, and ones that go out automatically, are listed here.</p></div>
    <?php else: ?>
      <div class="table-wrap mt-2">
        <table class="table table-cards">
          <thead><tr><th>Member</th><th>Reminder</th><th>How</th><th>When</th></tr></thead>
          <tbody>
          <?php foreach ($history as $h): $k = Reminders::KINDS[$h['kind']]; ?>
            <tr>
              <td class="cell-first">
                <div class="cell-member">
                  <?= avatar($h['name'], member_photo_url($h), 'sm') ?>
                  <div><a class="name" href="<?= url('/members/' . $h['member_id']) ?>"><?= e($h['name']) ?></a><span class="sub"><?= e($h['member_code']) ?></span></div>
                </div>
              </td>
              <td data-label="Reminder"><?= e($k['label']) ?></td>
              <td data-label="How">
                <?php if ($h['channel'] !== 'whatsapp'): ?>
                  <span class="badge badge-brand"><?= icon($h['channel'] === 'email' ? 'mail' : 'bell-ring') ?>Automatic</span>
                <?php else: ?>
                  <span class="badge badge-active"><?= icon('message-circle') ?>WhatsApp</span>
                  <?php if ($h['sent_by_name']): ?><span class="small subtle">by <?= e(first_name($h['sent_by_name'])) ?></span><?php endif; ?>
                <?php endif; ?>
              </td>
              <td data-label="When" class="nowrap"><?= e(fmt_datetime($h['sent_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>
  <details class="fold card"><summary>How many members are reminded by themselves?<?= icon('chevron-down', 'tpl-chev') ?></summary>
  <section class="rem-hero" aria-label="Today at a glance">
    <div class="rem-hero-stats">
      <div class="rem-stat">
        <span class="rem-stat-ico rs-auto"><?= icon('bell-ring') ?></span>
        <div><div class="rem-stat-v" data-count="auto_today"><?= $summary['auto_today'] ?></div><div class="rem-stat-l">sent automatically today</div></div>
      </div>
      <div class="rem-stat">
        <span class="rem-stat-ico rs-wa"><?= icon('message-circle') ?></span>
        <div><div class="rem-stat-v" data-count="wa_today"><?= $summary['wa_today'] ?></div><div class="rem-stat-l">sent on WhatsApp today</div></div>
      </div>
      <div class="rem-stat">
        <span class="rem-stat-ico rs-wait"><?= icon('hourglass') ?></span>
        <div><div class="rem-stat-v" data-count="waiting"><?= $summary['waiting'] ?></div><div class="rem-stat-l">waiting for one tap</div></div>
      </div>
    </div>
    <div class="adopt">
      <div class="row-between">
        <strong><?= $summary['subscribed'] ?> of <?= $summary['members'] ?> members get reminders automatically</strong>
        <span class="adopt-pct"><?= $adoption ?>%</span>
      </div>
      <div class="adopt-meter" role="progressbar" aria-valuenow="<?= $adoption ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Members with automatic reminders"><span style="width: <?= max(2, $adoption) ?>%"></span></div>
      <p>Every WhatsApp message carries the member’s personal link. Once they tap 🔔 there, their reminders go out by themselves: free, and no work for you.</p>
    </div>
  </section>
  </details>
</div>

<?php if ($manual && !$readOnly): ?>
<div class="send-bar" data-send-bar hidden>
  <div class="send-bar-text">
    <span class="send-bar-step" data-send-step></span>
    <strong data-send-next></strong>
  </div>
  <a class="btn btn-wa btn-lg" href="#" target="_blank" rel="noopener" data-send-go><?= icon('send') ?> Send on WhatsApp</a>
  <button class="btn btn-ghost" type="button" data-send-stop>Stop</button>
</div>
<?php endif; ?>
