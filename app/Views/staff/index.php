<?php
use App\Controllers\StaffController;
use App\Core\Auth;

/** @var array $staff @var ?int $limit @var int $used @var array $gym @var ?array $invite */
$full = $limit !== null && $used >= $limit;
$msg = $invite ? 'Hi ' . first_name($invite['name']) . ', ' . ($invite['why'] === 'new'
    ? 'you can now use ' . $gym['name'] . '’s gym software. Open this link to choose your password:'
    : 'open this link to choose a new password for ' . $gym['name'] . ':') . "\n" . $invite['link'] . "\nIt works once, for 3 days." : '';
?>
<div class="page-head">
  <div>
    <h1>Staff logins</h1>
    <p>Everyone gets their own login, so you always know who collected what.<?= $limit !== null ? ' ' . $used . ' of ' . $limit . ' used.' : '' ?></p>
  </div>
</div>

<?php if ($invite): ?>
  <section class="card mb-3" style="border-color:var(--brand-line)">
    <div class="card-head"><div><h2><?= e(first_name($invite['name'])) ?>’s link is ready</h2><p>Send it now. They open it and choose their own password; you never need to know it.</p></div></div>
    <div class="card-body">
      <div class="row wrap">
        <a class="btn btn-primary" href="<?= e(wa_link($invite['phone'], $msg)) ?>" target="_blank" rel="noopener"><?= icon('message-circle') ?> Send on WhatsApp</a>
        <input class="input mono" id="invite-link" value="<?= e($invite['link']) ?>" readonly style="flex:1;min-width:220px" aria-label="Link">
        <button class="btn btn-secondary" type="button" data-copy="#invite-link"><?= icon('copy') ?> Copy</button>
      </div>
    </div>
  </section>
<?php endif; ?>

<div class="grid grid-main">
  <div class="card" style="align-self:start">
    <div class="list">
      <?php foreach ($staff as $u): $owner = $u['role'] === 'owner'; $on = $u['status'] === 'active'; ?>
        <div class="list-item staff-item" <?= $on ? '' : 'style="opacity:.6"' ?>>
          <?= avatar($u['name']) ?>
          <div class="list-main">
            <span class="list-title"><?= e($u['name']) ?><?= (int) $u['id'] === Auth::id() ? ' <span class="subtle">(you)</span>' : '' ?></span>
            <div class="list-sub"><?= e(fmt_phone($u['phone'])) ?> · <span><?= !$on ? 'Login turned off' : ($u['last_login_at'] ? 'Last in' : 'Hasn’t signed in yet') ?></span><?php if ($on && $u['last_login_at']): ?> <span><?= e(time_ago($u['last_login_at'])) ?></span><?php endif; ?></div>
            <?php if ($on && $u['asked_at']): ?><div class="small strong text-warn">Forgot their password</div><?php endif; ?>
          </div>
          <?php if ($owner): ?>
            <span class="badge badge-brand"><?= icon('crown') ?>Owner</span>
          <?php else: ?>
            <div class="row wrap staff-actions">
              <?php if ($on): ?>
                <form method="post" action="<?= url('/staff/' . $u['id']) ?>"><?= csrf_field() ?>
                  <select class="select" name="role" data-auto-submit aria-label="Role of <?= e($u['name']) ?>" style="height:33px;font-size:13px;width:auto">
                    <?php foreach (StaffController::ROLES as $r => $_): ?><option value="<?= $r ?>" <?= $u['role'] === $r ? 'selected' : '' ?>><?= e(Auth::ROLE_LABELS[$r]) ?></option><?php endforeach; ?>
                  </select>
                </form>
                <form method="post" action="<?= url('/staff/' . $u['id'] . '/link') ?>"><?= csrf_field() ?><button class="btn btn-sm <?= $u['asked_at'] ? 'btn-primary' : 'btn-secondary' ?>" type="submit"><?= icon('key') ?> New link</button></form>
              <?php endif; ?>
              <form method="post" action="<?= url('/staff/' . $u['id'] . '/toggle') ?>" <?= $on ? 'data-confirm="Turn off ' . e($u['name']) . '’s login? They are signed out everywhere."' : '' ?>><?= csrf_field() ?><button class="btn btn-sm btn-ghost" type="submit"><?= $on ? 'Turn off' : 'Turn on' ?></button></form>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <form class="card" method="post" action="<?= url('/staff') ?>" novalidate style="align-self:start">
    <?= csrf_field() ?>
    <div class="card-head"><div><h2>Add someone</h2><p>They get a link to choose their password.</p></div></div>
    <div class="card-body stack" style="gap:14px">
      <?php if ($full): ?><div class="banner banner-warn" style="margin:0"><?= icon('info') ?><div class="small">All <?= $limit ?> logins are in use. Turn one off, or upgrade your plan.</div></div><?php endif; ?>
      <div class="field">
        <label class="label" for="name">Name</label>
        <input class="input<?= invalid('name') ?>" id="name" name="name" value="<?= e(old('name')) ?>" autocomplete="off">
        <?= field_error('name') ?>
      </div>
      <div class="field">
        <label class="label" for="phone">Mobile number</label>
        <div class="input-group prefix-wide"><span class="prefix">+91</span><input class="input<?= invalid('phone') ?>" id="phone" name="phone" value="<?= e(old('phone')) ?>" inputmode="numeric" maxlength="14" placeholder="98765 43210"></div>
        <?= field_error('phone') ?>
      </div>
      <div class="field">
        <span class="label">What they do</span>
        <div class="stack" style="gap:8px">
          <?php foreach (StaffController::ROLES as $r => $can): ?>
            <label class="choice">
              <input type="radio" name="role" value="<?= $r ?>" <?= old('role', 'receptionist') === $r ? 'checked' : '' ?>>
              <span class="choice-body"><span class="choice-title"><?= e(Auth::ROLE_LABELS[$r]) ?></span><span class="choice-meta"><?= e($can) ?></span></span>
              <span class="choice-tick"></span>
            </label>
          <?php endforeach; ?>
        </div>
        <?= field_error('role') ?>
      </div>
      <button class="btn btn-primary btn-block" type="submit"><?= icon('user-plus') ?> Add and get link</button>
    </div>
  </form>
</div>
