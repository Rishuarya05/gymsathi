<?php
/** @var array $gym */
$val = static fn(string $k) => old($k, $gym[$k] ?? '');
?>
<div class="page-head">
  <div><h1>My gym</h1><p>Your gym’s details appear on receipts, the join form and WhatsApp messages.</p></div>
</div>

<form method="post" action="<?= url('/settings') ?>" novalidate>
  <?= csrf_field() ?>
  <div class="card card-body">
    <section class="form-section">
      <div class="form-section-head"><h3>Gym profile</h3><p>Shown on receipts and your public join page.</p></div>
      <div class="fields">
        <div class="field field-full">
          <label class="label" for="name">Gym name</label>
          <input class="input<?= invalid('name') ?>" id="name" name="name" value="<?= e($val('name')) ?>" required>
          <?= field_error('name') ?>
        </div>
        <div class="field">
          <label class="label" for="owner_name">Owner name</label>
          <input class="input<?= invalid('owner_name') ?>" id="owner_name" name="owner_name" value="<?= e($val('owner_name')) ?>" required>
          <?= field_error('owner_name') ?>
        </div>
        <div class="field">
          <label class="label" for="phone">Gym phone / WhatsApp</label>
          <div class="input-group prefix-wide"><span class="prefix">+91</span>
            <input class="input<?= invalid('phone') ?>" id="phone" name="phone" value="<?= e($val('phone')) ?>" required inputmode="numeric" maxlength="14">
          </div>
          <span class="hint">New members message this number after joining.</span>
          <?= field_error('phone') ?>
        </div>
        <div class="field field-full">
          <label class="label" for="address">Address</label>
          <input class="input" id="address" name="address" value="<?= e($val('address')) ?>" placeholder="Building, street, area">
        </div>
        <div class="field half">
          <label class="label" for="city">City</label>
          <input class="input" id="city" name="city" value="<?= e($val('city')) ?>">
        </div>
        <div class="field half">
          <label class="label" for="pincode">PIN code</label>
          <input class="input<?= invalid('pincode') ?>" id="pincode" name="pincode" value="<?= e($val('pincode')) ?>" inputmode="numeric" maxlength="6">
          <?= field_error('pincode') ?>
        </div>
        <div class="field half">
          <label class="label" for="state">State</label>
          <input class="input" id="state" name="state" value="<?= e($val('state')) ?>">
        </div>
        <div class="field half">
          <label class="label" for="email">Email</label>
          <input class="input<?= invalid('email') ?>" id="email" name="email" type="email" value="<?= e($val('email')) ?>">
          <?= field_error('email') ?>
        </div>
      </div>
    </section>

    <section class="form-section" id="payments">
      <div class="form-section-head">
        <h3>UPI payments</h3>
        <p>We show a QR with the exact amount filled in. Money goes straight to your bank. No fees, no middleman.</p>
      </div>
      <div class="fields">
        <div class="field">
          <label class="label" for="upi_id">Your UPI ID</label>
          <input class="input<?= invalid('upi_id') ?>" id="upi_id" name="upi_id" value="<?= e($val('upi_id')) ?>" placeholder="yourgym@ybl" autocapitalize="off" spellcheck="false">
          <span class="hint">Find it in PhonePe / Google Pay / Paytm → Profile. A <strong>business</strong> UPI ID works best.</span>
          <?= field_error('upi_id') ?>
        </div>
        <div class="field">
          <label class="label" for="upi_name">Name shown to payer</label>
          <input class="input" id="upi_name" name="upi_name" value="<?= e($val('upi_name')) ?>" placeholder="<?= e($gym['name']) ?>">
        </div>
        <?php if (!empty($gym['upi_id'])): ?>
          <div class="field field-full">
            <div class="qr-box" style="margin-top:0">
              <div class="qr" data-qr="<?= e(upi_link($gym['upi_id'], $gym['upi_name'] ?: $gym['name'], 1, 'Test payment')) ?>"></div>
              <div>
                <div class="strong">Test it: scan this ₹1 QR</div>
                <p class="small muted mt-1">If your UPI app shows <strong><?= e($gym['upi_name'] ?: $gym['name']) ?></strong> and ₹1, you’re all set.</p>
              </div>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <section class="form-section">
      <div class="form-section-head"><h3>GST</h3><p>Only if your gym is GST-registered (turnover above ₹20 lakh).</p></div>
      <div class="fields">
        <label class="check field-full">
          <input type="checkbox" name="gst_enabled" value="1" <?= old_checked('gst_enabled', (bool) $gym['gst_enabled']) ? 'checked' : '' ?>>
          <span><span class="strong">Show GSTIN on receipts</span></span>
        </label>
        <div class="field">
          <label class="label" for="gstin">GSTIN</label>
          <input class="input<?= invalid('gstin') ?>" id="gstin" name="gstin" value="<?= e($val('gstin')) ?>" maxlength="15" placeholder="10ABCDE1234F1Z5" style="text-transform:uppercase">
          <?= field_error('gstin') ?>
        </div>
      </div>
    </section>
  </div>
  <div class="row mt-3" style="justify-content:flex-end">
    <button class="btn btn-primary btn-lg" type="submit"><?= icon('check') ?> Save settings</button>
  </div>
</form>
