<?php
/** Brand mark + wordmark. $class lets callers add layout classes. */
?>
<a href="<?= url('/') ?>" class="brand <?= e($class ?? '') ?>" aria-label="<?= e(config('app_name')) ?> home">
  <span class="brand-mark"><?= brand_mark_svg() ?></span>
  <span class="brand-name"><?= e(config('app_name')) ?></span>
</a>
