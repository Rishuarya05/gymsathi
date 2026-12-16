<?php
/** @var array $pending @var array $recent @var array $gym @var string $joinUrl */
use App\Core\Auth;

$poster = Auth::can('settings.manage'); // the joining poster lives in the owner's settings
?>
<div class="page-head">
  <div>
    <h1>Want to join</h1>
    <p>People who filled the joining form, and members who filled in their own details. Nothing is saved until you accept.</p>
  </div>
  <?php if ($poster): ?><div class="page-actions">
    <a class="btn btn-secondary" href="<?= url('/settings/join') ?>"><?= icon('qr-code') ?> Joining poster</a>
  </div><?php endif; ?>
</div>

<div class="grid grid-main">
  <div class="stack">
    <?php if (!$pending): ?>
      <div class="card empty">
        <?= illus('members') ?>
        <h3>No new requests</h3>
        <p>Put the joining poster at the desk, or share the link on WhatsApp. New people fill the form on their phone and show up here. No typing for your staff.</p>
        <?php if ($poster): ?><a class="btn btn-primary" href="<?= url('/settings/join') ?>"><?= icon('printer') ?> Get the poster</a><?php endif; ?>
      </div>
    <?php endif; ?>

    <?php foreach ($pending as $r): $details = $r['kind'] === 'details' && $r['old']; ?>
      <section class="card">
        <div class="card-body">
          <div class="row" style="align-items:flex-start;gap:16px">
            <?= avatar($r['name'], photo_url('media/requests/' . $r['id'] . '/photo', $r['photo_path']), 'xl') ?>
            <div style="min-width:0;flex:1">
              <div class="row-between wrap">
                <h2 style="font-size:16px"><?= e($r['name']) ?> <?php if ($details): ?><span class="badge badge-brand">Existing member</span><?php endif; ?><?php if ($r['friend_name']): ?> <span class="badge badge-active">Brought by <?= e(first_name($r['friend_name'])) ?></span><?php endif; ?></h2>
                <span class="small subtle"><?= e(time_ago($r['created_at'])) ?></span>
              </div>
              <div class="profile-meta">
                <span><?= icon('phone') ?><?= e(fmt_phone($r['phone'])) ?></span>
                <?php if ($r['gender']): ?><span><?= icon('user') ?><?= e(ucfirst($r['gender'])) ?><?= $r['dob'] ? ', ' . (int) (new DateTime($r['dob']))->diff(new DateTime())->y . ' years' : '' ?></span><?php endif; ?>
                <?php if ($r['goal']): ?><span><?= icon('target') ?><?= e($r['goal']) ?></span><?php endif; ?>
              </div>
              <?php if ($details): $labels = ['name' => 'Name', 'gender' => 'Gender', 'dob' => 'Birthday', 'email' => 'Email', 'address' => 'Address', 'emergency_name' => 'Emergency contact', 'emergency_phone' => 'Emergency number', 'blood_group' => 'Blood group', 'health_notes' => 'Health', 'goal' => 'Goal'];
                $changes = array_filter($labels, static fn($l, $k) => (string) ($r[$k] ?? '') !== '' && (string) ($r[$k] ?? '') !== (string) ($r['old'][$k] ?? ''), ARRAY_FILTER_USE_BOTH); ?>
                <p class="small muted mt-2">Filled in by <?= e(first_name($r['old']['name'])) ?> from their own page. Only what changed is shown.<?= $r['photo_path'] ? ' A new photo is included.' : '' ?></p>
                <div class="table-wrap mt-1"><table class="table"><thead><tr><th>Field</th><th>Now</th><th>New</th></tr></thead><tbody>
                  <?php foreach ($changes as $k => $l): ?><tr><td class="subtle"><?= $l ?></td><td class="subtle"><?= e(($r['old'][$k] ?? '') ?: 'Empty') ?></td><td class="medium"><?= e($r[$k]) ?></td></tr><?php endforeach; ?>
                  <?php if (!$changes): ?><tr><td colspan="3" class="subtle">Nothing new except<?= $r['photo_path'] ? ' the photo' : ' nothing' ?>.</td></tr><?php endif; ?>
                </tbody></table></div>
              <?php else: ?>
                <?php if ($r['plan_name']): ?><div class="chip mt-2"><?= icon('tag') ?> Wants <strong><?= e($r['plan_name']) ?></strong>, <?= money($r['plan_price']) ?></div><?php endif; ?>
                <?php $more = array_filter([$r['emergency_name'] ? 'In emergency: ' . $r['emergency_name'] . ($r['emergency_phone'] ? ', ' . fmt_phone($r['emergency_phone']) : '') : null, $r['blood_group'] ? 'Blood group ' . $r['blood_group'] : null, $r['address'] ?: null]); ?>
                <?php if ($more): ?><div class="small muted mt-2"><?= e(implode(' · ', $more)) ?></div><?php endif; ?>
              <?php endif; ?>
              <?php if ($r['health_notes']): ?><div class="banner banner-warn mt-2"><?= icon('heart-pulse') ?><div class="small"><strong>Health:</strong> <?= e($r['health_notes']) ?></div></div><?php endif; ?>
              <?php if (!$details && $r['phone_matches'] > 0): ?><div class="banner banner-info mt-2"><?= icon('info') ?><div class="small">A member with this number already exists. Check it isn’t the same person.</div></div><?php endif; ?>
            </div>
          </div>
        </div>
        <div class="card-foot row wrap">
          <form method="post" action="<?= url('/requests/' . $r['id'] . '/approve') ?>"><?= csrf_field() ?>
            <button class="btn btn-primary" type="submit"><?= icon('user-check') ?> <?= $details ? 'Save these details' : 'Accept and start a plan' ?></button></form>
          <a class="btn btn-wa" href="<?= e(wa_link($r['phone'], 'Hi ' . first_name($r['name']) . ', thank you for your form at ' . $gym['name'] . '.')) ?>" target="_blank" rel="noopener"><?= icon('message-circle') ?> WhatsApp</a>
          <form method="post" action="<?= url('/requests/' . $r['id'] . '/reject') ?>" class="push" data-confirm="<?= $details ? 'Don’t save these details?' : 'Decline ' . e($r['name']) . '?' ?>" data-confirm-note="The form and its photo are deleted." data-confirm-yes="Decline"><?= csrf_field() ?>
            <button class="btn btn-ghost" type="submit"><?= icon('x') ?> Decline</button></form>
        </div>
      </section>
    <?php endforeach; ?>
  </div>

  <div class="stack">
    <div class="card">
      <div class="card-head"><div><h2>Your join link</h2><p>Share it anywhere: WhatsApp status, Instagram, posters</p></div></div>
      <div class="card-body">
        <div class="qr-box" style="margin-top:0">
          <div class="qr" data-qr="<?= e($joinUrl) ?>"></div>
          <div class="small muted">Scan with any phone camera to open the form.</div>
        </div>
        <div class="input-group mt-2">
          <input class="input" id="join-url" value="<?= e($joinUrl) ?>" readonly style="padding-left:13px;padding-right:90px">
          <button class="btn btn-sm btn-soft" type="button" data-copy="#join-url" style="position:absolute;right:5px;top:5px">Copy</button>
        </div>
      </div>
    </div>

    <?php if ($recent): ?>
      <div class="card">
        <div class="card-head"><div><h2>Recently handled</h2></div></div>
        <div class="list mt-2">
          <?php foreach ($recent as $r): ?>
            <div class="list-item">
              <?= avatar($r['name'], null, 'sm') ?>
              <div class="list-main">
                <?php if ($r['member_id']): ?><a class="list-title" href="<?= url('/members/' . $r['member_id']) ?>"><?= e($r['name']) ?></a>
                <?php else: ?><span class="list-title"><?= e($r['name']) ?></span><?php endif; ?>
                <div class="list-sub"><?= e($r['reviewer'] ?? '') ?> · <?= e(time_ago($r['reviewed_at'])) ?></div>
              </div>
              <span class="badge <?= $r['status'] === 'approved' ? 'badge-active' : 'badge-expired' ?>"><?= icon($r['status'] === 'approved' ? 'circle-check' : 'circle-x') ?><?= e(ucfirst($r['status'])) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>
