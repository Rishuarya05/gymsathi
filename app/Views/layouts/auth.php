<!doctype html>
<html lang="<?= lang_code() ?>" data-theme="<?= theme() ?>" data-base="<?= e(App\Core\Request::basePath()) ?>">
<head><?php require APP_PATH . '/Views/partials/head.php'; ?></head>
<body>
<div class="auth">
  <section class="auth-form-wrap">
    <div class="row-between">
      <?php $class = ''; require APP_PATH . '/Views/partials/brand.php'; ?>
      <button class="btn btn-ghost btn-icon" type="button" data-theme-toggle aria-label="Switch between light and dark"><span class="t-sun"><?= icon('sun') ?></span><span class="t-moon"><?= icon('moon') ?></span></button>
    </div>
    <div class="auth-form"><?= $content ?></div>
    <div class="small subtle row wrap" style="justify-content:center"><a href="<?= url('/privacy') ?>">Privacy</a><a href="<?= url('/terms') ?>">Terms</a><span>Made in Bhagalpur, Bihar</span></div>
  </section>
  <section class="auth-side" aria-label="What it does">
    <canvas class="auth-bar" data-lift="form" data-lib="<?= asset('js/barbell.js') ?>" aria-hidden="true"></canvas>
    <div class="auth-side-in">
      <h2>Your members and your money, in order.</h2>
      <p>One place for renewals, dues, payments and visits. Most of it runs by itself.</p>
      <div class="auth-points">
        <div><?= icon('circle-check') ?> <span>Members pay your own UPI ID. We never hold your money.</span></div>
        <div><?= icon('circle-check') ?> <span>Payments can’t be deleted, only cancelled with a reason.</span></div>
        <div><?= icon('circle-check') ?> <span>Your full data as an Excel file, any time.</span></div>
      </div>
    </div>
  </section>
</div>
<?php $lift = true; ?>
<?php require APP_PATH . '/Views/partials/scripts.php'; ?>
</body>
</html>
