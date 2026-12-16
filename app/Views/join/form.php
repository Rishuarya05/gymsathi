<?php
use App\Controllers\MemberController;

/** @var array $gym @var array $plans @var ?array $friend @var ?array $member @var string $action */
$draft = photo_draft(); // a photo sent with a try that had a mistake
$mine = $member !== null; // a member filling in their own details
$val = static fn(string $k) => old($k, $mine ? ($member[$k] ?? '') : '');
$logo = photo_url('g/' . $gym['slug'] . '/image/logo', $gym['logo_path']);
$step = 0;
?>
<div class="join-shell">
  <header class="join-hero has-photo" style="--photo:url('<?= asset('img/photos/gym-floor-sm.jpg') ?>')">
    <?= $logo ? '<img class="join-logo" src="' . e($logo) . '" alt="">' : '<span class="join-logo">' . e(initials($gym['name'])) . '</span>' ?>
    <h1><?= $mine ? 'Your details' : 'Join ' . e($gym['name']) ?></h1>
    <p class="muted"><?= $mine ? 'Check what the gym has and fill in what is missing. The gym looks at it before saving.' : 'Takes about 2 minutes. ' . (App\Services\Automation::on($gym, 'approve') ? 'Your membership page opens right after.' : 'The gym confirms your membership after a quick look.') ?></p>
    <?php if ($friend): ?><p class="badge badge-active mt-2"><?= icon('users') ?> Invited by <?= e(first_name($friend['name'])) ?></p><?php endif; ?>
  </header>

  <form class="card join-card" method="post" action="<?= url($action) ?>" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <input type="text" name="website" tabindex="-1" autocomplete="off" class="sr-only" aria-hidden="true">
    <?php if ($friend): ?><input type="hidden" name="ref" value="<?= e($friend['member_code']) ?>"><?php endif; ?>

    <div class="join-step"><span><?= ++$step ?></span> Your photo<?= $mine ? ' <span class="opt">optional</span>' : '' ?></div>
    <div class="photo-picker">
      <div class="photo-preview <?= $draft ? 'has-photo' : '' ?>" id="jphoto-preview" style="<?= $draft ? 'background-image:url(\'' . e($draft['src']) . '\')' : '' ?>"><?= icon('camera') ?></div>
      <div>
        <label class="btn btn-secondary" for="jphoto"><?= icon('camera') ?> <?= $draft ? 'Take another' : 'Take a selfie' ?></label>
        <input class="sr-only" type="file" id="jphoto" name="photo" accept="image/*,.heic,.heif" capture="user" data-photo-input="jphoto-preview">
        <?php if ($draft): ?><input type="hidden" name="photo_draft" value="<?= e($draft['key']) ?>"><?php endif; ?>
        <p class="hint mt-1"><?= $draft ? 'Your photo is kept. Fix the field below and send again.' : 'So the front desk knows you.' ?></p>
        <?= field_error('photo') ?>
      </div>
    </div>

    <div class="join-step"><span><?= ++$step ?></span> About you</div>
    <div class="fields">
      <div class="field field-full"><label class="label" for="name">Full name</label><input class="input<?= invalid('name') ?>" id="name" name="name" value="<?= e($val('name')) ?>" required autocomplete="name"><?= field_error('name') ?></div>
      <div class="field field-full"><label class="label" for="phone">WhatsApp number</label>
        <div class="input-group prefix-wide"><span class="prefix">+91</span><input class="input<?= invalid('phone') ?>" id="phone" name="phone" value="<?= e($val('phone')) ?>" required inputmode="numeric" autocomplete="tel-national" maxlength="14" placeholder="98765 43210"<?= $mine ? ' readonly' : '' ?>></div><?= field_error('phone') ?></div>
      <div class="field field-full"><span class="label">Gender</span>
        <div class="seg seg-fill"><?php foreach (['male' => 'Male', 'female' => 'Female', 'other' => 'Other'] as $k => $lbl): ?><label><input type="radio" name="gender" value="<?= $k ?>" <?= $val('gender') === $k ? 'checked' : '' ?>><span><?= $lbl ?></span></label><?php endforeach; ?></div><?= field_error('gender') ?></div>
      <div class="field half"><label class="label" for="dob">Date of birth</label><input class="input<?= invalid('dob') ?>" type="date" id="dob" name="dob" value="<?= e($val('dob')) ?>" max="<?= today() ?>"><?= field_error('dob') ?></div>
      <div class="field half"><label class="label" for="goal">Your goal</label><select class="select" id="goal" name="goal"><option value="">Choose</option><?php foreach (MemberController::GOALS as $g): ?><option <?= $val('goal') === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select></div>
      <div class="field field-full"><label class="label" for="email">Email <span class="opt">optional</span></label><input class="input<?= invalid('email') ?>" type="email" id="email" name="email" value="<?= e($val('email')) ?>" autocomplete="email"><?= field_error('email') ?></div>
      <div class="field field-full"><label class="label" for="address">Address <span class="opt">optional</span></label><input class="input" id="address" name="address" value="<?= e($val('address')) ?>" autocomplete="street-address"></div>
    </div>

    <div class="join-step"><span><?= ++$step ?></span> For your safety</div>
    <div class="fields">
      <div class="field"><label class="label" for="emergency_name">Someone to call in an emergency</label><input class="input" id="emergency_name" name="emergency_name" value="<?= e($val('emergency_name')) ?>" placeholder="Name"></div>
      <div class="field half"><label class="label" for="emergency_phone">Their number</label><input class="input<?= invalid('emergency_phone') ?>" id="emergency_phone" name="emergency_phone" value="<?= e($val('emergency_phone')) ?>" inputmode="numeric" maxlength="14"><?= field_error('emergency_phone') ?></div>
      <div class="field half"><label class="label" for="blood_group">Blood group</label><select class="select" id="blood_group" name="blood_group"><option value="">Not sure</option><?php foreach (MemberController::BLOOD as $b): ?><option <?= $val('blood_group') === $b ? 'selected' : '' ?>><?= $b ?></option><?php endforeach; ?></select></div>
      <div class="field field-full"><label class="label" for="health_notes">Any injury or health problem?</label><textarea class="textarea" id="health_notes" name="health_notes" placeholder="For example: back pain, BP, asthma. Or leave it empty."><?= e($val('health_notes')) ?></textarea></div>
    </div>

    <?php if ($plans && !$mine): ?>
      <div class="join-step"><span><?= ++$step ?></span> Pick a plan</div>
      <div class="choice-grid" style="grid-template-columns:repeat(auto-fill,minmax(140px,1fr))">
        <?php foreach ($plans as $p): ?>
          <label class="choice"><input type="radio" name="preferred_plan_id" value="<?= (int) $p['id'] ?>" <?= (int) old('preferred_plan_id', 0) === (int) $p['id'] ? 'checked' : '' ?>>
            <span class="choice-body"><span class="choice-title"><?= e($p['name']) ?></span><span class="choice-meta"><?= e(plan_duration($p['duration_value'], $p['duration_unit'])) ?></span><span class="choice-price"><?= money($p['price']) ?></span>
              <?php if ((float) $p['admission_fee'] > 0): ?><span class="choice-meta">+ <?= money($p['admission_fee']) ?> joining fee</span><?php endif; ?></span><span class="choice-tick"></span></label>
        <?php endforeach; ?>
      </div>
      <p class="hint mt-1">You can change it later. Pay by UPI on your page, or at the desk.</p>
    <?php endif; ?>

    <?php if (!$mine): ?>
    <label class="check mt-3"><input type="checkbox" name="consent" value="1" <?= old('consent') ? 'checked' : '' ?> required>
      <span class="small">I agree that <?= e($gym['name']) ?> can keep these details and photo for my membership, and contact me on WhatsApp.</span></label>
    <?= field_error('consent') ?>
    <?php endif; ?>

    <button class="btn btn-primary btn-lg btn-block mt-3" type="submit"><?= $mine ? 'Send to the gym' : 'Send my joining form' ?></button>
  </form>
  <div class="row mt-3" style="justify-content:center"><?php require APP_PATH . '/Views/partials/lang.php'; ?></div>
  <p class="portal-foot"><a href="<?= url('/privacy') ?>">Privacy</a> · Made with <?= e(config('app_name')) ?></p>
</div>
