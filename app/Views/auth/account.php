<?php /** @var array $user */ ?>
<div class="page-head">
  <div><h1>Change password</h1><p>For <?= e($user['name']) ?>, <?= e($user['phone'] ? fmt_phone($user['phone']) : $user['email']) ?>. Other phones and computers will be signed out.</p></div>
</div>
<form class="card" method="post" action="<?= url('/account') ?>" novalidate style="max-width:460px">
  <?= csrf_field() ?>
  <div class="card-body stack" style="gap:16px">
    <div class="field">
      <label class="label" for="current">Current password</label>
      <input class="input<?= invalid('current') ?>" id="current" name="current" type="password" autocomplete="current-password">
      <?= field_error('current') ?>
    </div>
    <div class="field">
      <label class="label" for="password">New password</label>
      <input class="input<?= invalid('password') ?>" id="password" name="password" type="password" autocomplete="new-password" placeholder="At least 8 characters">
      <?= field_error('password') ?>
    </div>
    <button class="btn btn-primary" type="submit"><?= icon('check') ?> Change password</button>
  </div>
</form>
