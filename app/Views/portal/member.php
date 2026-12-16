<?php
/**
 * A member's own page, opened from WhatsApp. No login: the private link is the key.
 * @var array $member @var array $gym @var string $token @var ?array $current @var array $plans @var bool $owesAdmission @var array $payments @var array $visits
 * @var array $report @var ?array $crowd @var int $phones @var bool $wifi @var ?string $connect @var array $coach @var array $classes @var array $booked
 * @var int $referDays @var string $referUrl @var bool $detailsWait @var int $lastPayment @var ?array $claim @var ?array $refused @var int $wanted @var bool $canPay @var ?string $vapid
 */
use App\Controllers\DeskController;

$s = member_status($member);
$photo = photo_url('m/' . $token . '/photo', $member['photo_path']);
$logo = photo_url('g/' . $gym['slug'] . '/image/logo', $gym['logo_path']);
$dues = round((float) $member['due_amount'], 2);
$hasUpi = !empty($gym['upi_id']);
$payee = $gym['upi_name'] ?: $gym['name'];
$needsRenew = in_array($s['key'], ['expiring', 'expired', 'new'], true);
$first = first_name($member['name']);
$base = url('/m/' . $token);

$pct = 0;
if ($current && !in_array($s['key'], ['expired', 'new'], true)) {
    $total = max(1, days_between($current['start_date'], $current['valid_till']) + 1);
    $pct = (int) round(max(0, days_between(today(), $current['valid_till']) + 1) / $total * 100);
}
$statusText = match ($s['key']) {
    'active'   => $s['days'] . ' ' . plural($s['days'], 'day') . ' left',
    'expiring' => $s['days'] === 0 ? 'Ends today' : 'Ends ' . relative_day($member['expires_on']),
    'expired'  => 'Ended ' . relative_day($member['expires_on']),
    'upcoming' => 'Starts ' . fmt_date($member['starts_on'], 'j M'),
    'paused'   => 'Paused till ' . fmt_date($member['paused_till'], 'j M'),
    default    => 'No plan yet',
};
$options = [];
foreach ($plans as $p) {
    $admission = $owesAdmission && (float) $p['admission_fee'] > 0 ? (float) $p['admission_fee'] : 0.0;
    $amount = round((float) $p['price'] + $admission + $dues, 2);
    $options[] = $p + ['_admission' => $admission, '_amount' => $amount, '_upi' => $hasUpi ? upi_link($gym['upi_id'], $payee, $amount, 'Renew ' . $member['member_code']) : ''];
}
$selected = $options[0] ?? null;
foreach ($options as $p) {
    if ((int) $p['id'] === (int) ($wanted ?: $member['current_plan_id'])) {
        $selected = $p;
    }
}
$missing = !$member['dob'] || !$member['emergency_phone'] || !$member['photo_path'];
?>
<div class="portal" data-portal="<?= e($base) ?>" data-last="<?= (int) $lastPayment ?>">
  <header class="portal-top">
    <div class="row" style="min-width:0">
      <?= $logo ? '<img class="pub-logo" src="' . e($logo) . '" alt="">' : avatar($gym['name'], null, 'sm') ?>
      <div style="min-width:0"><b class="clip" style="display:block"><?= e($gym['name']) ?></b><span class="small subtle"><?= $crowd ? e($crowd['label']) : e($gym['city'] ?: 'Your gym') ?></span></div>
    </div>
    <div class="row" style="gap:4px">
      <button class="btn btn-ghost btn-icon" type="button" data-theme-toggle aria-label="Light or dark"><span class="t-sun"><?= icon('sun') ?></span><span class="t-moon"><?= icon('moon') ?></span></button>
      <a class="btn btn-secondary btn-icon" href="tel:+91<?= e($gym['phone']) ?>" aria-label="Call the gym"><?= icon('phone') ?></a>
    </div>
  </header>

  <div class="flip" data-flip data-tilt><div class="flip-in">
  <section class="mcard is-premium is-<?= $s['key'] ?>" aria-label="Membership card">
    <span class="mcard-chip"><i></i> MEMBER</span>
    <div class="row">
      <span class="avatar avatar-lg <?= $photo ? '' : 'tone-' . avatar_tone($member['name']) ?>"><?php if ($photo): ?><img src="<?= e($photo) ?>" alt=""><?php else: ?><?= e(initials($member['name'])) ?><?php endif; ?></span>
      <div style="min-width:0"><div class="mcard-name"><?= e($member['name']) ?></div><div class="small subtle"><?= e($member['member_code']) ?> · since <?= e(fmt_date($member['joined_on'], 'M Y')) ?></div></div>
    </div>
    <div class="mcard-plan">
      <div><span>Plan</span><b><?= e($current['plan_name'] ?? 'None yet') ?></b></div>
      <div><span><?= $s['key'] === 'expired' ? 'Ended on' : 'Valid till' ?></span><b><?= e(fmt_date($member['expires_on'])) ?></b></div>
      <div><span>This month</span><b><?= (int) $report['this'] ?> <?= plural((int) $report['this'], 'visit') ?></b></div>
    </div>
    <div class="meter <?= $s['key'] === 'expiring' ? 'warn' : ($s['key'] === 'expired' ? 'bad' : '') ?>"><span style="width:<?= max(1, $pct) ?>%"></span></div>
    <div class="row-between small"><span class="badge badge-<?= e($s['key']) ?>"><span class="dot"></span><?= e($statusText) ?></span><?php if ($dues > 0): ?><span class="text-bad medium">Due: <?= money($dues) ?></span><?php endif; ?></div>
  </section>
  <section class="mcard is-premium is-back is-<?= $s['key'] ?>" aria-label="Back of the card">
    <svg class="vring" viewBox="0 0 132 132" role="img" aria-label="<?= (int) $report['this'] ?> visits this month"><circle cx="66" cy="66" r="56"/><circle class="v" cx="66" cy="66" r="56" pathLength="1" style="--v:<?= round(min(1, $report['this'] / max(1, (int) date('j'))), 3) ?>"/><text x="66" y="72"><?= (int) $report['this'] ?></text><text class="s" x="66" y="90"><?= plural((int) $report['this'], 'visit') ?></text></svg>
    <div><div class="mcard-name"><?= e($gym['name']) ?></div><p class="small" style="margin-top:6px"><?= e(implode(', ', array_filter([$gym['address'], $gym['city']]))) ?></p><p class="small" style="margin-top:6px"><?= e(fmt_phone($gym['phone'])) ?></p></div>
  </section>
  </div></div>
  <button class="flip-hint" type="button" data-flip-go aria-expanded="false">Tap the card to turn it</button>

  <?php if ($claim): ?>
    <section class="card card-body pcard-wait" data-wait="<?= $base ?>/status">
      <div class="row" style="align-items:flex-start"><span class="ico warn"><?= icon('hourglass') ?></span>
        <div><h2>Waiting for the gym to confirm</h2><p class="small muted mt-1">You said you paid <b><?= money($claim['amount']) ?></b> <?= e(time_ago($claim['created_at'])) ?>. Your receipt shows here by itself once it is confirmed.</p></div></div>
    </section>
  <?php elseif ($refused): ?>
    <section class="card card-body">
      <div class="row" style="align-items:flex-start"><span class="ico bad"><?= icon('alert-triangle') ?></span>
        <div><h2>The gym did not find your payment</h2><p class="small muted mt-1">You said you paid <b><?= money($refused['amount']) ?></b> <?= e(time_ago($refused['created_at'])) ?>. If the money left your account, show your UPI app at the front desk. Do not pay again.</p></div></div>
    </section>
  <?php endif; ?>
  <?php $duesBox = static function () use ($dues, $hasUpi, $gym, $payee, $member, $base): void { ?>
      <div class="row-between"><div><h2>Pay your dues</h2><p class="small muted">With any UPI app, in a few seconds.</p></div><b class="pay-amt" data-pay-amount><?= money($dues) ?></b></div>
      <?php if ($hasUpi): $upi = upi_link($gym['upi_id'], $payee, $dues, 'Dues ' . $member['member_code']); ?>
        <a class="btn btn-primary btn-lg btn-block mt-3" href="<?= e($upi) ?>" data-upi-pay><?= icon('smartphone') ?> Pay <span data-pay-amount><?= money($dues) ?></span> by UPI</a>
        <details class="pay-qr"><summary>Paying from another phone? Show the code</summary><div class="qr qr-lg" data-qr="<?= e($upi) ?>" data-pay-qr></div></details>
        <form method="post" action="<?= $base ?>/paid" class="paid-form" data-paid-form><?= csrf_field() ?><input type="hidden" name="kind" value="dues">
          <p class="small muted">Paid? Usually it is confirmed by itself. If not, tap this:</p>
          <button class="btn btn-secondary btn-block" type="submit"><?= icon('check') ?> I have paid</button></form>
      <?php else: ?><p class="small muted mt-2">Please pay at the front desk.</p><?php endif; ?>
  <?php }; ?>
  <?php if ($canPay && !$claim && $dues > 0 && (!$needsRenew || !$options)): ?>
    <section class="card card-body" data-pay="dues"><?php $duesBox(); ?></section>
  <?php endif; ?>

  <?php if ($canPay && !$claim && $options): ?>
    <?php if (!$needsRenew): ?><details class="card pcard-fold"><summary class="card-body row-between"><span class="row medium"><?= icon('rotate-cw') ?> Renew early</span><?= icon('chevron-down', 'tpl-chev') ?></summary><div class="card-body" style="padding-top:0"><?php else: ?><section class="card card-body"><?php endif; ?>
      <h2><?= $s['key'] === 'new' ? 'Choose your plan' : 'Renew your plan' ?></h2>
      <p class="small muted"><?= $member['expires_on'] && $member['expires_on'] >= today() ? 'Your new plan starts after ' . e(fmt_date($member['expires_on'], 'j M')) . ', so no day is lost.' : 'It starts today.' ?></p>
      <form method="post" action="<?= $base ?>/paid" data-pay="renew"><?= csrf_field() ?><input type="hidden" name="kind" value="renew">
        <div class="choice-grid mt-2" style="grid-template-columns:repeat(2,minmax(0,1fr))">
          <?php foreach ($options as $p): ?>
            <label class="choice"><input type="radio" name="plan_id" value="<?= (int) $p['id'] ?>" <?= $selected && (int) $selected['id'] === (int) $p['id'] ? 'checked' : '' ?> data-amount="<?= e(money($p['_amount'])) ?>" data-upi="<?= e($p['_upi']) ?>">
              <span class="choice-body"><span class="choice-title"><?= e($p['name']) ?></span><span class="choice-meta"><?= e(plan_duration($p['duration_value'], $p['duration_unit'])) ?></span><span class="choice-price"><?= money($p['price']) ?></span>
                <?php if ($p['_admission'] > 0): ?><span class="choice-meta">+ <?= money($p['_admission']) ?> joining fee</span><?php endif; ?></span><span class="choice-tick"></span></label>
          <?php endforeach; ?>
        </div>
        <?php if ($dues > 0): ?><p class="small muted mt-2">This includes your dues of <b><?= money($dues) ?></b>.</p><?php endif; ?>
        <?php if ($hasUpi && $selected): ?>
          <a class="btn btn-primary btn-lg btn-block mt-3" href="<?= e($selected['_upi']) ?>" data-upi-pay><?= icon('smartphone') ?> Pay <span data-pay-amount><?= money($selected['_amount']) ?></span> by UPI</a>
          <details class="pay-qr"><summary>Paying from another phone? Show the code</summary><div class="qr qr-lg" data-qr="<?= e($selected['_upi']) ?>" data-pay-qr></div></details>
          <div class="paid-form" data-paid-form><p class="small muted">Paid? Usually it is confirmed by itself. If not, tap this:</p><button class="btn btn-secondary btn-block" type="submit"><?= icon('check') ?> I have paid</button></div>
        <?php else: ?><p class="small muted mt-2">Pay at the front desk and they will renew you there.</p><?php endif; ?>
      </form>
    <?= !$needsRenew ? '</div></details>' : '</section>' ?>
    <?php if ($needsRenew && $dues > 0): // not renewing now: they can still clear what is left ?>
      <details class="card pcard-fold"><summary class="card-body row-between"><span class="row medium"><?= icon('wallet') ?> <span>Pay only your dues</span> <?= money($dues) ?></span><?= icon('chevron-down', 'tpl-chev') ?></summary><div class="card-body" style="padding-top:0" data-pay="dues"><?php $duesBox(); ?></div></details>
    <?php endif; ?>
  <?php endif; ?>

  <?php if ($connect && !$phones): ?>
    <section class="card card-body">
      <div class="row" style="align-items:flex-start"><span class="ico info"><?= icon('wifi') ?></span><div><h2>Count my visits automatically</h2><p class="small muted mt-1">You are on the gym’s Wi-Fi. Connect this phone once, and every visit is counted when you walk in. Nothing to scan.</p></div></div>
      <a class="btn btn-primary btn-block mt-3" href="<?= e($connect) ?>">Connect my phone</a>
    </section>
  <?php elseif ($wifi && !$phones): ?>
    <section class="card card-body row small muted" style="align-items:flex-start"><?= icon('wifi') ?> Next time at the gym, join the gym’s Wi-Fi and open this page. You can then connect your phone so your visits count by themselves.</section>
  <?php endif; ?>

  <?php if ($vapid): ?>
    <section class="card card-body" data-push data-vapid="<?= e($vapid) ?>" data-push-url="<?= $base ?>/push" data-on-message="Reminders are on for this phone">
      <div data-push-state="off"><div class="row" style="align-items:flex-start"><span class="ico info"><?= icon('bell-ring') ?></span><div><h2>Get reminders on this phone</h2><p class="small muted mt-1">Free. You get a note before your plan ends, and your receipt when you pay.</p></div></div>
        <button class="btn btn-primary btn-block mt-3" type="button" data-push-on>Turn on reminders</button></div>
      <div data-push-state="on" hidden><div class="row"><span class="ico good"><?= icon('circle-check') ?></span><div><h2>Reminders are on</h2><button class="link-btn small" type="button" data-push-off>Turn off</button></div></div></div>
      <div data-push-state="ios" hidden><h2>Reminders on iPhone</h2><ol class="howto mt-2"><li>Tap <strong>Share</strong> at the bottom of Safari</li><li>Choose <strong>Add to Home Screen</strong></li><li>Open <?= e($gym['name']) ?> from your home screen and turn on reminders</li></ol></div>
      <div data-push-state="denied" hidden><h2>Notifications are blocked</h2><p class="small muted">Allow notifications for this site in your browser settings, then open this page again.</p></div>
      <div data-push-state="unsupported" hidden><h2>Reminders need Chrome</h2><p class="small muted">Open this link in Chrome to turn them on. The gym can also remind you on WhatsApp.</p></div>
    </section>
  <?php endif; ?>

  <section class="card card-body">
    <div class="row-between"><h2>Your visits</h2><?php if ($report['streak'] > 1): ?><span class="badge badge-active"><?= $report['streak'] ?> good weeks in a row</span><?php endif; ?></div>
    <p class="small muted"><?= (int) $report['this'] ?> this month, <?= (int) $report['last'] ?> last month<?= $visits['last'] ? '. Last came ' . e(relative_day(substr($visits['last'], 0, 10))) : '' ?>.</p>
    <?php $on = array_flip($report['days']); $start = date('Y-m-d', strtotime('monday this week', strtotime(add_days(today(), -11 * 7)))); ?>
    <div class="cal mt-2" role="img" aria-label="Days you came in the last 12 weeks">
      <?php for ($d = $start, $i = 0; $i < 84; $i++, $d = add_days($d, 1)): ?><i class="<?= $d > today() ? 'off' : (isset($on[$d]) ? 'on' : '') ?>"></i><?php endfor; ?>
    </div>
  </section>

  <?php foreach ($coach as $c): ?>
    <details class="card pcard-fold" <?= count($coach) === 1 ? 'open' : '' ?>>
      <summary class="card-body row-between"><span class="row medium"><?= icon($c['kind'] === 'diet' ? 'heart-pulse' : 'dumbbell') ?> Your <?= $c['kind'] === 'diet' ? 'diet' : 'workout' ?>: <?= e($c['title']) ?></span><?= icon('chevron-down', 'tpl-chev') ?></summary>
      <div class="card-body coach-text" style="padding-top:0"><?= nl2br(e($c['body'])) ?></div>
    </details>
  <?php endforeach; ?>

  <?php
  $slots = [];
  foreach ($classes as $c) {
      $days = explode(',', $c['days']);
      for ($i = 0; $i < 7; $i++) {
          $day = add_days(today(), $i);
          if (in_array(date('N', strtotime($day)), $days, true) && !($i === 0 && date('H:i:s') > $c['starts_at'])) {
              [$n, $mine] = $booked[$c['id'] . ' ' . $day] ?? [0, false];
              $slots[$day . $c['starts_at'] . $c['id']] = ['class' => $c, 'day' => $day, 'i' => $i, 'left' => max(0, (int) $c['seats'] - $n), 'mine' => $mine];
          }
      }
  }
  ksort($slots); // the next class first
  $slot = static function (array $x) use ($base): void { $c = $x['class']; ?>
        <form class="list-item" style="padding-left:0;padding-right:0" method="post" action="<?= $base ?>/book"><?= csrf_field() ?><input type="hidden" name="class_id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="day" value="<?= $x['day'] ?>">
          <span class="list-main"><span class="list-title"><?= e($c['name']) ?></span><span class="list-sub"><?= $x['i'] === 0 ? 'Today' : ($x['i'] === 1 ? 'Tomorrow' : fmt_date($x['day'], 'D j M')) ?>, <?= date('g:i a', strtotime($c['starts_at'])) ?> · <?= $x['left'] ?> <?= plural($x['left'], 'seat') ?> left</span></span>
          <?php if ($x['mine']): ?><button class="btn btn-ghost btn-sm" name="do" value="cancel">Cancel</button><span class="badge badge-active">Booked</span>
          <?php elseif (!$x['left']): ?><span class="badge">Full</span>
          <?php else: ?><button class="btn btn-secondary btn-sm" type="submit">Book</button><?php endif; ?>
        </form>
  <?php };
  if ($slots): $mineFirst = array_filter($slots, static fn($x) => $x['mine']); $soon = $mineFirst + array_slice($slots, 0, 2, true); ksort($soon); $later = array_diff_key($slots, $soon); ?>
  <section class="card card-body" id="classes">
    <h2>Book a class</h2>
    <div class="list mt-1" style="padding:0"><?php foreach ($soon as $x) { $slot($x); } ?></div>
    <?php if ($later): ?><details class="see-more"><summary>See <?= count($later) ?> more this week</summary><div class="list" style="padding:0"><?php foreach ($later as $x) { $slot($x); } ?></div></details><?php endif; ?>
  </section>
  <?php endif; ?>

  <section class="card card-body">
    <div class="row" style="align-items:flex-start"><span class="ico good"><?= icon('gift') ?></span><div>
      <h2>Bring a friend</h2>
      <p class="small muted mt-1"><?= $referDays > 0 ? 'You get ' . $referDays . ' free days when your friend joins with your link and pays.' : 'Send this link to a friend. They fill the joining form on their own phone.' ?></p></div></div>
    <a class="btn btn-wa btn-block mt-3" target="_blank" rel="noopener" href="<?= e('https://wa.me/?text=' . rawurlencode('Join me at ' . $gym['name'] . '! Fill the form here: ' . $referUrl)) ?>"><?= icon('send') ?> Send on WhatsApp</a>
  </section>

  <?php if ($detailsWait): ?>
    <section class="card card-body row small muted"><?= icon('hourglass') ?> The gym is checking the details you sent.</section>
  <?php elseif ($missing): ?>
    <a class="card card-body row" href="<?= $base ?>/details"><span class="ico info"><?= icon('user-check') ?></span><span class="list-main"><b class="medium">Complete your details</b><span class="list-sub">Photo, birthday and emergency number. Takes a minute.</span></span><?= icon('chevron-right') ?></a>
  <?php endif; ?>

  <?php if ($payments): ?>
    <section class="card card-body">
      <h2>Your payments</h2>
      <?php $line = static function (array $p): void { ?><div class="list-item" style="padding-left:0;padding-right:0"><span class="ico ico-sm good"><?= icon('receipt') ?></span><span class="list-main"><span class="list-title"><?= money($p['amount']) ?></span><span class="list-sub"><?= e(fmt_date($p['paid_at'])) ?> · <?= e(payment_method_label($p['method'])) ?></span></span><span class="small subtle">#<?= (int) $p['receipt_no'] ?></span></div><?php }; ?>
      <div class="list mt-1" style="padding:0"><?php foreach (array_slice($payments, 0, 2) as $p) { $line($p); } ?></div>
      <?php if (count($payments) > 2): ?><details class="see-more"><summary>See older payments</summary><div class="list" style="padding:0"><?php foreach (array_slice($payments, 2) as $p) { $line($p); } ?></div></details><?php endif; ?>
    </section>
  <?php endif; ?>

  <div class="row" style="gap:8px">
    <a class="btn btn-wa btn-lg" style="flex:1" href="<?= e(wa_link($gym['phone'], 'Hi, this is ' . $member['name'] . ' (' . $member['member_code'] . ').')) ?>"><?= icon('message-circle') ?> WhatsApp the gym</a>
    <a class="btn btn-secondary btn-lg" href="tel:+91<?= e($gym['phone']) ?>"><?= icon('phone') ?> Call</a>
  </div>
  <div class="row" style="justify-content:center"><?php require APP_PATH . '/Views/partials/lang.php'; ?></div>
  <p class="portal-foot">This is your private page. Please don’t share the link. Made with <?= e(config('app_name')) ?>.</p>
</div>
