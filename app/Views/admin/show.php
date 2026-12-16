<?php
/** @var array $gym @var ?array $owner @var array $plans @var ?array $plan @var array $history @var array $counts @var string $access @var ?string $end @var ?int $daysLeft */
$defaultPlan = (int) old('saas_plan_id', $gym['saas_plan_id'] ?? ($plans[0]['id'] ?? 0));
?>
<div class="crumbs"><a href="<?= url('/admin') ?>">Gyms</a><?= icon('chevron-right') ?><?= e($gym['name']) ?></div>
<div class="page-head" style="margin-top:4px">
  <div>
    <h1><?= e($gym['name']) ?></h1>
    <p><?= e($gym['owner_name']) ?> · <?= e(fmt_phone($gym['phone'])) ?> · <?= e($gym['city'] ?: '—') ?> · code <?= e($gym['join_code']) ?></p>
  </div>
  <div class="page-actions">
    <a class="btn btn-wa" href="<?= e(wa_link($gym['phone'], 'Namaste ' . first_name($gym['owner_name']) . ' 🙏')) ?>" target="_blank" rel="noopener"><?= icon('message-circle') ?> WhatsApp owner</a>
  </div>
</div>

<section class="card stats mb-3">
  <div class="stat"><div class="stat-label">Status</div><div class="stat-value" style="font-size:20px"><?= e(ucfirst($gym['status'])) ?><?= $access !== 'ok' ? ' · ' . e($access) : '' ?></div>
    <div class="stat-meta">Ends <?= fmt_date($end) ?> (<?= e(relative_day($end)) ?>)</div></div>
  <div class="stat"><div class="stat-label">Plan</div><div class="stat-value" style="font-size:20px"><?= e($plan['name'] ?? '—') ?></div>
    <div class="stat-meta"><?= $plan ? money($plan['price_monthly']) . '/month' : '' ?></div></div>
  <div class="stat"><div class="stat-label">Members</div><div class="stat-value"><?= (int) $counts['members'] ?></div>
    <div class="stat-meta"><?= (int) $counts['active'] ?> active</div></div>
  <div class="stat"><div class="stat-label">Their collections this month</div><div class="stat-value"><?= money_short($counts['month_collection']) ?></div>
    <div class="stat-meta">Shows they’re using it</div></div>
</section>

<div class="grid grid-main">
  <div class="stack">
    <form class="card" method="post" action="<?= url('/admin/gyms/' . $gym['id'] . '/payment') ?>" novalidate>
      <?= csrf_field() ?>
      <div class="card-head"><div><h2>Record a payment</h2><p>Cash or UPI you collected from this gym. Extends their plan immediately.</p></div></div>
      <div class="card-body">
        <div class="fields">
          <div class="field">
            <label class="label" for="saas_plan_id">Plan</label>
            <select class="select" id="saas_plan_id" name="saas_plan_id" data-price-source>
              <?php foreach ($plans as $p): ?>
                <option value="<?= (int) $p['id'] ?>" data-price="<?= e($p['price_monthly']) ?>" <?= $defaultPlan === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?> — <?= money($p['price_monthly']) ?>/mo</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <span class="label">Months</span>
            <div class="seg">
              <?php foreach ([1, 3, 6, 12] as $m): ?>
                <label><input type="radio" name="months" value="<?= $m ?>" <?= (int) old('months', 1) === $m ? 'checked' : '' ?>><span><?= $m ?></span></label>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="field">
            <label class="label" for="amount">Amount received</label>
            <div class="input-group"><span class="prefix">₹</span><input class="input<?= invalid('amount') ?>" id="amount" name="amount" type="number" min="0" step="1" value="<?= e(old('amount', $plan['price_monthly'] ?? ($plans[0]['price_monthly'] ?? 0))) ?>" inputmode="numeric"></div>
            <?= field_error('amount') ?>
          </div>
          <div class="field">
            <span class="label">Method</span>
            <div class="seg">
              <?php foreach (['cash' => 'Cash', 'upi' => 'UPI', 'bank' => 'Bank'] as $k => $lbl): ?>
                <label><input type="radio" name="method" value="<?= $k ?>" <?= old('method', 'cash') === $k ? 'checked' : '' ?>><span><?= $lbl ?></span></label>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="field field-full">
            <label class="label" for="notes">Note <span class="opt">optional</span></label>
            <input class="input" id="notes" name="notes" value="<?= e(old('notes')) ?>" placeholder="e.g. Collected at gym, discount for 3 months">
          </div>
        </div>
        <p class="hint mt-2">New period starts <?= $end && $end >= today() ? 'the day after ' . fmt_date($end) : 'today' ?>.</p>
      </div>
      <div class="card-foot row"><button class="btn btn-primary" type="submit" style="margin-left:auto"><?= icon('check') ?> Record payment</button></div>
    </form>

    <div class="card">
      <div class="card-head"><div><h2>Payment history</h2></div></div>
      <?php if (!$history): ?>
        <div class="empty" style="padding:28px"><p>No payments recorded yet.</p></div>
      <?php else: ?>
        <div class="table-wrap mt-2"><table class="table table-cards">
          <thead><tr><th>Date</th><th>Period</th><th>Method</th><th>By</th><th class="num">Amount</th><th></th></tr></thead>
          <tbody><?php foreach ($history as $h): $void = ($h['status'] ?? 'completed') === 'void'; ?>
            <tr class="<?= $void ? 'is-void' : '' ?>"><td class="cell-first medium"><?= fmt_date($h['created_at']) ?><?= $void ? ' <span class="badge badge-void" title="' . e($h['void_reason'] ?? '') . '">Cancelled</span>' : '' ?></td>
              <td data-label="Period"><?= fmt_date($h['period_start'], 'j M') ?> to <?= fmt_date($h['period_end']) ?></td>
              <td data-label="Method"><?= e(payment_method_label($h['method'])) ?></td>
              <td data-label="By"><?= e($h['recorder'] ?? '') ?></td>
              <td class="num medium"><?= money($h['amount']) ?></td>
              <td><?php if (!$void): ?><div class="table-actions"><button class="btn btn-ghost btn-sm" type="button" data-modal-open="void-sub" data-action="<?= url('/admin/payments/' . $h['id'] . '/void') ?>" data-what="<?= e(money($h['amount']) . ', ' . fmt_date($h['created_at'])) ?>">Cancel</button></div><?php endif; ?></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
      <?php endif; ?>
    </div>
  </div>

  <div class="stack">
    <div class="card">
      <div class="card-head"><h2>Account</h2></div>
      <div class="card-body">
        <dl class="kv">
          <dt>Owner login</dt><dd><?= e($owner ? fmt_phone($owner['phone']) : '—') ?></dd>
          <dt>Last sign-in</dt><dd><?= e($owner && $owner['last_login_at'] ? time_ago($owner['last_login_at']) : 'never') ?></dd>
          <dt>Trial ends</dt><dd><?= fmt_date($gym['trial_ends_at']) ?></dd>
          <dt>Signed up</dt><dd><?= fmt_date($gym['created_at']) ?></dd>
        </dl>
      </div>
      <div class="card-foot row wrap">
        <form method="post" action="<?= url('/admin/gyms/' . $gym['id'] . '/login-link') ?>" target="_blank"><?= csrf_field() ?>
          <button class="btn btn-sm btn-wa" type="submit" title="Opens WhatsApp with a one-time link"><?= icon('key') ?> New password link</button>
        </form>
        <form method="post" action="<?= url('/admin/gyms/' . $gym['id'] . '/status') ?>"><?= csrf_field() ?>
          <input type="hidden" name="action" value="extend_trial">
          <button class="btn btn-sm btn-secondary" type="submit"><?= icon('calendar-plus') ?> +7 days trial</button>
        </form>
        <?php if ($gym['status'] === 'suspended'): ?>
          <form method="post" action="<?= url('/admin/gyms/' . $gym['id'] . '/status') ?>"><?= csrf_field() ?>
            <input type="hidden" name="action" value="activate">
            <button class="btn btn-sm btn-primary" type="submit">Re-activate</button>
          </form>
        <?php else: ?>
          <form method="post" action="<?= url('/admin/gyms/' . $gym['id'] . '/status') ?>" data-confirm="Suspend <?= e($gym['name']) ?>? Their staff won’t be able to sign in."><?= csrf_field() ?>
            <input type="hidden" name="action" value="suspend">
            <button class="btn btn-sm btn-ghost text-bad" type="submit"><?= icon('ban') ?> Suspend</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<dialog class="modal" id="void-sub">
  <form method="post" action=""><?= csrf_field() ?>
    <div class="modal-head"><div><h2>Cancel this payment?</h2><p data-fill="what"></p></div></div>
    <div class="modal-body"><p class="small muted mb-2">The gym’s paid-till date goes back to the last payment that is not cancelled.</p><div class="field"><label class="label" for="vs-reason">Why</label><input class="input" id="vs-reason" name="reason" required minlength="3" maxlength="160"></div></div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Keep it</button><button class="btn btn-danger" type="submit">Cancel payment</button></div>
  </form>
</dialog>
