<?php /** @var array $rows @var int $total @var int $page @var int $per @var bool $only @var int $user @var array $staff */ $pages = max(1, (int) ceil($total / $per)); ?>
<div class="page-head">
  <div><h1>Staff activity</h1><p>Everything done in your gym, by whom and when. Things worth checking, like cancelled receipts and big discounts, are also sent to your phone.</p></div>
  <form class="page-actions" method="get" action="<?= url('/activity') ?>" data-free>
    <?php if ($only): ?><input type="hidden" name="show" value="check"><?php endif; ?>
    <select class="select" name="user" data-auto-submit aria-label="Person" style="width:auto"><option value="">Everyone</option><?php foreach ($staff as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $user === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select>
  </form>
</div>
<section class="card">
  <div class="toolbar"><nav class="tabs"><a class="tab <?= !$only ? 'is-active' : '' ?>" href="<?= url('/activity', ['user' => $user ?: null]) ?>">Everything</a><a class="tab <?= $only ? 'is-active' : '' ?>" href="<?= url('/activity', ['show' => 'check', 'user' => $user ?: null]) ?>">Worth checking</a></nav></div>
  <?php if (!$rows): ?><div class="empty empty-sm"><p>Nothing here.</p></div><?php else: ?>
  <div class="list">
    <?php foreach ($rows as $f): ?>
      <<?= $f['link'] ? 'a href="' . url($f['link']) . '"' : 'div' ?> class="list-item">
        <span class="ico ico-sm <?= e($f['tone']) ?>"><?= icon($f['icon']) ?></span>
        <span class="list-main" style="font-size:13.5px"><?php if ($f['who']): ?><b class="medium"><?= e($f['who']) ?></b> <?php endif; ?><?= e($f['text']) ?></span>
        <?php if ($f['sensitive']): ?><span class="badge badge-expiring">Check</span><?php endif; ?>
        <span class="small subtle nowrap" title="<?= e(fmt_datetime($f['at'])) ?>"><?= time_ago($f['at']) ?></span>
      </<?= $f['link'] ? 'a' : 'div' ?>>
    <?php endforeach; ?>
  </div>
  <?php if ($pages > 1): ?><div class="pager"><span>Page <?= $page ?> of <?= $pages ?></span><div class="row">
    <?php if ($page > 1): ?><a class="btn btn-sm btn-secondary" href="<?= url('/activity', ['show' => $only ? 'check' : null, 'user' => $user ?: null, 'page' => $page - 1]) ?>">Newer</a><?php endif; ?>
    <?php if ($page < $pages): ?><a class="btn btn-sm btn-secondary" href="<?= url('/activity', ['show' => $only ? 'check' : null, 'user' => $user ?: null, 'page' => $page + 1]) ?>">Older</a><?php endif; ?></div></div><?php endif; ?>
  <?php endif; ?>
</section>
