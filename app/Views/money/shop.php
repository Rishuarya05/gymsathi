<?php
/** @var array $products @var array $sales @var float $month @var bool $all */
use App\Core\Auth;

$manage = Auth::can('expenses.manage');
?>
<div class="page-head">
  <div><h1>Shop</h1><p>Water, protein, shakers, gloves. Tap an item to sell it; stock goes down by itself. <?= money($month) ?> sold this month.</p></div>
  <?php if ($manage): ?><div class="page-actions"><button class="btn btn-secondary" type="button" data-modal-open="product" data-values='{"id":"","name":"","price":"","stock":""}'><?= icon('plus') ?> Add an item</button></div><?php endif; ?>
</div>

<?php if (!$products): ?>
  <section class="card empty"><?= illus('money') ?><h3>Nothing in the shop yet</h3><p>Add what you sell at the desk. Sales count in the day’s money and the cash box.</p>
    <?php if ($manage): ?><button class="btn btn-primary" type="button" data-modal-open="product" data-values='{"id":"","name":"","price":"","stock":""}'>Add an item</button><?php endif; ?></section>
<?php else: ?>
<div class="tools mb-3">
  <?php foreach ($products as $p): $low = $p['stock'] !== null && (int) $p['stock'] <= 3; ?>
    <div class="tool" style="align-items:center">
      <span class="ico"><?= icon('shopping-bag') ?></span>
      <span style="flex:1;min-width:0"><b><?= e($p['name']) ?></b><small><?= money($p['price']) ?><?= $p['stock'] !== null ? ' · ' . ($low ? '<span class="text-bad">' . (int) $p['stock'] . ' left</span>' : (int) $p['stock'] . ' in stock') : '' ?></small></span>
      <?php if ($manage): ?><button class="btn btn-ghost btn-icon btn-sm" type="button" aria-label="Change" data-modal-open="product" data-values="<?= e(json_encode(['id' => $p['id'], 'name' => $p['name'], 'price' => (float) $p['price'], 'stock' => $p['stock']])) ?>"><?= icon('pencil') ?></button><?php endif; ?>
      <button class="btn btn-primary btn-sm" type="button" data-modal-open="sell" data-values="<?= e(json_encode(['product_id' => $p['id'], 'qty' => 1])) ?>" data-item="<?= e($p['name'] . ', ' . money($p['price']) . ' each') ?>">Sell</button>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($sales): ?>
<section class="card">
  <div class="card-head"><div><h2><?= $all ? 'All sales' : 'Last sales' ?></h2></div><?php if (!$all && count($sales) > 6): array_pop($sales); ?><a class="link small" href="<?= url('/shop', ['show' => 'all']) ?>">See all sales</a><?php endif; ?></div>
  <div class="table-wrap mt-2"><table class="table table-cards">
    <thead><tr><th>Item</th><th>When</th><th>Paid by</th><th>Sold by</th><th class="num">Amount</th><th></th></tr></thead>
    <tbody><?php foreach ($sales as $s): $void = (bool) $s['voided_at']; ?>
      <tr class="<?= $void ? 'is-void' : '' ?>">
        <td class="cell-first"><span class="medium"><?= (int) $s['qty'] > 1 ? (int) $s['qty'] . ' × ' : '' ?><?= e($s['item']) ?></span><?= $void ? ' <span class="badge badge-void">Cancelled</span>' : '' ?></td>
        <td data-label="When"><?= fmt_datetime($s['sold_at']) ?></td><td data-label="Paid by"><?= e(payment_method_label($s['method'])) ?></td><td data-label="Sold by"><?= e($s['by_name'] ?? '') ?></td>
        <td class="num medium"><?= money($s['amount']) ?></td>
        <td><?php if (!$void && Auth::can('payments.void')): ?><div class="table-actions"><button class="btn btn-ghost btn-sm" type="button" data-modal-open="void-sale" data-action="<?= url('/shop/' . $s['id'] . '/void') ?>" data-what="<?= e($s['item'] . ', ' . money($s['amount'])) ?>">Cancel</button></div><?php endif; ?></td>
      </tr>
    <?php endforeach; ?></tbody></table></div>
</section>
<?php endif; ?>

<dialog class="modal" id="sell">
  <form method="post" action="<?= url('/shop/sell') ?>"><?= csrf_field() ?><input type="hidden" name="product_id">
    <div class="modal-head"><div><h2>Sell</h2><p data-fill="item"></p></div></div>
    <div class="modal-body stack">
      <div class="field"><label class="label" for="s_qty">How many</label><input class="input" id="s_qty" type="number" name="qty" min="1" max="100" value="1"></div>
      <div class="field"><span class="label">Paid by</span><div class="seg seg-fill"><?php foreach (['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card'] as $k => $l): ?><label><input type="radio" name="method" value="<?= $k ?>" <?= $k === 'cash' ? 'checked' : '' ?>><span><?= $l ?></span></label><?php endforeach; ?></div></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Save sale</button></div>
  </form>
</dialog>

<?php if ($manage): ?>
<dialog class="modal" id="product">
  <form method="post" action="<?= url('/shop/product') ?>"><?= csrf_field() ?><input type="hidden" name="id">
    <div class="modal-head"><div><h2>Item</h2><p>Leave stock empty if you don’t want to count it.</p></div></div>
    <div class="modal-body stack">
      <div class="field"><label class="label" for="p_name">Name</label><input class="input" id="p_name" name="name" maxlength="80" required placeholder="For example: Water bottle 1 L"></div>
      <div class="fields keep-2">
        <div class="field"><label class="label" for="p_price">Price</label><div class="input-group"><span class="prefix">₹</span><input class="input" id="p_price" name="price" type="number" min="0" step="1" required></div></div>
        <div class="field"><label class="label" for="p_stock">In stock <span class="opt">optional</span></label><input class="input" id="p_stock" name="stock" type="number" min="0" step="1"></div>
      </div>
      <label class="check"><input type="checkbox" name="remove" value="1"> Remove this item from the shop</label>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
  </form>
</dialog>
<?php endif; ?>

<dialog class="modal" id="void-sale">
  <form method="post" action=""><?= csrf_field() ?>
    <div class="modal-head"><div><h2>Cancel this sale?</h2><p data-fill="what"></p></div></div>
    <div class="modal-body"><div class="field"><label class="label" for="vs_reason">Why</label><input class="input" id="vs_reason" name="reason" required minlength="3" maxlength="160"></div></div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Keep it</button><button class="btn btn-danger" type="submit">Cancel sale</button></div>
  </form>
</dialog>
