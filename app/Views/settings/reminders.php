<?php
use App\Services\Reminders;

/** @var array $gym @var array $config */
$c = $config;
$hasOld = old('lang', null) !== null; // the form came back with an error: show what they had ticked
$isOn = static fn(string $k): bool => $hasOld ? (bool) old($k . '_on', '') : (bool) $c[$k]['on'];
$lang = old('lang', $c['lang']);

$rules = [
    ['renew_soon',  'clock',        'Before the plan ends',   'days before, so they renew on time', 30],
    ['renew_today', 'alarm-clock',  'On the last day',        'A final nudge on the day the plan ends', null],
    ['renew_after', 'rotate-ccw',   'After the plan ends',    'days after, to win them back', 60],
    ['dues',        'indian-rupee', 'Pending dues',           'every … days until it’s paid', 60],
    ['welcome',     'hand-heart',   'Welcome message',        'When someone becomes a member, with their personal link', null],
    ['birthday',    'cake',         'Birthday wishes',        'On their birthday. Members love this.', null],
];
$samples = [
    'name' => 'Rahul', 'gym' => $gym['name'], 'plan' => 'Monthly', 'date' => date('j M', strtotime('+3 days')),
    'amount' => money(800), 'upi' => $gym['upi_id'] ?: 'yourgym@ybl', 'link' => full_url('/m/Ab3xK9pQ2mZ7wE1r'),
    'days' => ['en' => 'in 3 days', 'hinglish' => '3 din mein', 'hi' => '3 दिन में'],
];
$langSample = ['en' => 'Hi Rahul 👋 Your plan ends in 3 days…', 'hinglish' => 'Namaste Rahul 🙏 Aapka plan 3 din mein…', 'hi' => 'नमस्ते Rahul 🙏 आपका प्लान 3 दिन में…'];
?>
<div class="page-head">
  <div>
    <h1>Reminder settings</h1>
    <p>What members are reminded about, when, and in which language. Every channel here is free.</p>
  </div>
</div>

<form method="post" action="<?= url('/settings/reminders') ?>" novalidate id="reminder-settings">
  <?= csrf_field() ?>
  <div class="card card-body">

    <section class="form-section">
      <div class="form-section-head">
        <h3>What to send</h3>
        <p>We line these up every morning. Members who turned on reminders get them automatically; the rest wait in your list for one tap.</p>
      </div>
      <div class="rules">
        <?php foreach ($rules as [$k, $ico, $title, $sub, $max]): ?>
          <div class="rule <?= $isOn($k) ? 'is-on' : '' ?>">
            <span class="rule-ico"><?= icon($ico) ?></span>
            <div class="rule-main">
              <div class="rule-title"><?= e($title) ?></div>
              <div class="rule-sub">
                <?php if ($max): ?>
                  <?php if ($k === 'dues'): ?>Every<?php endif; ?>
                  <input class="input rule-days<?= invalid($k . '_days') ?>" type="number" name="<?= $k ?>_days" min="1" max="<?= $max ?>"
                         value="<?= e(old($k . '_days', $c[$k]['days'])) ?>" inputmode="numeric" aria-label="<?= e($title) ?>: number of days">
                  <?= $k === 'dues' ? 'days until it’s paid' : e($sub) ?>
                <?php else: ?>
                  <?= e($sub) ?>
                <?php endif; ?>
              </div>
            </div>
            <label class="switch" title="Turn <?= e(strtolower($title)) ?> on or off">
              <input type="checkbox" name="<?= $k ?>_on" value="1" <?= $isOn($k) ? 'checked' : '' ?> data-rule-toggle>
              <span class="switch-track"><span class="switch-thumb"></span></span>
              <span class="sr-only"><?= e($title) ?></span>
            </label>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="form-section">
      <div class="form-section-head">
        <h3>When</h3>
        <p>Nothing is sent after 9 PM, so nobody gets a buzz at night.</p>
      </div>
      <div class="fields">
        <div class="field">
          <label class="label" for="send_at">Automatic reminders go out at</label>
          <input class="input<?= invalid('send_at') ?>" type="time" id="send_at" name="send_at" value="<?= e(old('send_at', $c['send_at'])) ?>" step="900">
          <span class="hint">Phone notifications to members who turned them on.</span>
        </div>
        <div class="field">
          <label class="label" for="nudge_at">If WhatsApp ones are still waiting, alert staff at</label>
          <input class="input<?= invalid('nudge_at') ?>" type="time" id="nudge_at" name="nudge_at" value="<?= e(old('nudge_at', $c['nudge_at'])) ?>" step="900">
          <span class="hint">So nothing is forgotten on a busy day.</span>
          <?= field_error('nudge_at') ?>
        </div>
      </div>
    </section>

    <section class="form-section">
      <div class="form-section-head">
        <h3>Language</h3>
        <p>The words members see. You can still edit each message below.</p>
      </div>
      <div class="choice-grid lang-grid">
        <?php foreach (Reminders::LANGS as $code => $label): ?>
          <label class="choice">
            <input type="radio" name="lang" value="<?= $code ?>" <?= $lang === $code ? 'checked' : '' ?> data-lang>
            <span class="choice-body">
              <span class="choice-title"><?= e($label) ?></span>
              <span class="choice-meta"><?= e($langSample[$code]) ?></span>
            </span>
            <span class="choice-tick"></span>
          </label>
        <?php endforeach; ?>
      </div>
    </section>

    <details class="more-fields" <?= array_filter(array_keys(Reminders::KINDS), static fn($k) => error_for('tpl_' . $k)) ? 'open' : '' ?>>
      <summary><span><b>Change the words of a message</b><small>The ready ones work well. Change them only if you want to.</small></span><?= icon('chevron-down', 'tpl-chev') ?></summary>
      <div class="more-body">
        <div class="var-help">
          <div class="small subtle">These fill themselves in: {name} first name · {gym} your gym · {plan} plan · {date} end date · {days} “in 3 days” · {amount} dues · {link} their personal page · {upi} your UPI ID</div>
        </div>
      <div class="tpl-list">
        <?php foreach (Reminders::KINDS as $k => $meta):
            $custom = $c['templates'][$k] ?? '';
            $value = old('tpl_' . $k, $custom !== '' ? $custom : Reminders::defaultTemplate($k, $lang));
            $edited = $value !== Reminders::defaultTemplate($k, $lang);
            $err = error_for('tpl_' . $k); ?>
          <details class="tpl" <?= $err ? 'open' : '' ?> data-tpl="<?= $k ?>">
            <summary>
              <span class="rule-ico"><?= icon($meta['icon']) ?></span>
              <span class="strong"><?= e($meta['label']) ?></span>
              <span class="badge <?= $edited ? 'badge-brand' : '' ?>" data-tpl-state><?= $edited ? 'Edited' : 'Default' ?></span>
              <?= icon('chevron-down', 'tpl-chev') ?>
            </summary>
            <div class="tpl-body">
              <div class="field">
                <div class="var-chips" aria-label="Insert a fill-in">
                  <?php foreach (['name', 'gym', 'plan', 'date', 'days', 'amount', 'link'] as $v): ?>
                    <button type="button" class="chip chip-btn" data-insert="{<?= $v ?>}">{<?= $v ?>}</button>
                  <?php endforeach; ?>
                </div>
                <textarea class="textarea tpl-text<?= $err ? ' is-invalid' : '' ?>" name="tpl_<?= $k ?>" rows="6" maxlength="700" data-tpl-text><?= e($value) ?></textarea>
                <?= field_error('tpl_' . $k) ?>
                <div class="row-between">
                  <span class="hint" data-tpl-count></span>
                  <button type="button" class="link-btn" data-tpl-reset>Reset to default</button>
                </div>
              </div>
              <div class="phone-preview" aria-label="Preview">
                <div class="pp-head"><span class="avatar avatar-sm tone-<?= avatar_tone($gym['name']) ?>"><?= e(initials($gym['name'])) ?></span><span><?= e($gym['name']) ?></span></div>
                <div class="pp-body"><div class="pp-bubble" data-tpl-preview></div></div>
              </div>
            </div>
          </details>
        <?php endforeach; ?>
      </div>
      </div>
    </details>
  </div>

  <div class="row mt-3" style="justify-content:flex-end">
    <button class="btn btn-primary btn-lg" type="submit"><?= icon('check') ?> Save settings</button>
  </div>
</form>

<script type="application/json" id="tpl-data"><?= json_encode([
    'defaults' => Reminders::TEMPLATES,
    'samples'  => $samples,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
