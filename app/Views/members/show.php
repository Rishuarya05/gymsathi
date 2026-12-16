<?php
use App\Core\Auth;

/** @var array $member @var array $memberships @var array $payments @var array $visits @var float $totalPaid @var ?array $plan @var array $gym @var string $link @var bool $hasPush
 *  @var ?array $current @var array $days @var array $coach @var array $coachPlans @var array $report @var int $phones @var bool $wifi @var ?array $friend @var ?array $locker
 *  @var ?string $remindText @var bool $reminded @var array $plans @var array $log @var int $collect @var array $fill */
$s = member_status($member);
$photo = member_photo_url($member);
$id = (int) $member['id'];
$open = !$member['is_archived'];
$running = $current && $current['valid_till'] >= today();
$paused = $s['key'] === 'paused';
$first = first_name($member['name']);
$length = $current ? max(1, days_between($current['start_date'], $current['valid_till']) + 1) : 1;
$left = $current ? max(0, days_between(today(), $current['valid_till'])) : 0;
$methods = ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank' => 'Bank'];
$kinds = ['gift' => 'Free days', 'holiday' => 'Gym holiday', 'pause' => 'Paused', 'offer' => 'Offer', 'referral' => 'Brought a friend', 'transfer' => 'Moved from another member'];
?>
<div class="crumbs"><a href="<?= url('/members') ?>">Members</a><?= icon('chevron-right') ?><?= e($member['member_code']) ?></div>

<?php if ($member['is_archived']): ?>
  <div class="banner banner-warn mb-3"><?= icon('user-x') ?>
    <div><strong>This member was removed.</strong> They are hidden from lists and get no reminders. Their payments stay on record.</div>
    <?php if (Auth::can('members.remove')): ?><form method="post" action="<?= url('/members/' . $id . '/restore') ?>"><?= csrf_field() ?><button class="btn btn-sm btn-primary" type="submit"><?= icon('rotate-ccw') ?> Bring back</button></form><?php endif; ?>
  </div>
<?php endif; ?>

<section class="card">
  <div class="profile-cover is-<?= e($s['key']) ?>" style="--photo:url('<?= asset('img/photos/dumbbell-rack-sm.jpg') ?>')"></div>
  <div class="profile has-cover">
    <?php if (Auth::can('members.manage')): ?>
      <a class="avatar-edit" href="<?= url('/members/' . $id . '/edit') ?>" aria-label="<?= $photo ? 'Change photo' : 'Add a photo' ?>"><?= avatar($member['name'], $photo, 'xl') ?><span><?= icon('camera') ?></span></a>
    <?php else: ?><?= avatar($member['name'], $photo, 'xl') ?><?php endif; ?>
    <div class="profile-main">
      <div class="profile-name"><h1><?= e($member['name']) ?></h1><?= status_badge($member) ?></div>
      <div class="profile-meta">
        <span><?= icon('hash') ?><?= e($member['member_code']) ?></span>
        <span><?= icon('phone') ?><a href="tel:+91<?= e($member['phone']) ?>"><?= e(fmt_phone($member['phone'])) ?></a></span>
        <span><?= icon('calendar') ?>Since <?= fmt_date($member['joined_on'], 'M Y') ?></span>
        <?php if ($member['goal']): ?><span><?= icon('target') ?><?= e($member['goal']) ?></span><?php endif; ?>
        <?php if ($locker): ?><span><?= icon('key') ?>Locker <?= e($locker['number']) ?></span><?php endif; ?>
        <?php if ($friend): ?><span><?= icon('users') ?>Brought by <a href="<?= url('/members/' . $friend['id']) ?>"><?= e($friend['name']) ?></a></span><?php endif; ?>
        <?php if ($phones): ?><span class="text-good"><?= icon('wifi') ?>Visits counted from phone</span><?php endif; ?>
        <?php if ($hasPush): ?><span class="text-good"><?= icon('bell-ring') ?>Gets reminders by itself</span><?php endif; ?>
      </div>
    </div>
  </div>
  <div class="facts">
    <div><span>Plan</span><b><?= e($current['plan_name'] ?? 'No plan yet') ?></b><small class="<?= $s['key'] === 'expired' ? 'text-bad' : ($s['key'] === 'expiring' ? 'text-warn' : '') ?>"><?php
      echo !$current ? 'Start one to begin' : ($s['key'] === 'expired' ? 'Ended ' . e(relative_day($member['expires_on'])) : ($s['key'] === 'upcoming' ? 'Starts ' . fmt_date($member['starts_on'], 'j M') : ($paused ? 'Paused till ' . fmt_date($member['paused_till'], 'j M') : 'Till ' . fmt_date($current['valid_till'], 'j M') . ', ' . $left . ' ' . plural($left, 'day') . ' left'))); ?></small></div>
    <div><span>To pay</span><b class="<?= $member['due_amount'] > 0 ? 'text-bad' : '' ?>"><?= $member['due_amount'] > 0 ? money($member['due_amount']) : 'Nothing' ?></b><small><?= $member['due_amount'] <= 0 ? 'All paid' : ($member['pay_by'] ? 'Will pay by ' . fmt_date($member['pay_by'], 'j M') : 'No date given') ?></small></div>
    <div><span>Visits this month</span><b><?= (int) $report['this'] ?></b><small><?= $visits['last'] ? 'Last came ' . e(relative_day(substr($visits['last'], 0, 10))) : 'Not yet' ?></small></div>
  </div>
    <?php if ($open): ?>
    <div class="profile-actions">
      <?php if ($reminded): ?><span class="badge badge-active"><?= icon('check') ?> Reminded today</span>
      <?php elseif ($remindText): ?><a class="btn btn-wa" href="<?= e(wa_link($member['phone'], $remindText)) ?>" target="_blank" rel="noopener" data-reminded="<?= $id ?>"><?= icon('message-circle') ?> Remind</a><?php endif; ?>
      <form method="post" action="<?= url('/members/' . $id . '/checkin') ?>"><?= csrf_field() ?><button class="btn btn-secondary" type="submit" title="Mark that they came today"><?= icon('door-open') ?> Came today</button></form>
      <?php if (Auth::can('payments.collect')): ?>
        <?php if ($member['due_amount'] > 0): ?><button class="btn btn-secondary" type="button" data-modal-open="collect-modal"><?= icon('hand-coins') ?> Take dues</button><?php endif; ?>
        <a class="btn btn-primary" href="<?= url('/members/' . $id . '/renew') ?>"><?= icon('rotate-cw') ?> <?= $s['key'] === 'new' ? 'Start a plan' : 'Renew' ?></a>
      <?php endif; ?>
      <div class="user-menu">
        <button class="btn btn-secondary btn-icon" type="button" data-dropdown="member-more" aria-haspopup="true" aria-expanded="false" aria-label="More"><?= icon('ellipsis') ?></button>
        <div class="dropdown" id="member-more">
          <?php if (Auth::can('members.manage')): ?><a href="<?= url('/members/' . $id . '/edit') ?>"><?= icon('pencil') ?> Edit details</a><?php endif; ?>
          <?php if (Auth::can('payments.collect') && $member['due_amount'] > 0): ?><button type="button" data-modal-open="payby-modal"><?= icon('calendar') ?> Give a date to pay</button><?php endif; ?>
          <?php if (Auth::can('members.adjust') && $running): ?>
            <button type="button" data-modal-open="days-modal"><?= icon('gift') ?> Give free days</button>
            <?php if ($paused): ?>
              <form method="post" action="<?= url('/members/' . $id . '/resume') ?>"><?= csrf_field() ?><button type="submit"><?= icon('play') ?> Restart the plan</button></form>
            <?php else: ?><button type="button" data-modal-open="pause-modal"><?= icon('circle-pause') ?> Pause the plan</button><?php endif; ?>
            <button type="button" data-modal-open="transfer-modal"><?= icon('users') ?> Give days to another member</button>
          <?php endif; ?>
          <?php if (Auth::can('members.manage')): ?>
            <form method="post" action="<?= url('/members/' . $id . '/new-link') ?>" data-confirm="Make a new private link?" data-confirm-note="The old link stops working. Send the new one to <?= e($first) ?>." data-confirm-yes="Make new link" data-confirm-tone="plain"><?= csrf_field() ?><button type="submit"><?= icon('link') ?> New private link</button></form>
          <?php endif; ?>
          <?php if (Auth::can('members.remove')): ?>
            <div class="dropdown-sep"></div>
            <form method="post" action="<?= url('/members/' . $id . '/remove') ?>" data-confirm="Remove <?= e(named($member['name'])) ?>?" data-confirm-note="<?= $member['due_amount'] > 0 ? 'They still owe ' . e(money($member['due_amount'])) . '. ' : '' ?>They will be hidden and get no reminders. Payments stay on record, and you can bring them back." data-confirm-yes="Remove"><?= csrf_field() ?><button class="danger" type="submit"><?= icon('user-x') ?> Remove member</button></form>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>
</section>

<?php $can = ['pay' => Auth::can('payments.collect'), 'coach' => Auth::can('coach.manage') && $open, 'page' => $open, 'log' => (bool) $log];
$tabs = array_filter(['pay' => $can['pay'] ? 'Payments' : null, 'plans' => 'Plans', 'visits' => 'Visits', 'details' => 'Details', 'coach' => $can['coach'] ? 'Workout' : null, 'page' => $can['page'] ? 'Their page' : null, 'log' => $can['log'] ? 'History' : null]);
$firstTab = array_key_first($tabs); ?>
<div class="sheet" data-tabs>
  <div class="tabs tabs-line" role="tablist" aria-label="About <?= e($first) ?>"><?php foreach ($tabs as $k => $l): ?><button class="tab" type="button" role="tab" aria-selected="<?= $k === $firstTab ? 'true' : 'false' ?>" data-tab="m-<?= $k ?>"><?= $l ?></button><?php endforeach; ?></div>
  <div>
    <?php if (Auth::can('payments.collect')): ?>
    <section class="card" id="m-pay"<?= $firstTab === 'pay' ? '' : ' hidden' ?>>
      <div class="card-head"><div><h2>Payments</h2><p>Every receipt. A wrong one can be cancelled from the receipt, never deleted.</p></div></div>
      <?php if (!$payments): ?>
        <div class="empty empty-sm"><?= illus('money') ?><p>No payments yet.</p></div>
      <?php else: ?>
        <div class="table-wrap mt-2">
          <table class="table table-cards">
            <thead><tr><th>Receipt</th><th>Date</th><th>Paid by</th><th>Taken by</th><th class="num">Amount</th></tr></thead>
            <tbody>
            <?php foreach ($payments as $p): $void = $p['status'] === 'void'; ?>
              <tr class="<?= $void ? 'is-void' : '' ?>">
                <td class="cell-first"><a class="medium link" href="<?= url('/payments/' . $p['id'] . '/receipt') ?>">#<?= (int) $p['receipt_no'] ?></a> <?= $void ? '<span class="badge badge-void">Cancelled</span>' : '' ?></td>
                <td data-label="Date"><?= fmt_date($p['paid_at']) ?></td>
                <td data-label="Paid by"><?= e(payment_method_label($p['method'])) ?></td>
                <td data-label="Taken by"><?= e($p['received_by_name'] ?? 'Paid online') ?></td>
                <td class="num medium"><?= money($p['amount']) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="card" id="m-plans"<?= $firstTab === 'plans' ? '' : ' hidden' ?>>
      <div class="card-head"><div><h2>Plans</h2><p>Newest first</p></div></div>
      <?php if (!$memberships): ?>
        <div class="empty empty-sm"><?= illus('calendar') ?><p>No plan yet.</p>
          <?php if ($open && Auth::can('payments.collect')): ?><a class="btn btn-primary btn-sm" href="<?= url('/members/' . $id . '/renew') ?>">Start a plan</a><?php endif; ?></div>
      <?php else: ?>
        <div class="timeline">
          <?php foreach ($memberships as $ms): $off = $ms['status'] === 'cancelled'; $due = $ms['total_amount'] - $ms['amount_paid']; $now = !$off && $ms['start_date'] <= today() && $ms['valid_till'] >= today(); ?>
            <div class="tl-item <?= $now ? 'is-current' : '' ?> <?= $off ? 'is-off' : '' ?>">
              <span class="tl-dot"></span>
              <div class="row-between"><span class="medium"><?= e($ms['plan_name']) ?><?= $off ? ' <span class="badge badge-void">Cancelled</span>' : '' ?></span><span class="medium tnum"><?= money($ms['total_amount']) ?></span></div>
              <div class="row-between small subtle">
                <span><?= fmt_date($ms['start_date'], 'j M Y') ?> to <?= fmt_date($ms['valid_till'], 'j M Y') ?><?= $ms['extra_days'] ? ' (' . (int) $ms['extra_days'] . ' extra days)' : '' ?></span>
                <?php if (!$off): ?><span class="<?= $due > 0 ? 'text-bad medium' : 'text-good' ?>"><?= $due > 0 ? money($due) . ' due' : 'Paid' ?></span><?php endif; ?>
              </div>
              <?php if ((float) $ms['discount'] > 0): ?><div class="small subtle"><?= money($ms['discount']) ?> off<?= $ms['discount_reason'] ? ': ' . e($ms['discount_reason']) : '' ?></div><?php endif; ?>
              <?php if ($off && $ms['cancel_reason']): ?><div class="small subtle">Why: <?= e($ms['cancel_reason']) ?></div><?php endif; ?>
              <?php if (!$off && $open && $plans && $ms['valid_till'] >= add_days(today(), -30)): ?>
                <button class="link-btn small mt-1" type="button" data-modal-open="correct-modal" data-action="<?= url('/memberships/' . $ms['id'] . '/correct') ?>" data-values="<?= e(json_encode(['plan_id' => (int) $ms['plan_id'], 'start_date' => $ms['start_date']])) ?>">Wrong plan? Put it right</button>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if ($days): ?>
        <div class="card-foot small">
          <div class="medium mb-2" style="margin-bottom:4px">Days added to the plan</div>
          <?php foreach ($days as $d): ?><div class="row-between muted"><span><?= e($kinds[$d['kind']] ?? $d['kind']) ?><?= $d['reason'] ? ': ' . e($d['reason']) : '' ?></span><span class="tnum nowrap">+<?= (int) $d['days'] ?> · <?= fmt_date($d['created_at'], 'j M') ?></span></div><?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <?php if ($log): ?>
    <section class="card" id="m-log"<?= $firstTab === 'log' ? '' : ' hidden' ?>>
      <div class="card-head"><div><h2>Who did what</h2><p>Everything done for this member</p></div></div>
      <div class="list">
        <?php foreach ($log as $f): ?>
          <div class="list-item"><span class="ico ico-sm <?= e($f['tone']) ?>"><?= icon($f['icon']) ?></span>
            <span class="list-main small"><?php if ($f['who']): ?><b class="medium"><?= e(first_name($f['who'])) ?></b> <?php endif; ?><?= e($f['text']) ?></span>
            <span class="small subtle nowrap"><?= time_ago($f['at']) ?></span></div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

    <section class="card" id="m-visits"<?= $firstTab === 'visits' ? '' : ' hidden' ?>>
      <div class="card-head"><div><h2>Visits</h2><p><span>Last 17 weeks, one square a day</span><?php if ($report['streak'] > 1): ?> · <span><?= (int) $report['streak'] ?> good weeks in a row</span><?php endif; ?></p></div></div>
      <div class="card-body">
        <?php $on = array_flip($report['days']); $start = date('Y-m-d', strtotime('monday this week', strtotime(add_days(today(), -16 * 7)))); ?>
        <div class="cal" role="img" aria-label="<?= count($report['days']) ?> days with a visit in the last 17 weeks">
          <?php for ($d = $start, $i = 0; $i < 119; $i++, $d = add_days($d, 1)): ?><i class="<?= $d > today() ? 'off' : (isset($on[$d]) ? 'on' : '') ?>" title="<?= fmt_date($d, 'D j M') ?>"></i><?php endfor; ?>
        </div>
        <?php if (!$phones && $open): ?><p class="small subtle mt-2"><?= $wifi ? 'Their visits are counted by itself once they connect their phone from their own page, at the gym.' : 'Mark visits with “Came today”, or count them by itself from phones on your Wi-Fi.' ?></p><?php endif; ?>
      </div>
    </section>

    <?php if ($open): ?>
    <section class="card" id="m-page"<?= $firstTab === 'page' ? '' : ' hidden' ?>>
      <div class="card-head"><div><h2>Their own page</h2><p>Plan, dues, pay by UPI, workout. No app or password needed.</p></div></div>
      <div class="card-body">
        <div class="row"><input class="input" id="member-link" value="<?= e($link) ?>" readonly aria-label="Their page"><button class="btn btn-secondary" type="button" data-copy="#member-link"><?= icon('copy') ?> Copy</button></div>
        <a class="btn btn-wa btn-block mt-2" target="_blank" rel="noopener" href="<?= e(wa_link($member['phone'], 'Hi ' . $first . ', here is your page at ' . $gym['name'] . '. Your plan, dues and payments are all here:' . "\n" . $link)) ?>"><?= icon('send') ?> Send it on WhatsApp</a>
      </div>
    </section>
    <?php endif; ?>

    <?php if (Auth::can('coach.manage') && $open): ?>
    <section class="card" id="m-coach"<?= $firstTab === 'coach' ? '' : ' hidden' ?>>
      <div class="card-head"><div><h2>Workout & diet</h2><p><?= $first ?> sees these on their own page</p></div></div>
      <div class="card-body">
        <?php if (!$coachPlans): ?><p class="small muted">No plans written yet. <a href="<?= url('/coach') ?>">Write one, or use the ready-made ones</a>.</p>
        <?php else: ?>
        <form method="post" action="<?= url('/members/' . $id . '/coach') ?>" class="stack" style="gap:10px"><?= csrf_field() ?>
          <?php foreach (['workout' => 'Workout', 'diet' => 'Diet'] as $k => $label): ?>
            <div class="field"><label class="label" for="coach-<?= $k ?>"><?= $label ?></label>
              <select class="select" id="coach-<?= $k ?>" name="<?= $k ?>"><option value="0">None</option>
                <?php foreach ($coachPlans as $c): if ($c['kind'] !== $k) { continue; } ?><option value="<?= (int) $c['id'] ?>" <?= (int) ($coach[$k]['id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?>
              </select></div>
          <?php endforeach; ?>
          <button class="btn btn-secondary" type="submit">Save</button>
        </form>
        <?php endif; ?>
      </div>
    </section>
    <?php endif; ?>

    <section class="card" id="m-details"<?= $firstTab === 'details' ? '' : ' hidden' ?>>
      <div class="card-head"><div><h2>Details</h2></div><?php if (Auth::can('members.manage')): ?><a class="btn btn-ghost btn-sm" href="<?= url('/members/' . $id . '/edit') ?>">Edit</a><?php endif; ?></div>
      <div class="card-body">
        <dl class="kv">
          <dt>Gender</dt><dd><?= e($member['gender'] ? ucfirst($member['gender']) : 'Not given') ?></dd>
          <dt>Birthday</dt><dd><?= $member['dob'] ? fmt_date($member['dob']) : 'Not given' ?></dd>
          <dt>Email</dt><dd><?= e($member['email'] ?: 'Not given') ?></dd>
          <dt>Address</dt><dd><?= e($member['address'] ?: 'Not given') ?></dd>
          <dt>In emergency</dt><dd><?= e($member['emergency_name'] ?: 'Not given') ?><?= $member['emergency_phone'] ? ', <a href="tel:+91' . e($member['emergency_phone']) . '">' . e(fmt_phone($member['emergency_phone'])) . '</a>' : '' ?></dd>
          <dt>Blood group</dt><dd><?= e($member['blood_group'] ?: 'Not given') ?></dd>
          <dt>Health</dt><dd><?= $member['health_notes'] ? '<span class="text-warn medium">' . e($member['health_notes']) . '</span>' : 'Nothing noted' ?></dd>
        </dl>
        <form class="mt-3" method="post" action="<?= url('/members/' . $id . '/notes') ?>"><?= csrf_field() ?>
          <label class="label" for="notes">Notes for staff</label>
          <textarea class="textarea" id="notes" name="notes" maxlength="500" placeholder="Anything staff should know"><?= e($member['notes'] ?? '') ?></textarea>
          <button class="btn btn-secondary btn-sm mt-1" type="submit">Save note</button>
        </form>
      </div>
    </section>
  </div>
</div>

<?php if ($open && Auth::can('payments.collect') && $member['due_amount'] > 0): $amt = $collect > 0 ? min($collect, (float) $member['due_amount']) : (float) $member['due_amount']; ?>
<dialog class="modal" id="collect-modal"<?= $collect > 0 ? ' data-autoopen' : '' ?>>
  <form method="post" action="<?= url('/members/' . $id . '/collect') ?>"><?= csrf_field() ?>
    <div class="modal-head"><div><h2>Take dues from <?= e($first) ?></h2><p>They owe <?= money($member['due_amount']) ?> in all.</p></div></div>
    <div class="modal-body stack">
      <div class="field"><label class="label" for="c_amount">Amount received</label>
        <div class="input-group"><span class="prefix">₹</span><input class="input" id="c_amount" name="amount" type="number" min="1" max="<?= e((float) $member['due_amount']) ?>" step="1" value="<?= e($amt) ?>" required inputmode="numeric"></div></div>
      <div class="field"><span class="label">Paid by</span>
        <div class="seg seg-fill"><?php foreach ($methods as $k => $lbl): ?><label><input type="radio" name="method" value="<?= $k ?>" <?= $k === $fill['method'] ? 'checked' : '' ?>><span><?= $lbl ?></span></label><?php endforeach; ?></div></div>
      <details><summary class="small link" style="cursor:pointer">Paid on an earlier day?</summary>
        <div class="field mt-2"><label class="label" for="c_date">Date paid</label><input class="input" id="c_date" type="date" name="paid_on" max="<?= today() ?>" value="<?= today() ?>"></div></details>
      <?php if (!empty($gym['upi_id'])): ?>
        <div class="qr-box"><div class="qr" data-qr="<?= e(upi_link($gym['upi_id'], $gym['upi_name'] ?: $gym['name'], (float) $member['due_amount'], 'Dues ' . $member['member_code'])) ?>"></div>
          <div class="small muted">They can scan this with any UPI app to pay the full <?= money($member['due_amount']) ?> into your account.</div></div>
      <?php endif; ?>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary"><?= icon('check') ?> Save payment</button></div>
  </form>
</dialog>

<dialog class="modal" id="payby-modal">
  <form method="post" action="<?= url('/members/' . $id . '/pay-by') ?>"><?= csrf_field() ?>
    <div class="modal-head"><div><h2>When will <?= e($first) ?> pay?</h2><p>No dues reminder goes out before this day. On the day, they show up in “To do today”.</p></div></div>
    <div class="modal-body"><div class="field"><label class="label" for="pay_by">Date</label><input class="input" type="date" id="pay_by" name="pay_by" min="<?= today() ?>" max="<?= add_days(today(), 120) ?>" value="<?= e($member['pay_by'] ?? add_days(today(), 7)) ?>"></div></div>
    <div class="modal-foot">
      <?php if ($member['pay_by']): ?><button class="btn btn-ghost" type="submit" name="pay_by" value="" style="margin-right:auto">Remove the date</button><?php endif; ?>
      <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
  </form>
</dialog>
<?php endif; ?>

<?php if ($open && Auth::can('members.adjust') && $running): ?>
<dialog class="modal" id="days-modal">
  <form method="post" action="<?= url('/members/' . $id . '/days') ?>"><?= csrf_field() ?>
    <div class="modal-head"><div><h2>Give free days</h2><p>The plan ends later by this many days. The owner can see who gave them.</p></div></div>
    <div class="modal-body stack">
      <div class="field"><label class="label" for="d_days">Days</label><input class="input" id="d_days" type="number" name="days" min="1" max="180" value="7" required></div>
      <div class="field"><label class="label" for="d_reason">Why</label><input class="input" id="d_reason" name="reason" maxlength="160" required placeholder="For example: was ill, festival offer"></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">Give days</button></div>
  </form>
</dialog>

<dialog class="modal" id="pause-modal">
  <form method="post" action="<?= url('/members/' . $id . '/pause') ?>"><?= csrf_field() ?>
    <div class="modal-head"><div><h2>Pause the plan</h2><p>Going home, ill, or travelling? The days away are added at the end.</p></div></div>
    <div class="modal-body stack">
      <div class="fields keep-2">
        <div class="field"><label class="label" for="p_from">First day away</label><input class="input" id="p_from" type="date" name="from" value="<?= today() ?>" required></div>
        <div class="field"><label class="label" for="p_to">Last day away</label><input class="input" id="p_to" type="date" name="to" value="<?= add_days(today(), 6) ?>" required></div>
      </div>
      <div class="field"><label class="label" for="p_reason">Why <span class="opt">optional</span></label><input class="input" id="p_reason" name="reason" maxlength="160" placeholder="For example: going home for Chhath"></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">Pause</button></div>
  </form>
</dialog>

<dialog class="modal" id="transfer-modal">
  <form method="post" action="<?= url('/members/' . $id . '/transfer') ?>" data-confirm="Give all <?= $left ?> remaining days away?" data-confirm-note="<?= e($first) ?>’s plan ends today, and the other member gets the days." data-confirm-yes="Give the days"><?= csrf_field() ?>
    <div class="modal-head"><div><h2>Give days to another member</h2><p><?= e($first) ?> can’t come any more and a friend or family member will use the plan. The <?= $left ?> days left move to them.</p></div></div>
    <div class="modal-body"><div class="field"><label class="label" for="t_to">Their member ID or mobile number</label><input class="input" id="t_to" name="to" required placeholder="M-0012 or 98765 43210"></div></div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">Continue</button></div>
  </form>
</dialog>
<?php endif; ?>

<?php if ($open && $plans): ?>
<dialog class="modal" id="correct-modal">
  <form method="post" action=""><?= csrf_field() ?>
    <div class="modal-head"><div><h2>Put a plan right</h2><p>The money already paid moves to the right plan. Nothing is deleted; the owner can see the change.</p></div></div>
    <div class="modal-body stack">
      <div class="seg seg-fill"><label><input type="radio" name="do" value="change" checked><span>Change the plan</span></label><label><input type="radio" name="do" value="cancel"><span>Cancel it</span></label></div>
      <div class="fields keep-2">
        <div class="field"><label class="label" for="x_plan">Right plan</label><select class="select" id="x_plan" name="plan_id"><?php foreach ($plans as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?>, <?= money($p['price']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label class="label" for="x_start">Starts</label><input class="input" id="x_start" type="date" name="start_date"></div>
      </div>
      <div class="field"><label class="label" for="x_reason">What was wrong</label><input class="input" id="x_reason" name="reason" maxlength="160" required placeholder="For example: picked Monthly instead of Quarterly"></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
  </form>
</dialog>
<?php endif; ?>
