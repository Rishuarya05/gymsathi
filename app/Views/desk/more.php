<?php
/** @var array $gym */
use App\Services\Menu;

?>
<div class="page-head">
  <div><h1>Gym tools</h1><p>Open what you need. Nothing here has to be set up before you can take fees.</p></div>
</div>
<div class="stack">
<?php foreach (Menu::tools() as $group => $pages): ?>
  <section>
    <h2 class="section-title"><?= e($group) ?></h2>
    <div class="tools rise">
      <?php foreach ($pages as [$href, $label, $ico, , $line]): ?>
        <a class="tool" href="<?= url($href) ?>"><span class="ico"><?= icon($ico) ?></span><span><b><?= e($label) ?></b><small><?= e($line) ?></small></span></a>
      <?php endforeach; ?>
    </div>
  </section>
<?php endforeach; ?>
  <section>
    <h2 class="section-title">Looks and language</h2>
    <div class="tools">
      <button class="tool" type="button" data-theme-toggle style="border:0;text-align:left;font:inherit;color:inherit;cursor:pointer"><span class="ico"><span class="t-sun"><?= icon('sun') ?></span><span class="t-moon"><?= icon('moon') ?></span></span><span><b>Light or dark</b><small>Pick what is easier on your eyes. Only for you.</small></span></button>
      <div class="tool"><span class="ico"><?= icon('languages') ?></span><span style="flex:1"><b>Language</b><?php require APP_PATH . '/Views/partials/lang.php'; ?></span></div>
    </div>
  </section>
</div>
