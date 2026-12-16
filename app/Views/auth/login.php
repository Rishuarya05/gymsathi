<h1>Welcome back</h1>
<p class="lead">Sign in to manage your gym.</p>

<form method="post" action="<?= url('/login') ?>" novalidate>
  <?= csrf_field() ?>
  <div class="field">
    <label class="label" for="login">Mobile number or email</label>
    <input class="input<?= invalid('login') ?>" id="login" name="login" value="<?= e(old('login')) ?>" autocomplete="username" inputmode="email" autofocus required placeholder="98765 43210">
  </div>
  <div class="field">
    <div class="row-between">
      <label class="label" for="password">Password</label>
      <a class="small strong" href="<?= url('/forgot') ?>">Forgot password?</a>
    </div>
    <input class="input<?= invalid('login') ?>" id="password" name="password" type="password" autocomplete="current-password" required placeholder="••••••••">
    <?= field_error('login') ?>
  </div>
  <button class="btn btn-primary btn-lg btn-block mt-2" type="submit">Sign in <?= icon('arrow-right') ?></button>
</form>

<p class="auth-switch">New here? <a href="<?= url('/signup') ?>" class="strong">Start a free <?= (int) config('trial_days') ?>-day trial</a></p>
