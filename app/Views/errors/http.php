<?php
$copy = [
    403 => ['Not allowed', 'You don’t have permission to open this page.', 'shield-x'],
    404 => ['Page not found', 'This page doesn’t exist, or it belongs to another gym.', 'map-pin-off'],
    405 => ['Not allowed', 'That action isn’t available here.', 'ban'],
    413 => ['Photo too large', 'Go back and choose a smaller photo.', 'triangle-alert'],
    419 => ['Session expired', 'For your safety the form expired. Go back, refresh and try again.', 'timer-reset'],
    500 => ['Something went wrong', 'We’ve logged the problem. Please try again in a moment.', 'server-crash'],
    503 => ['Back in a moment', 'The server is busy or restarting. Your data is safe. Please try again in a minute.', 'timer-reset'],
];
[$heading, $text, $ico] = $copy[$status] ?? $copy[500];
?>
<div style="min-height:100vh;display:grid;place-items:center;padding:24px">
  <div class="empty card" style="max-width:460px;width:100%;padding:48px 28px">
    <div class="empty-art"><?= icon($ico) ?></div>
    <p class="subtle small strong">Error <?= (int) $status ?></p>
    <h3 style="font-size:20px"><?= e($heading) ?></h3>
    <p><?= e($message ?: $text) ?></p>
    <div class="row mt-2" style="justify-content:center">
      <a class="btn btn-secondary" href="#" data-back><?= icon('arrow-left') ?> Go back</a>
      <a class="btn btn-primary" href="<?= url('/dashboard') ?>">Home</a>
    </div>
  </div>
</div>
