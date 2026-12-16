<?php
/** @var string|null $title @var string|null $desc @var bool|null $index @var bool|null $public @var string|null $manifest */
$fullTitle = isset($title) ? $title . ' · ' . config('app_name') : config('app_name') . ': ' . config('tagline');
$dark = ($forceTheme ?? theme()) === 'dark';
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="<?= $dark ? '#0d0f13' : '#f6f7f9' ?>">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<?php if (empty($index)): ?><meta name="robots" content="noindex"><?php endif; ?>
<?php if (!empty($desc)): ?>
<meta name="description" content="<?= e($desc) ?>">
<meta property="og:title" content="<?= e($fullTitle) ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:type" content="website">
<meta property="og:image" content="<?= e($ogImage ?? full_url('/assets/img/icon-512.png')) ?>">
<?php endif; ?>
<?php if (!empty($manifest)): ?>
<link rel="manifest" href="<?= e($manifest) ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="apple-touch-icon" href="<?= asset('img/icon-192.png') ?>">
<?php endif; ?>
<title><?= e($fullTitle) ?></title>
<link rel="icon" href="data:image/svg+xml,<?= rawurlencode(brand_mark_svg()) ?>">
<link rel="preload" href="<?= asset('fonts/Geist-Variable.woff2') ?>" as="font" type="font/woff2" crossorigin>
<?php if (!empty($object3d)): ?><link rel="preload" href="<?= asset('img/3d/' . $object3d . '.webp') ?>" as="image" type="image/webp">
<?php endif; ?>
<style>
  <?php if (!empty($object3d)): ?>:root { --obj: url("<?= asset('img/3d/' . $object3d . '.webp') ?>"); }
  <?php endif; ?>@font-face { font-family: "Geist"; src: url("<?= asset('fonts/Geist-Variable.woff2') ?>") format("woff2"); font-weight: 100 900; font-display: swap; }
  @font-face { font-family: "Geist Mono"; src: url("<?= asset('fonts/GeistMono-Variable.woff2') ?>") format("woff2"); font-weight: 100 900; font-display: swap; }
</style>
<script src="<?= asset('js/vt.js') ?>"></script>
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<?php if (!empty($public)): ?><link rel="stylesheet" href="<?= asset('css/public.css') ?>"><?php endif; ?>
<link rel="stylesheet" href="<?= asset('css/flair.css') ?>">
<?php foreach (($styles ?? []) as $s): ?><link rel="stylesheet" href="<?= asset($s) ?>">
<?php endforeach; ?>
