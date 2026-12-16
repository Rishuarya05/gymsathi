<?php /** Month switcher. @var string $ym @var string $path */
$monthBefore = date('Y-m', strtotime($ym . '-01 -1 month'));
$monthAfter = date('Y-m', strtotime($ym . '-01 +1 month'));
?>
<div class="row" style="gap:4px">
  <a class="btn btn-secondary btn-icon" href="<?= url($path, ['month' => $monthBefore]) ?>" aria-label="Month before"><?= icon('chevron-left') ?></a>
  <span class="btn btn-secondary" style="pointer-events:none;min-width:128px"><?= date('F Y', strtotime($ym . '-01')) ?></span>
  <?php if ($monthAfter <= date('Y-m')): ?><a class="btn btn-secondary btn-icon" href="<?= url($path, ['month' => $monthAfter]) ?>" aria-label="Next month"><?= icon('chevron-right') ?></a><?php endif; ?>
</div>
