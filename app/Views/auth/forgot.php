<?php /** @var bool $sent @var bool $email */
$support = normalize_phone((string) config('support_phone', '')); ?>
<?php if ($sent): ?>
  <h1>Help is on the way</h1>
  <p class="lead">If that number or email has an account:</p>
  <div class="stack" style="gap:12px">
    <?php if ($email): ?><div class="row" style="align-items:flex-start"><?= icon('mail', 'text-good') ?><span><strong>Email on your account?</strong> A link is there now. Check spam too.</span></div><?php endif; ?>
    <div class="row" style="align-items:flex-start"><?= icon('users-round', 'text-good') ?><span><strong>Work at a gym?</strong> The owner has been told. They can send your link from the Staff page.</span></div>
    <div class="row" style="align-items:flex-start"><?= icon('crown', 'text-good') ?><span><strong>Own the gym?</strong> We’ll send your link on WhatsApp<?= $email ? ' if you have no email saved' : '' ?>.</span></div>
  </div>
  <?php if ($support): ?><a class="btn btn-wa btn-lg btn-block mt-4" href="<?= e(wa_link($support, 'Hi, I forgot my ' . config('app_name') . ' password.')) ?>"><?= icon('message-circle') ?> Message support</a><?php endif; ?>
<?php else: ?>
  <h1>Forgot your password?</h1>
  <p class="lead">You’ll get a link to choose a new one.</p>
  <form method="post" action="<?= url('/forgot') ?>" novalidate>
    <?= csrf_field() ?>
    <div class="field">
      <label class="label" for="login">Mobile number or email</label>
      <input class="input<?= invalid('login') ?>" id="login" name="login" value="<?= e(old('login')) ?>" autocomplete="username" inputmode="email" autofocus placeholder="98765 43210">
      <?= field_error('login') ?>
    </div>
    <button class="btn btn-primary btn-lg btn-block mt-2" type="submit">Get my link <?= icon('arrow-right') ?></button>
  </form>
<?php endif; ?>
<p class="auth-switch"><a class="strong" href="<?= url('/login') ?>">Back to sign in</a></p>
