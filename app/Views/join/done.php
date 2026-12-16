<?php
/** @var array $gym @var string $name @var bool $again @var ?string $vapid */
$msg = 'Hi, I just sent my joining form for ' . $gym['name'] . ($name ? '. My name is ' . $name : '') . '.';
?>
<div class="join-shell">
  <section class="card join-card center rise" style="margin-top:40px">
    <?= illus('done') ?>
    <h1><?= $again ? 'The gym already has your form' : 'Form sent' ?></h1>
    <p class="muted mt-1"><?= $again ? e($gym['name']) . ' will confirm soon.' : 'Thank you' . ($name ? ', ' . e(first_name($name)) : '') . '. ' . e($gym['name']) . ' will look at it and confirm your membership.' ?></p>

    <?php if ($vapid): ?>
      <div class="join-notify" data-push data-vapid="<?= e($vapid) ?>" data-push-url="<?= url('/join/' . $gym['join_code'] . '/push') ?>" data-on-message="You will get a note when you are accepted">
        <div data-push-state="off">
          <b class="medium">Get a note the moment you are accepted</b>
          <p class="small muted mt-1">On this phone. Free, and you can turn it off any time.</p>
          <button class="btn btn-primary btn-block mt-2" type="button" data-push-on><?= icon('bell') ?> Tell me</button>
        </div>
        <div data-push-state="on" hidden><b class="text-good medium"><?= icon('circle-check') ?> You will get a note here</b></div>
        <div data-push-state="ios unsupported denied" hidden><p class="small muted">The gym will tell you on WhatsApp.</p></div>
      </div>
    <?php endif; ?>

    <div class="stack mt-3" style="gap:8px">
      <a class="btn btn-wa btn-lg btn-block" href="<?= e(wa_link($gym['phone'], $msg)) ?>"><?= icon('message-circle') ?> Message the gym on WhatsApp</a>
      <a class="btn btn-ghost btn-block" href="tel:+91<?= e($gym['phone']) ?>"><?= icon('phone') ?> Call <?= e(fmt_phone($gym['phone'])) ?></a>
    </div>
  </section>
  <p class="portal-foot">Made with <?= e(config('app_name')) ?></p>
</div>
