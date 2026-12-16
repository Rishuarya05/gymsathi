<?php
/** @var array $members @var array $filters @var string $filter @var array $counts @var string $q @var int $total @var int $page @var int $perPage @var array $gym @var array|null $remind @var array $reminded @var int|null $room */
use App\Core\Auth;
use App\Services\Reminders;

$pages = max(1, (int) ceil($total / $perPage));
$link = static fn(array $more = []) => url('/members', $more + ['filter' => $filter === 'all' ? null : $filter, 'q' => $q]);
?>
<div class="page-head">
  <div>
    <h1>Members</h1>
    <p><?= number_format((int) $counts['all']) ?> <?= plural((int) $counts['all'], 'member') ?>, <?= number_format((int) $counts['active']) ?> with a running plan<?= $room !== null && $room <= 10 ? ' · room for ' . $room . ' more on your plan' : '' ?></p>
  </div>
  <div class="page-actions">
    <?php if (Auth::can('members.remove')): ?><a href="<?= url('/members/import') ?>" class="btn btn-secondary"><?= icon('import') ?> Import from Excel</a><?php endif; ?>
    <?php if (Auth::can('members.manage')): ?><a href="<?= url('/members/new') ?>" class="btn btn-primary"><?= icon('user-plus') ?> Add member</a><?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="toolbar">
    <nav class="tabs" aria-label="Show">
      <?php foreach ($filters as $key => [$label]): ?>
        <a class="tab <?= $filter === $key ? 'is-active' : '' ?>" href="<?= url('/members', ['filter' => $key === 'all' ? null : $key, 'q' => $q]) ?>"><?= e($label) ?> <span class="n"><?= (int) $counts[$key] ?></span></a>
      <?php endforeach; ?>
    </nav>
    <form class="search" method="get" action="<?= url('/members') ?>" style="margin-left:auto" data-free>
      <?= icon('search') ?>
      <?php if ($filter !== 'all'): ?><input type="hidden" name="filter" value="<?= e($filter) ?>"><?php endif; ?>
      <input class="search-input" type="search" name="q" value="<?= e($q) ?>" placeholder="Name, phone or member ID" aria-label="Search members">
    </form>
  </div>

  <?php if (!$members): ?>
    <div class="empty">
      <?= illus($q !== '' ? 'search' : 'members') ?>
      <?php if ($q !== ''): ?>
        <h3>No one matches “<?= e($q) ?>”</h3>
        <p>Check the spelling, or search by phone number or member ID.</p>
      <?php elseif ($filter === 'all'): ?>
        <h3>Add your first member</h3>
        <p>Have a list in Excel? Bring everyone in at once. Or add one person in half a minute.</p>
        <div class="row wrap" style="justify-content:center">
          <?php if (Auth::can('members.remove')): ?><a href="<?= url('/members/import') ?>" class="btn btn-primary"><?= icon('import') ?> Import from Excel</a><?php endif; ?>
          <a href="<?= url('/members/new') ?>" class="btn btn-secondary"><?= icon('user-plus') ?> Add one</a>
        </div>
      <?php else: ?>
        <h3>Nobody here</h3>
        <p>No member is in “<?= e($filters[$filter][0]) ?>” right now.</p>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table table-cards is-people">
        <thead><tr><th>Member</th><th>Plan</th><th class="num">To pay</th><th>Status</th><th><span class="sr-only">Action</span></th></tr></thead>
        <tbody>
        <?php foreach ($members as $m): $s = member_status($m); $text = $remind && $filter !== 'removed' ? Reminders::textFor($gym, $remind, $m) : null; ?>
          <tr class="is-link" data-href="<?= url('/members/' . $m['id']) ?>">
            <td class="cell-first"><div class="cell-member"><?= avatar($m['name'], member_photo_url($m)) ?><div style="min-width:0"><a class="name" href="<?= url('/members/' . $m['id']) ?>"><?= e($m['name']) ?></a><div class="sub"><?= e(fmt_phone($m['phone'])) ?></div></div></div></td>
            <td data-label="Plan" class="<?= $m['plan_name'] ? '' : 'is-empty' ?>"><div><?= e($m['plan_name'] ?: '') ?><?php if ($m['expires_on']): ?><div class="sub"><?= $s['key'] === 'expired' ? 'Ended' : 'Till' ?> <?= fmt_date($m['expires_on'], 'j M Y') ?><?= $filter === 'away' && $m['last_visit'] ? ' · last came ' . e(relative_day(substr($m['last_visit'], 0, 10))) : '' ?></div><?php endif; ?></div></td>
            <td data-label="To pay" class="num <?= $m['due_amount'] > 0 ? 'text-bad strong' : 'is-empty' ?>"><?= $m['due_amount'] > 0 ? money($m['due_amount']) : '' ?></td>
            <td class="cell-status"><?= status_badge($m) ?></td>
            <td><div class="table-actions">
              <?php if (isset($reminded[(int) $m['id']])): ?><span class="badge badge-active"><?= icon('check') ?> Reminded</span>
              <?php elseif ($text): ?><a class="btn btn-sm btn-wa" href="<?= e(wa_link($m['phone'], $text)) ?>" target="_blank" rel="noopener" data-reminded="<?= (int) $m['id'] ?>"><?= icon('message-circle') ?> Remind</a>
              <?php elseif ($s['key'] === 'new' && $filter !== 'removed' && Auth::can('payments.collect')): ?><a class="btn btn-sm btn-secondary" href="<?= url('/members/' . $m['id'] . '/renew') ?>">Start plan</a><?php endif; ?>
            </div></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($pages > 1): ?>
      <div class="pager">
        <span><?= ($page - 1) * $perPage + 1 ?> to <?= min($total, $page * $perPage) ?> of <?= $total ?></span>
        <div class="row">
          <?php if ($page > 1): ?><a class="btn btn-sm btn-secondary" href="<?= $link(['page' => $page - 1]) ?>"><?= icon('chevron-left') ?> Back</a><?php endif; ?>
          <?php if ($page < $pages): ?><a class="btn btn-sm btn-secondary" href="<?= $link(['page' => $page + 1]) ?>">Next <?= icon('chevron-right') ?></a><?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>
