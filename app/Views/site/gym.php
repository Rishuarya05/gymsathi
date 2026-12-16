<?php
/** @var array $gym @var array $site @var array $plans @var array $offers @var array $classes @var ?array $crowd */
use App\Controllers\DeskController;

$logo = photo_url('g/' . $gym['slug'] . '/image/logo', $gym['logo_path']);
$cover = photo_url('g/' . $gym['slug'] . '/image/cover', $site['cover']) ?: asset('img/photos/gym-floor.jpg'); // until the gym adds its own photo
$join = url('/join/' . $gym['join_code']);
$place = implode(', ', array_filter([$gym['address'], $gym['city']]));
?>
<header class="pub-top">
  <div class="pub-wrap row-between">
    <a class="row" href="#top"><?= $logo ? '<img class="pub-logo" src="' . e($logo) . '" alt="">' : avatar($gym['name'], null, 'sm') ?><b><?= e($gym['name']) ?></b></a>
    <div class="row" style="gap:6px">
      <button class="btn btn-ghost btn-icon" type="button" data-theme-toggle aria-label="Light or dark"><span class="t-sun"><?= icon('sun') ?></span><span class="t-moon"><?= icon('moon') ?></span></button>
      <a class="btn btn-primary" href="<?= $join ?>">Join now</a>
    </div>
  </div>
</header>

<main id="top">
  <section class="pub-hero<?= $cover ? ' has-cover' : '' ?>"<?= $cover ? ' style="--cover:url(\'' . e($cover) . '\')"' : '' ?>>
    <div class="pub-wrap">
      <?php if ($crowd): ?><span class="pub-crowd"><span class="live-dot"></span><?= e($crowd['label']) ?></span><?php endif; ?>
      <h1><?= e($gym['name']) ?></h1>
      <?php if ($place): ?><p class="pub-place"><?= icon('map-pin') ?> <?= e($place) ?></p><?php endif; ?>
      <?php if ($site['about']): ?><p class="pub-about"><?= nl2br(e($site['about'])) ?></p><?php endif; ?>
      <div class="row wrap mt-3">
        <a class="btn btn-primary btn-lg" href="<?= $join ?>">Fill the joining form</a>
        <a class="btn btn-secondary btn-lg" href="tel:+91<?= e($gym['phone']) ?>"><?= icon('phone') ?> <?= e(fmt_phone($gym['phone'])) ?></a>
        <a class="btn btn-wa btn-lg" href="<?= e(wa_link($gym['phone'], 'Hi, I want to know about joining ' . $gym['name'] . '.')) ?>" target="_blank" rel="noopener"><?= icon('message-circle') ?> WhatsApp</a>
      </div>
    </div>
  </section>

  <div class="pub-wrap pub-grid">
    <div class="stack" style="gap:18px">
      <?php if ($offers): ?>
      <section class="card card-body" data-reveal>
        <h2><?= icon('gift') ?> Offers right now</h2>
        <div class="list mt-1" style="padding:0">
          <?php foreach ($offers as $o): ?><div class="list-item" style="padding-left:0"><span class="list-main"><span class="list-title"><?= e($o['name']) ?></span><span class="list-sub"><?= $o['plan_name'] ? e($o['plan_name']) . ' plan' : 'On any plan' ?><?= $o['ends_on'] ? ', till ' . fmt_date($o['ends_on'], 'j M') : '' ?></span></span><span class="badge badge-brand"><?= e(App\Services\Offers::label($o)) ?></span></div><?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>
      <section data-reveal>
        <h2 class="pub-h2">Plans and prices</h2>
        <div class="pub-plans">
          <?php foreach ($plans as $p): ?>
            <div class="card card-body pub-plan">
              <span class="small muted"><?= e(plan_duration($p['duration_value'], $p['duration_unit'])) ?></span>
              <b><?= e($p['name']) ?></b>
              <span class="pub-price"><?= money($p['price']) ?></span>
              <?php if ((float) $p['admission_fee'] > 0): ?><span class="small subtle">+ <?= money($p['admission_fee']) ?> joining fee, once</span><?php endif; ?>
              <?php if ($p['description']): ?><span class="small muted mt-1"><?= e($p['description']) ?></span><?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
      <?php if ($classes): ?>
      <section class="card card-body" data-reveal>
        <h2>Classes</h2>
        <div class="list mt-1" style="padding:0">
          <?php foreach ($classes as $c): ?><div class="list-item" style="padding-left:0"><span class="list-main"><span class="list-title"><?= e($c['name']) ?></span><span class="list-sub"><?= e(implode(', ', array_map(static fn($d) => DeskController::DAYS[(int) $d], explode(',', $c['days'])))) ?><?= $c['trainer'] ? ' · ' . e($c['trainer']) : '' ?></span></span><span class="medium"><?= date('g:i a', strtotime($c['starts_at'])) ?></span></div><?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>
    </div>
    <aside class="stack" style="gap:18px">
      <?php if ($site['hours']): ?><section class="card card-body" data-reveal><h2><?= icon('clock') ?> Timings</h2><p class="muted mt-1" style="white-space:pre-line"><?= e($site['hours']) ?></p></section><?php endif; ?>
      <?php if ($site['facilities']): ?><section class="card card-body" data-reveal><h2>What we have</h2><div class="row wrap mt-2" style="gap:6px"><?php foreach ($site['facilities'] as $f): ?><span class="chip"><?= icon('check') ?> <?= e($f) ?></span><?php endforeach; ?></div></section><?php endif; ?>
      <?php if ($site['map'] || $site['insta']): ?><section class="card card-body row wrap" data-reveal>
        <?php if ($site['map']): ?><a class="btn btn-secondary" href="<?= e($site['map']) ?>" target="_blank" rel="noopener"><?= icon('map-pin') ?> Open in Google Maps</a><?php endif; ?>
        <?php if ($site['insta']): ?><a class="btn btn-secondary" href="https://instagram.com/<?= e($site['insta']) ?>" target="_blank" rel="noopener">@<?= e($site['insta']) ?></a><?php endif; ?>
      </section><?php endif; ?>
      <section class="card card-body" id="ask" data-reveal>
        <h2>Have a question?</h2>
        <p class="small muted mt-1">Leave your number. The gym will call you back.</p>
        <form class="stack mt-2" style="gap:10px" method="post" action="<?= url('/g/' . $gym['slug'] . '/ask') ?>"><?= csrf_field() ?>
          <input class="sr-only" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
          <div class="field"><label class="label" for="a_name">Your name</label><input class="input<?= invalid('name') ?>" id="a_name" name="name" required maxlength="100" value="<?= e(old('name')) ?>"><?= field_error('name') ?></div>
          <div class="field"><label class="label" for="a_phone">Mobile number</label><input class="input<?= invalid('phone') ?>" id="a_phone" name="phone" required inputmode="numeric" maxlength="14" value="<?= e(old('phone')) ?>"><?= field_error('phone') ?></div>
          <div class="field"><label class="label" for="a_note">Question <span class="opt">optional</span></label><input class="input" id="a_note" name="note" maxlength="255" placeholder="For example: is there a ladies batch?"></div>
          <button class="btn btn-primary" type="submit">Ask the gym</button>
        </form>
      </section>
    </aside>
  </div>
</main>
<footer class="pub-foot"><div class="pub-wrap row-between wrap small subtle"><span>© <?= date('Y') ?> <?= e($gym['name']) ?></span><a href="<?= url('/') ?>">Made with <?= e(config('app_name')) ?></a></div></footer>
