<?php
$toast = App\Core\Session::getFlash('toast');
if ($toast): ?>
<span hidden data-toast="<?= e($toast['message']) ?>" data-toast-type="<?= e($toast['type']) ?>"></span>
<?php endif; ?>
<?php if (!empty($content) && preg_match('/data-(qr|upi-qr|pay-qr|posters|billing)\b/', $content)): ?><script src="<?= asset('js/vendor/qrcode.js') ?>"></script>
<?php endif; ?><?php if ($words = App\Services\Lang::scriptWords()): ?><script type="application/json" id="gs-words"><?= json_encode($words, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?><script src="<?= asset('js/app.js') ?>"></script>
<script src="<?= asset('js/motion.js') ?>"></script>
<?php $live3d = !empty($lift) || str_contains((string) ($content ?? ''), 'data-lift='); // a page with the 3D barbell on it ?>
<?php foreach ([...($scripts ?? []), ...($live3d ? ['js/lift.js'] : [])] as $s): ?>
<script<?= in_array($s, ['js/landing.js', 'js/lift.js'], true) ? ' type="module"' : '' ?> src="<?= asset($s) ?>"></script>
<?php endforeach; ?>
