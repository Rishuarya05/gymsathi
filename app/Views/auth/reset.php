<?php /** @var string $token @var ?array $user */ ?>
<?php if (!$user): ?>
  <h1>This link is used up</h1>
  <p class="lead">Links work once and for a limited time. Ask for a new one; it takes a minute.</p>
  <a class="btn btn-primary btn-lg btn-block" href="<?= url('/forgot') ?>">Get a new link <?= icon('arrow-right') ?></a>
  <p class="auth-switch"><a class="strong" href="<?= url('/login') ?>">Back to sign in</a></p>
<?php else: ?>
  <h1>Hi <?= e(first_name($user['name'])) ?></h1>
  <p class="lead">Choose your password. You’ll sign in with it and <?= $user['phone'] ? '+91 ' . e(fmt_phone($user['phone'])) : e($user['email']) ?>.</p>
  <form method="post" action="<?= url('/reset/' . $token) ?>" novalidate>
    <?= csrf_field() ?>
    <input type="text" name="username" value="<?= e($user['phone'] ?: $user['email']) ?>" autocomplete="username" class="sr-only" tabindex="-1" aria-hidden="true" readonly>
    <div class="field">
      <label class="label" for="password">New password</label>
      <input class="input<?= invalid('password') ?>" id="password" name="password" type="password" autocomplete="new-password" minlength="8" autofocus placeholder="At least 8 characters">
      <?= field_error('password') ?>
    </div>
    <button class="btn btn-primary btn-lg btn-block mt-2" type="submit">Save and sign in <?= icon('arrow-right') ?></button>
  </form>
<?php endif; ?>
