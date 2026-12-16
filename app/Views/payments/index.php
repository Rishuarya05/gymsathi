<?php
use App\Core\Auth;

/** @var array $ranges @var string $range @var ?string $method @var ?string $from @var ?string $to @var array $byMethod @var array $voided @var array $payments @var int $total @var int $page @var int $perPage */
$grand = array_sum(array_column($byMethod, 'total'));
$count = array_sum(array_column($byMethod, 'n'));
$methodIcons = ['cash' => 'banknote', 'upi' => 'smartphone', 'card' => 'credit-card', 'bank' => 'landmark', 'cheque' => 'file-text', 'online' => 'globe'];
$pages = max(1, (int) ceil($total / $perPage));
?>
<div class="page-head">
  <div>
    <h1>Fees received</h1>
    <p><?= $from ? fmt_date($from) . ($to !== $from ? ' to ' . fmt_date($to) : '') : 'All time' ?> · each payment shows who took it</p>
  </div>
  <nav class="tabs" aria-label="Date range">
    <?php foreach ($ranges as $k => $lbl): ?>
      <a class="tab <?= $range === $k ? 'is-active' : '' ?>" href="<?= url('/payments', ['range' => $k]) ?>"><?= e($lbl) ?></a>
    <?php endforeach; ?>
  </nav>
</div>

<section class="three" aria-label="Totals">
  <div class="fig"><b data-countup><?= money($grand) ?></b><span>received in <?= $count ?> <?= plural($count, 'payment') ?></span></div>
  <?php foreach (array_slice($byMethod, 0, 2) as $bm): ?><div class="fig"><b><?= money($bm['total']) ?></b><span>by <?= e(payment_method_label($bm['method'])) ?></span></div><?php endforeach; ?>
</section>
<?php if ((int) $voided['n'] > 0): ?><p class="muted mb-3"><?= (int) $voided['n'] ?> <?= plural((int) $voided['n'], 'receipt') ?> cancelled, <?= money($voided['total']) ?>. The reason is on each one.</p><?php endif; ?>

<div class="card">
  <?php if (count($byMethod) > 1 || $method): ?>
    <div class="toolbar">
      <span class="small subtle medium">Paid by</span>
      <div class="tabs">
        <a class="tab <?= !$method ? 'is-active' : '' ?>" href="<?= url('/payments', ['range' => $range]) ?>">All</a>
        <?php foreach ($byMethod as $bm): ?>
          <a class="tab <?= $method === $bm['method'] ? 'is-active' : '' ?>" href="<?= url('/payments', ['range' => $range, 'method' => $bm['method']]) ?>"><?= e(payment_method_label($bm['method'])) ?> <span class="n"><?= (int) $bm['n'] ?></span></a>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <?php if (!$payments): ?>
    <div class="empty">
      <?= illus('money') ?>
      <h3>No payments <?= $range === 'all' ? 'yet' : 'in this period' ?></h3>
      <p>Payments show up here as soon as you renew a member or take dues.</p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table table-cards is-people">
        <thead><tr><th>Member</th><th class="num">Amount</th><th>When</th><th><span class="sr-only">Receipt</span></th></tr></thead>
        <tbody>
        <?php foreach ($payments as $p): $void = $p['status'] === 'void'; ?>
          <tr class="is-link<?= $void ? ' is-void' : '' ?>">
            <td class="cell-first"><div class="cell-member"><?= avatar($p['member_name'], member_photo_url($p)) ?><div><a class="name" href="<?= url('/payments/' . $p['id'] . '/receipt') ?>"><?= e($p['member_name']) ?></a><div class="sub">Receipt #<?= (int) $p['receipt_no'] ?><?= $void ? ' · cancelled: ' . e($p['void_reason']) : '' ?></div></div></div></td>
            <td class="num strong"><?= money($p['amount']) ?></td>
            <td data-label="When"><div><?= fmt_date($p['paid_at'], 'j M, g:i a') ?><div class="sub"><?= e(payment_method_label($p['method'])) ?>, taken by <?= e($p['received_by_name'] ? first_name($p['received_by_name']) : 'itself') ?></div></div></td>
            <td><div class="table-actions"><a class="btn btn-sm btn-secondary" href="<?= url('/payments/' . $p['id'] . '/receipt') ?>">Receipt</a></div></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($pages > 1): ?>
      <div class="pager">
        <span>Showing <?= ($page - 1) * $perPage + 1 ?>–<?= min($total, $page * $perPage) ?> of <?= $total ?></span>
        <div class="row">
          <?php if ($page > 1): ?><a class="btn btn-sm btn-secondary" href="<?= url('/payments', ['range' => $range, 'method' => $method, 'page' => $page - 1]) ?>">Prev</a><?php endif; ?>
          <?php if ($page < $pages): ?><a class="btn btn-sm btn-secondary" href="<?= url('/payments', ['range' => $range, 'method' => $method, 'page' => $page + 1]) ?>">Next</a><?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php require APP_PATH . '/Views/payments/_void_modal.php'; ?>
