<?php
/** @var string $show @var array $rows @var array $counts @var array $gym */
use App\Controllers\DeskController;
?>
<div class="page-head">
  <div><h1>Only asked</h1><p>People who asked about joining. Call them, then tell us what they said. We bring them back on the right day.<?= (int) $counts['total'] ? ' ' . (int) $counts['joined'] . ' of ' . (int) $counts['total'] . ' joined so far.' : '' ?></p></div>
  <div class="page-actions"><button class="btn btn-primary" type="button" data-modal-open="add"><?= icon('plus') ?> Add enquiry</button></div>
</div>
<section class="card">
  <div class="toolbar">
    <nav class="tabs"><a class="tab <?= $show === 'open' ? 'is-active' : '' ?>" href="<?= url('/enquiries') ?>">To follow up <span class="n"><?= (int) $counts['open'] ?></span></a><a class="tab <?= $show === 'closed' ? 'is-active' : '' ?>" href="<?= url('/enquiries', ['show' => 'closed']) ?>">Closed</a></nav>
    <?php if ((int) $counts['due'] > 0 && $show === 'open'): ?><span class="badge badge-expiring push"><?= (int) $counts['due'] ?> to call today</span><?php endif; ?>
  </div>
  <?php if (!$rows): ?>
    <div class="empty"><?= illus('members') ?><h3><?= $show === 'open' ? 'No one to call' : 'Nothing closed yet' ?></h3><p>When someone walks in or calls to ask about fees, add them here. People who ask on your website are added by themselves.</p></div>
  <?php else: ?>
  <div class="list">
    <?php foreach ($rows as $r): $late = $r['status'] === 'open' && $r['follow_on'] && $r['follow_on'] <= today(); ?>
      <div class="list-row" style="flex-wrap:wrap">
        <?= avatar($r['name'], null) ?>
        <div class="list-main" style="min-width:180px">
          <span class="list-title"><?= e($r['name']) ?></span>
          <span class="list-sub"><?= e(fmt_phone($r['phone'])) ?> · <span><?= e(DeskController::SOURCES[$r['source']] ?? $r['source']) ?></span> · <span>asked <?= e(time_ago($r['created_at'])) ?></span><?= $r['note'] ? ' · ' . e($r['note']) : '' ?></span>
        </div>
        <?php if ($r['status'] === 'open'): ?>
          <span class="badge <?= $late ? 'badge-expiring' : '' ?>"><?= $late ? 'Call today' : 'Call ' . e(relative_day($r['follow_on'])) ?></span>
          <div class="ask-do">
            <a class="btn <?= $late ? 'btn-primary' : 'btn-secondary' ?> btn-sm" href="tel:+91<?= e($r['phone']) ?>"><?= icon('phone') ?> Call</a>
            <a class="btn btn-wa btn-sm" target="_blank" rel="noopener" aria-label="Message on WhatsApp" title="Message on WhatsApp" href="<?= e(wa_link($r['phone'], 'Hi ' . first_name($r['name']) . ', thank you for asking about ' . $gym['name'] . '. Come for a free trial session any day this week. See you!')) ?>"><?= icon('message-circle') ?></a>
            <div class="user-menu">
              <button class="btn btn-secondary btn-sm" type="button" data-dropdown="ask<?= (int) $r['id'] ?>" aria-haspopup="true" aria-expanded="false"><span>What did they say?</span> <?= icon('chevron-down') ?></button>
              <form class="dropdown" id="ask<?= (int) $r['id'] ?>" method="post" action="<?= url('/enquiries/' . $r['id']) ?>"><?= csrf_field() ?>
                <button name="do" value="joined" type="submit"><?= icon('user-plus') ?> They are joining</button>
                <button name="later" value="1" type="submit"><?= icon('calendar') ?> Call again tomorrow</button>
                <button name="later" value="3" type="submit"><?= icon('calendar') ?> Call again in 3 days</button>
                <button name="later" value="7" type="submit"><?= icon('calendar') ?> Call again in a week</button>
                <button name="later" value="30" type="submit"><?= icon('calendar') ?> Call again in a month</button>
                <button class="danger" name="do" value="lost" type="submit"><?= icon('x') ?> Not interested</button>
              </form>
            </div>
          </div>
        <?php else: ?>
          <span class="badge <?= $r['status'] === 'joined' ? 'badge-active' : '' ?>"><?= $r['status'] === 'joined' ? 'Joined' : 'Not interested' ?></span>
          <?php if ($r['status'] === 'lost'): ?><form method="post" action="<?= url('/enquiries/' . $r['id']) ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" name="do" value="open">Open again</button></form><?php endif; ?>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

<dialog class="modal" id="add"<?= error_for('name') || error_for('phone') ? ' data-autoopen' : '' ?>>
  <form method="post" action="<?= url('/enquiries') ?>"><?= csrf_field() ?>
    <div class="modal-head"><div><h2>Add an enquiry</h2><p>Someone who asked but hasn’t joined yet.</p></div></div>
    <div class="modal-body stack">
      <div class="fields keep-2">
        <div class="field"><label class="label" for="q_name">Name</label><input class="input<?= invalid('name') ?>" id="q_name" name="name" required value="<?= e(old('name')) ?>"><?= field_error('name') ?></div>
        <div class="field"><label class="label" for="q_phone">Mobile</label><input class="input<?= invalid('phone') ?>" id="q_phone" name="phone" required inputmode="numeric" value="<?= e(old('phone')) ?>"><?= field_error('phone') ?></div>
        <div class="field"><label class="label" for="q_src">How they came</label><select class="select" id="q_src" name="source"><?php foreach (DeskController::SOURCES as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label class="label" for="q_on">Call them on</label><input class="input" id="q_on" type="date" name="follow_on" min="<?= today() ?>" value="<?= add_days(today(), 2) ?>"></div>
      </div>
      <div class="field"><label class="label" for="q_note">Note <span class="opt">optional</span></label><input class="input" id="q_note" name="note" maxlength="255" placeholder="For example: wants evening batch, asked about yearly price"></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
  </form>
</dialog>
