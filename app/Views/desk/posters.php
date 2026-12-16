<?php
/** @var array $gym @var array $birthdays @var array $offers */
$logo = photo_url('g/' . $gym['slug'] . '/image/logo', $gym['logo_path']);
$data = [
    'gym' => $gym['name'], 'phone' => fmt_phone($gym['phone']), 'place' => trim(implode(', ', array_filter([$gym['address'], $gym['city']]))),
    'logo' => $logo, 'join' => full_url('/join/' . $gym['join_code']),
    'offers' => array_map(static fn($o) => ['name' => $o['name'], 'what' => App\Services\Offers::label($o), 'till' => $o['ends_on'] ? 'Till ' . fmt_date($o['ends_on'], 'j M') : ''], $offers),
    'birthdays' => array_map(static fn($b) => ['name' => $b['name'], 'when' => $b['in_days'] === 0 ? 'today' : fmt_date(add_days(today(), $b['in_days']), 'j M'), 'phone' => $b['phone']], $birthdays),
];
?>
<div class="page-head">
  <div><h1>Posters</h1><p>Ready posters with your gym’s name and number. Pick one, change the words if you like, and share it on WhatsApp status or Instagram.</p></div>
</div>
<div class="poster-tools" data-posters="<?= e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
  <section class="card card-body stack">
    <div class="field"><span class="label">Kind</span>
      <div class="seg seg-fill" style="flex-wrap:wrap">
        <?php foreach (['join' => 'Join now', 'offer' => 'Offer', 'birthday' => 'Birthday', 'festival' => 'Festival', 'closed' => 'Gym closed'] as $k => $l): ?><label><input type="radio" name="kind" value="<?= $k ?>" <?= $k === 'join' ? 'checked' : '' ?>><span><?= $l ?></span></label><?php endforeach; ?>
      </div></div>
    <div class="field" data-for="offer"><label class="label" for="pp-offer">Offer</label><select class="select" id="pp-offer"><?php foreach ($data['offers'] as $i => $o): ?><option value="<?= $i ?>"><?= e($o['name']) ?></option><?php endforeach; ?><option value="-1">Write my own</option></select></div>
    <div class="field" data-for="birthday"><label class="label" for="pp-bday">Member</label><select class="select" id="pp-bday"><?php foreach ($data['birthdays'] as $i => $b): ?><option value="<?= $i ?>"><?= e($b['name']) ?>, <?= e($b['when']) ?></option><?php endforeach; ?><option value="-1">Type a name</option></select></div>
    <div class="field" data-for="festival"><label class="label" for="pp-fest">Festival</label>
      <select class="select" id="pp-fest">
        <?php foreach (['Happy New Year', 'Happy Makar Sankranti', 'Happy Republic Day', 'Happy Holi', 'Happy Women’s Day', 'Eid Mubarak', 'Happy Yoga Day', 'Happy Independence Day', 'Happy Raksha Bandhan', 'Happy Durga Puja', 'Happy Dussehra', 'Happy Diwali', 'Happy Chhath Puja', 'Merry Christmas'] as $f): ?><option><?= e($f) ?></option><?php endforeach; ?>
      </select><span class="hint">Festivals that follow the moon change date every year. Please check the date before sharing.</span></div>
    <div class="field"><label class="label" for="pp-title">Big line</label><input class="input" id="pp-title" maxlength="40"></div>
    <div class="field"><label class="label" for="pp-text">Small line</label><textarea class="textarea" id="pp-text" maxlength="140" rows="2"></textarea></div>
    <div class="field"><span class="label">Colour</span>
      <div class="swatches"><?php foreach (['#2457F5', '#0E7C66', '#B4232C', '#7A3FD1', '#D9480F', '#111827'] as $i => $c): ?><label><input type="radio" name="color" value="<?= $c ?>" <?= $i === 0 ? 'checked' : '' ?>><span style="background:<?= $c ?>"></span></label><?php endforeach; ?></div></div>
    <div class="field"><span class="label">Size</span><div class="seg seg-fill"><label><input type="radio" name="size" value="square" checked><span>Square (post)</span></label><label><input type="radio" name="size" value="tall"><span>Tall (status)</span></label></div></div>
    <div class="row wrap">
      <button class="btn btn-primary" type="button" data-poster-share><?= icon('share-2') ?> Share</button>
      <button class="btn btn-secondary" type="button" data-poster-save><?= icon('download') ?> Download</button>
    </div>
  </section>
  <section><canvas width="1080" height="1080" aria-label="Poster preview"></canvas></section>
</div>
