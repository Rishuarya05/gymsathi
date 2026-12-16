<?php /** @var array $machine @var array $gym @var array $problems @var bool $sent */ ?>
<main class="pub-narrow">
  <div class="center mb-3"><div class="small muted"><?= e($gym['name']) ?></div><h1 class="mt-1"><?= e($machine['name']) ?></h1></div>
  <?php if ($sent): ?>
    <section class="card card-body center rise"><?= illus('done') ?><h2>Thank you</h2><p class="muted mt-1">The gym has been told. Please use another machine for now.</p></section>
  <?php else: ?>
  <form class="card card-body stack" method="post" action="<?= url('/fix/' . $machine['code']) ?>"><?= csrf_field() ?>
    <h2>What’s wrong with it?</h2>
    <div class="choice-grid" style="grid-template-columns:1fr 1fr">
      <?php foreach ($problems as $i => $p): ?><label class="choice"><input type="radio" name="problem" value="<?= e($p) ?>" <?= $i === 0 ? 'checked' : '' ?>><span class="choice-body"><span class="choice-title"><?= e($p) ?></span></span><span class="choice-tick"></span></label><?php endforeach; ?>
    </div>
    <div class="field"><label class="label" for="note">Anything else <span class="opt">optional</span></label><input class="input" id="note" name="note" maxlength="120"></div>
    <button class="btn btn-primary btn-lg" type="submit">Tell the gym</button>
    <p class="small subtle center">You don’t need to give your name.</p>
  </form>
  <?php endif; ?>
</main>
