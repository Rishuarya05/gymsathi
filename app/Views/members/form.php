<?php
use App\Controllers\MemberController;

/** @var ?array $member @var array $plans @var array $gym @var ?int $room @var array $offers @var int $limit @var array $fill */
$editing = $member !== null;
$val = static fn(string $k, $default = '') => old($k, $editing ? ($member[$k] ?? $default) : ($fill[$k] ?? $default));
$photoUrl = $editing ? member_photo_url($member) : null;
$draft = photo_draft(); // a photo sent with a try that had a mistake
$shown = $draft['src'] ?? $photoUrl;
$action = $editing ? url('/members/' . $member['id']) : url('/members');
?>
<div class="page-head">
  <div>
    <div class="crumbs"><a href="<?= url('/members') ?>">Members</a><?= icon('chevron-right') ?><?php if ($editing): ?><a href="<?= url('/members/' . $member['id']) ?>"><?= e($member['name']) ?></a><?= icon('chevron-right') ?>Edit<?php else: ?>New<?php endif; ?></div>
    <h1><?= $editing ? 'Edit member' : 'Add a member' ?></h1>
    <?php if (!$editing): ?><p>Name, plan, payment. That is all you need.</p><?php endif; ?>
  </div>
</div>
<?php if (!$editing && $room === 0): ?><div class="banner banner-bad mb-3"><?= icon('lock') ?><div><?= e(App\Core\Tenant::FULL) ?></div></div><?php endif; ?>

<form method="post" action="<?= $action ?>" enctype="multipart/form-data" novalidate
      <?php if (!$editing): ?>data-billing data-prev-due="0" data-upi="<?= e($gym['upi_id'] ?? '') ?>" data-payee="<?= e($gym['upi_name'] ?: $gym['name']) ?>" data-note="<?= e($gym['name'] . ' membership') ?>"<?php endif; ?>>
  <?= csrf_field() ?>
  <div class="card card-body">

    <section class="form-section">
      <div class="form-section-head"><h3>Who is it?</h3><p>Only the name and mobile number are needed.</p></div>
      <div class="fields">
        <div class="field field-full">
          <div class="photo-picker">
            <div class="photo-preview <?= $shown ? 'has-photo' : '' ?>" id="photo-preview" style="<?= $shown ? 'background-image:url(\'' . e($shown) . '\')' : '' ?>"><?= icon('camera') ?></div>
            <div>
              <label class="btn btn-secondary" for="photo"><?= icon('upload') ?> <?= $shown ? 'Change photo' : 'Upload or take photo' ?></label>
              <input class="sr-only" type="file" id="photo" name="photo" accept="image/*,.heic,.heif" data-photo-input="photo-preview">
              <?php if ($draft): ?><input type="hidden" name="photo_draft" value="<?= e($draft['key']) ?>"><?php endif; ?>
              <p class="hint mt-1"><?= $draft ? 'Your photo is kept. Fix the field below and save.' : 'Take one now or pick one from the phone. Optional.' ?></p>
              <?php if ($photoUrl): ?><label class="check mt-1 small"><input type="checkbox" name="remove_photo" value="1"> Remove current photo</label><?php endif; ?>
              <?= field_error('photo') ?>
            </div>
          </div>
        </div>
        <div class="field">
          <label class="label" for="name">Full name</label>
          <input class="input<?= invalid('name') ?>" id="name" name="name" value="<?= e($val('name')) ?>" required autocomplete="off" <?= $editing ? '' : 'autofocus' ?>>
          <?= field_error('name') ?>
        </div>
        <div class="field">
          <label class="label" for="phone">Mobile number</label>
          <div class="input-group prefix-wide"><span class="prefix">+91</span>
            <input class="input<?= invalid('phone') ?>" id="phone" name="phone" value="<?= e($val('phone')) ?>" required inputmode="numeric" maxlength="14" placeholder="98765 43210">
          </div>
          <span class="hint">Reminders and receipts go to this number on WhatsApp.</span>
          <?= field_error('phone') ?>
        </div>
      </div>
    </section>

    <?php if (!$editing): ?>
      <section class="form-section">
        <div class="form-section-head"><h3>Plan and payment</h3><p>Start the plan now, or skip and do it later.</p></div>
        <div>
          <?php if ($plans): ?>
            <?php $showSkip = true; $defaultStart = today(); $chargeAdmission = true; require APP_PATH . '/Views/partials/billing_fields.php'; ?>
            <div class="card card-body mt-3" style="background:var(--surface-2);box-shadow:none" data-summary-card>
              <?php $prevDue = 0.0; require APP_PATH . '/Views/partials/billing_summary.php'; ?>
            </div>
          <?php else: ?>
            <div class="banner banner-info"><?= icon('info') ?><div>There are no plans yet. <a class="strong" href="<?= url('/plans') ?>">Make your plans</a> first.</div></div>
          <?php endif; ?>
        </div>
      </section>
    <?php endif; ?>

    <details class="more-fields" <?= $editing || array_filter(['gender', 'dob', 'email', 'address', 'emergency_name', 'emergency_phone', 'joined_on', 'friend'], 'error_for') ? 'open' : '' ?>>
      <summary><span><b>More details</b><small>Birthday, address, emergency number, goal. You can fill these later, or the member can from their own page.</small></span><?= icon('chevron-down', 'tpl-chev') ?></summary>
    <section class="form-section">
      <div class="form-section-head"><h3>About them</h3><p>For birthday wishes and email.</p></div>
      <div class="fields">
        <div class="field">
          <span class="label">Gender</span>
          <div class="seg" role="radiogroup" aria-label="Gender">
            <?php foreach (['male' => 'Male', 'female' => 'Female', 'other' => 'Other'] as $k => $lbl): ?>
              <label><input type="radio" name="gender" value="<?= $k ?>" <?= $val('gender') === $k ? 'checked' : '' ?>><span><?= $lbl ?></span></label>
            <?php endforeach; ?>
          </div>
          <?= field_error('gender') ?>
        </div>
        <div class="field">
          <label class="label" for="dob">Date of birth <span class="opt">for birthday wishes</span></label>
          <input class="input<?= invalid('dob') ?>" type="date" id="dob" name="dob" value="<?= e($val('dob')) ?>" max="<?= today() ?>">
          <?= field_error('dob') ?>
        </div>
        <div class="field field-full">
          <label class="label" for="email">Email <span class="opt">optional</span></label>
          <input class="input<?= invalid('email') ?>" type="email" id="email" name="email" value="<?= e($val('email')) ?>">
          <?= field_error('email') ?>
        </div>
      </div>
    </section>

    <section class="form-section">
      <div class="form-section-head"><h3>Address & emergency</h3><p>Whom to call if something happens during a workout.</p></div>
      <div class="fields">
        <div class="field field-full">
          <label class="label" for="address">Address <span class="opt">optional</span></label>
          <input class="input<?= invalid('address') ?>" id="address" name="address" value="<?= e($val('address')) ?>" placeholder="House, street, area">
          <?= field_error('address') ?>
        </div>
        <div class="field half">
          <label class="label" for="emergency_name">Emergency contact name</label>
          <input class="input<?= invalid('emergency_name') ?>" id="emergency_name" name="emergency_name" value="<?= e($val('emergency_name')) ?>">
          <?= field_error('emergency_name') ?>
        </div>
        <div class="field half">
          <label class="label" for="emergency_phone">Emergency contact number</label>
          <input class="input<?= invalid('emergency_phone') ?>" id="emergency_phone" name="emergency_phone" value="<?= e($val('emergency_phone')) ?>" inputmode="numeric" maxlength="14">
          <?= field_error('emergency_phone') ?>
        </div>
        <div class="field">
          <label class="label" for="blood_group">Blood group</label>
          <select class="select" id="blood_group" name="blood_group">
            <option value="">Not known</option>
            <?php foreach (MemberController::BLOOD as $b): ?><option <?= $val('blood_group') === $b ? 'selected' : '' ?>><?= $b ?></option><?php endforeach; ?>
          </select>
        </div>
      </div>
    </section>

    <section class="form-section">
      <div class="form-section-head"><h3>Fitness</h3><p>Helps trainers keep them safe.</p></div>
      <div class="fields">
        <div class="field">
          <label class="label" for="goal">Goal</label>
          <select class="select" id="goal" name="goal">
            <option value="">Choose a goal</option>
            <?php foreach (MemberController::GOALS as $g): ?><option <?= $val('goal') === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label class="label" for="joined_on">Joining date</label>
          <input class="input<?= invalid('joined_on') ?>" type="date" id="joined_on" name="joined_on" value="<?= e($val('joined_on', today())) ?>" max="<?= today() ?>">
          <span class="hint">Change it for members who joined before you started using <?= e(config('app_name')) ?>.</span>
          <?= field_error('joined_on') ?>
        </div>
        <div class="field field-full">
          <label class="label" for="health_notes">Health conditions or injuries <span class="opt">optional</span></label>
          <textarea class="textarea" id="health_notes" name="health_notes" placeholder="For example: knee injury, BP, diabetes"><?= e($val('health_notes')) ?></textarea>
        </div>
        <?php if (!$editing): ?>
        <div class="field field-full">
          <label class="label" for="friend">Brought by a member? <span class="opt">optional</span></label>
          <input class="input<?= invalid('friend') ?>" id="friend" name="friend" value="<?= e($val('friend')) ?>" placeholder="Their member ID or mobile number">
          <span class="hint">If you give free days for bringing a friend, they get them by themselves after this member pays.</span>
          <?= field_error('friend') ?>
        </div>
        <?php endif; ?>
      </div>
    </section>
    </details>
  </div>

  <div class="row mt-3" style="justify-content:flex-end">
    <a class="btn btn-ghost" href="<?= $editing ? url('/members/' . $member['id']) : url('/members') ?>">Cancel</a>
    <?php if (!$editing): ?><button class="btn btn-secondary btn-lg" type="submit" name="then" value="print"><?= icon('printer') ?> Save and print</button><?php endif; ?>
    <button class="btn btn-primary btn-lg" type="submit"><?= icon('check') ?> <?= $editing ? 'Save changes' : 'Save member' ?></button>
  </div>
</form>
