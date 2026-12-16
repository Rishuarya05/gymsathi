<?php
/** @var array $gym @var array $site */
use App\Controllers\SiteController;

$page = full_url('/g/' . $gym['slug']);
$tv = full_url('/tv/' . $gym['id'] . '/' . SiteController::tvKey($gym));
$logo = photo_url('g/' . $gym['slug'] . '/image/logo', $gym['logo_path']);
$cover = photo_url('g/' . $gym['slug'] . '/image/cover', $site['cover']);
?>
<div class="page-head">
  <div><h1>Your website</h1><p>A free page for your gym: plans and prices, timings, map, and a button to join. Put the link in your Instagram bio and Google listing.</p></div>
  <div class="page-actions"><a class="btn btn-secondary" href="<?= e($page) ?>" target="_blank" rel="noopener"><?= icon('external-link') ?> Open your page</a></div>
</div>

<div class="grid grid-main">
  <form class="card one-col" method="post" action="<?= url('/website') ?>" enctype="multipart/form-data"><?= csrf_field() ?>
    <div class="card-body">
      <section class="form-section">
        <div class="form-section-head"><h3>Show the page</h3><p>Turn off to hide it from everyone.</p></div>
        <div class="stack">
          <label class="rule <?= $site['on'] ? 'is-on' : '' ?>" style="padding:0;border:0"><span class="rule-ico"><?= icon('globe') ?></span><span class="rule-main"><span class="rule-title">Page is open to everyone</span><span class="rule-sub"><?= e(preg_replace('#^https?://#', '', $page)) ?></span></span>
            <span class="switch"><input type="checkbox" name="on" value="1" data-rule-toggle <?= $site['on'] ? 'checked' : '' ?>><span class="switch-track"><span class="switch-thumb"></span></span></span></label>
          <label class="rule <?= $site['crowd'] ? 'is-on' : '' ?>" style="padding:0;border:0"><span class="rule-ico"><?= icon('users') ?></span><span class="rule-main"><span class="rule-title">Show how busy the gym is right now</span><span class="rule-sub">“Quiet”, “Busy” or “Very busy”, from automatic attendance</span></span>
            <span class="switch"><input type="checkbox" name="crowd" value="1" data-rule-toggle <?= $site['crowd'] ? 'checked' : '' ?>><span class="switch-track"><span class="switch-thumb"></span></span></span></label>
        </div>
      </section>
      <section class="form-section">
        <div class="form-section-head"><h3>Pictures</h3><p>A logo and one wide photo of your gym.</p></div>
        <div class="fields">
          <div class="field"><span class="label">Logo</span><div class="photo-picker"><div class="photo-preview <?= $logo ? 'has-photo' : '' ?>" id="logo-pv" style="<?= $logo ? "background-image:url('" . e($logo) . "')" : '' ?>"><?= icon('image') ?></div>
            <label class="btn btn-secondary btn-sm" for="logo">Choose</label><input class="sr-only" type="file" id="logo" name="logo" accept="image/*" data-photo-input="logo-pv"></div><?= field_error('logo') ?></div>
          <div class="field"><span class="label">Gym photo</span><div class="photo-picker"><div class="photo-preview <?= $cover ? 'has-photo' : '' ?>" id="cover-pv" style="border-radius:8px;width:120px;<?= $cover ? "background-image:url('" . e($cover) . "')" : '' ?>"><?= icon('image') ?></div>
            <label class="btn btn-secondary btn-sm" for="cover">Choose</label><input class="sr-only" type="file" id="cover" name="cover" accept="image/*" data-photo-input="cover-pv"></div><?= field_error('cover') ?></div>
        </div>
      </section>
      <section class="form-section">
        <div class="form-section-head"><h3>About your gym</h3><p>Short and clear works best.</p></div>
        <div class="fields">
          <div class="field field-full"><label class="label" for="about">A few lines about the gym</label><textarea class="textarea" id="about" name="about" maxlength="600" placeholder="For example: Air-conditioned gym with trainers for beginners. Separate timing for ladies."><?= e(old('about', $site['about'])) ?></textarea></div>
          <div class="field field-full"><label class="label" for="hours">Timings</label><textarea class="textarea" id="hours" name="hours" maxlength="300" rows="3" placeholder="Mon to Sat: 5:30 am to 10 pm&#10;Sunday: 6 am to 12 noon"><?= e(old('hours', $site['hours'])) ?></textarea></div>
          <div class="field field-full"><label class="label" for="fac">What you have</label><textarea class="textarea" id="fac" name="facilities" rows="3" placeholder="AC, Trainers, Lockers, Parking, Steam bath"><?= e(old('facilities', implode(', ', $site['facilities']))) ?></textarea><span class="hint">Separate with commas.</span></div>
          <div class="field"><label class="label" for="map">Google Maps link</label><input class="input<?= invalid('map') ?>" id="map" name="map" value="<?= e(old('map', $site['map'])) ?>" placeholder="https://maps.app.goo.gl/…"><?= field_error('map') ?></div>
          <div class="field"><label class="label" for="insta">Instagram name</label><div class="input-group"><span class="prefix">@</span><input class="input<?= invalid('insta') ?>" id="insta" name="insta" value="<?= e(old('insta', $site['insta'])) ?>"></div><?= field_error('insta') ?></div>
        </div>
      </section>
    </div>
    <div class="card-foot row" style="justify-content:flex-end"><button class="btn btn-primary" type="submit">Save website</button></div>
  </form>

  <div class="stack">
    <section class="card card-body">
      <h2>Share your page</h2>
      <div class="row mt-2"><input class="input" id="site-url" value="<?= e($page) ?>" readonly aria-label="Your page"><button class="btn btn-secondary" type="button" data-copy="#site-url" aria-label="Copy the link to your page"><?= icon('copy') ?></button></div>
      <p class="small muted mt-2">Plans and offers on the page change by themselves when you change them here. People who ask a question from the page show up in New people.</p>
    </section>
    <section class="card card-body">
      <h2><?= icon('monitor') ?> Screen in the gym</h2>
      <p class="small muted mt-1">Open this link on a TV or old phone at the gym. It shows who just came in, birthdays, top visitors of the month, today’s classes and offers. It updates by itself.</p>
      <div class="row mt-2"><input class="input" id="tv-url" value="<?= e($tv) ?>" readonly aria-label="Screen link"><button class="btn btn-secondary" type="button" data-copy="#tv-url" aria-label="Copy the screen link"><?= icon('copy') ?></button></div>
    </section>
  </div>
</div>
