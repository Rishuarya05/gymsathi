<h1>Set up your gym</h1>
<p class="lead"><?= (int) config('trial_days') ?> days free, every feature unlocked. Takes under a minute.</p>

<form method="post" action="<?= url('/signup') ?>" novalidate>
  <?= csrf_field() ?>
    <input class="sr-only" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
  <div class="field">
    <label class="label" for="gym_name">Gym name</label>
    <input class="input<?= invalid('gym_name') ?>" id="gym_name" name="gym_name" value="<?= e(old('gym_name')) ?>" required autofocus placeholder="e.g. Iron Paradise Fitness">
    <?= field_error('gym_name') ?>
  </div>
  <div class="fields">
    <div class="field half">
      <label class="label" for="owner_name">Your name</label>
      <input class="input<?= invalid('owner_name') ?>" id="owner_name" name="owner_name" value="<?= e(old('owner_name')) ?>" required autocomplete="name">
      <?= field_error('owner_name') ?>
    </div>
    <div class="field half">
      <label class="label" for="city">City</label>
      <input class="input<?= invalid('city') ?>" id="city" name="city" value="<?= e(old('city', 'Bhagalpur')) ?>">
      <?= field_error('city') ?>
    </div>
  </div>
  <div class="field">
    <label class="label" for="phone">Mobile number</label>
    <div class="input-group prefix-wide">
      <span class="prefix">+91</span>
      <input class="input<?= invalid('phone') ?>" id="phone" name="phone" value="<?= e(old('phone')) ?>" required inputmode="numeric" autocomplete="tel-national" placeholder="98765 43210" maxlength="14">
    </div>
    <span class="hint">You’ll sign in with this number.</span>
    <?= field_error('phone') ?>
  </div>
  <div class="field">
    <label class="label" for="email">Email <span class="opt">optional</span></label>
    <input class="input<?= invalid('email') ?>" id="email" name="email" type="email" value="<?= e(old('email')) ?>" autocomplete="email">
    <?= field_error('email') ?>
  </div>
  <div class="field">
    <label class="label" for="password">Create a password</label>
    <input class="input<?= invalid('password') ?>" id="password" name="password" type="password" required autocomplete="new-password" placeholder="At least 8 characters">
    <?= field_error('password') ?>
  </div>
  <button class="btn btn-primary btn-lg btn-block mt-2" type="submit">Create my gym <?= icon('arrow-right') ?></button>
  <p class="hint mt-2" style="text-align:center">No card or payment needed for the trial.</p>
</form>

<p class="auth-switch">Already have an account? <a href="<?= url('/login') ?>" class="strong">Sign in</a></p>
