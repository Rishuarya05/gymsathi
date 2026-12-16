<?php
/** @var string $ym @var array $rows @var array $totals @var array $cats @var array $fill */
use App\Services\Money;

$path = '/expenses';
$sum = max(1, array_sum(array_column($cats, 'total')));
?>
<div class="page-head">
  <div><h1>Expenses</h1><p>Rent, salaries, electricity and everything else you pay. Profit is worked out from these.</p></div>
  <div class="page-actions">
    <?php require APP_PATH . '/Views/money/_month.php'; ?>
    <button class="btn btn-primary" type="button" data-modal-open="add"><?= icon('plus') ?> Add expense</button>
  </div>
</div>

<section class="kpis mb-3">
  <div class="kpi"><span class="kpi-l"><?= icon('indian-rupee') ?> Came in</span><span class="kpi-v"><?= money($totals['in']) ?></span><span class="kpi-m">Fees and shop</span></div>
  <div class="kpi"><span class="kpi-l"><?= icon('arrow-down') ?> Spent</span><span class="kpi-v"><?= money($totals['out']) ?></span><span class="kpi-m"><?= count(array_filter($rows, static fn($r) => !$r['voided_at'])) ?> expenses</span></div>
  <div class="kpi"><span class="kpi-l"><?= icon('trending-up') ?> Left over</span><span class="kpi-v <?= $totals['profit'] < 0 ? 'text-bad' : '' ?>"><?= money($totals['profit']) ?></span><span class="kpi-m"><?= $totals['in'] > 0 ? round($totals['profit'] / $totals['in'] * 100) . '% of what came in' : 'Nothing came in yet' ?></span></div>
</section>

<div class="grid grid-main">
  <section class="card">
    <?php if (!$rows): ?>
      <div class="empty"><?= illus('money') ?><h3>No expenses this month</h3><p>Add rent, salaries and bills here. Mark rent and salary as “every month” and they add themselves after that.</p>
        <button class="btn btn-primary" type="button" data-modal-open="add"><?= icon('plus') ?> Add expense</button></div>
    <?php else: ?>
    <div class="table-wrap">
      <table class="table table-cards">
        <thead><tr><th>What for</th><th>Date</th><th>Paid by</th><th>Added by</th><th class="num">Amount</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $void = (bool) $r['voided_at']; ?>
          <tr class="<?= $void ? 'is-void' : '' ?>">
            <td class="cell-first"><span class="medium"><?= e($r['category']) ?></span><?= $r['repeats'] || $r['repeat_of'] ? ' <span class="badge">Every month</span>' : '' ?><?= $void ? ' <span class="badge badge-void">Cancelled</span>' : '' ?>
              <?php if ($r['note']): ?><div class="sub"><?= e($r['note']) ?></div><?php endif; ?><?php if ($void): ?><div class="sub">Why: <?= e($r['void_reason']) ?></div><?php endif; ?></td>
            <td data-label="Date"><?= fmt_date($r['spent_on'], 'j M') ?></td>
            <td data-label="Paid by"><?= e(payment_method_label($r['method'])) ?></td>
            <td data-label="Added by"><?= e($r['by_name'] ?? 'Added by itself') ?></td>
            <td class="num medium"><?= money($r['amount']) ?></td>
            <td><?php if (!$void): ?><div class="table-actions"><button class="btn btn-ghost btn-sm" type="button" data-modal-open="void-expense" data-action="<?= url('/expenses/' . $r['id'] . '/void') ?>" data-what="<?= e($r['category'] . ', ' . money($r['amount'])) ?>">Cancel</button></div><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>
  <section class="card">
    <div class="card-head"><div><h2>Where the money went</h2><p><?= date('F', strtotime($ym . '-01')) ?></p></div></div>
    <div class="card-body">
      <?php if (!$cats): ?><p class="small subtle">Nothing yet.</p><?php endif; ?>
      <div class="hbars"><?php foreach ($cats as $c): ?>
        <div><div class="hbar-top"><span><?= e($c['category']) ?></span><b><?= money($c['total']) ?></b></div><div class="hbar-track"><span style="width:<?= round($c['total'] / $sum * 100, 1) ?>%"></span></div></div>
      <?php endforeach; ?></div>
    </div>
  </section>
</div>

<dialog class="modal" id="add"<?= error_for('amount') || error_for('category') || error_for('spent_on') ? ' data-autoopen' : '' ?>>
  <form method="post" action="<?= url('/expenses') ?>"><?= csrf_field() ?>
    <div class="modal-head"><div><h2>Add an expense</h2><p>Money that went out of the gym.</p></div></div>
    <div class="modal-body stack">
      <div class="fields keep-2">
        <div class="field"><label class="label" for="e_cat">What for</label>
          <select class="select" id="e_cat" name="category"><?php foreach (Money::CATEGORIES as $c): ?><option <?= old('category', $fill['category']) === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select><?= field_error('category') ?></div>
        <div class="field"><label class="label" for="e_amt">Amount</label><div class="input-group"><span class="prefix">₹</span><input class="input<?= invalid('amount') ?>" id="e_amt" name="amount" type="number" min="1" step="1" inputmode="numeric" required value="<?= e(old('amount', $fill['amount'])) ?>" autofocus></div><?= field_error('amount') ?></div>
        <div class="field"><label class="label" for="e_day">Date</label><input class="input" id="e_day" type="date" name="spent_on" max="<?= today() ?>" value="<?= e(old('spent_on', today())) ?>"><?= field_error('spent_on') ?></div>
        <div class="field"><span class="label">Paid by</span><div class="seg seg-fill"><?php foreach (['cash' => 'Cash', 'upi' => 'UPI', 'bank' => 'Bank'] as $k => $l): ?><label><input type="radio" name="method" value="<?= $k ?>" <?= old('method', $fill['method'] ?: 'cash') === $k ? 'checked' : '' ?>><span><?= $l ?></span></label><?php endforeach; ?></div></div>
      </div>
      <div class="field"><label class="label" for="e_note">Note <span class="opt">optional</span></label><input class="input" id="e_note" name="note" maxlength="160" value="<?= e(old('note')) ?>" placeholder="For example: trainer Ravi’s salary"></div>
      <label class="check"><input type="checkbox" name="repeats" value="1"> <span><b class="medium">Every month</b><br><span class="small subtle">Added again by itself on the same date each month. Good for rent and salaries.</span></span></label>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
  </form>
</dialog>

<dialog class="modal" id="void-expense">
  <form method="post" action=""><?= csrf_field() ?>
    <div class="modal-head"><div><h2>Cancel this expense?</h2><p data-fill="what"></p></div></div>
    <div class="modal-body"><div class="field"><label class="label" for="v_reason">Why</label><input class="input" id="v_reason" name="reason" required minlength="3" maxlength="160" placeholder="For example: entered twice"></div></div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Keep it</button><button class="btn btn-danger" type="submit">Cancel expense</button></div>
  </form>
</dialog>
