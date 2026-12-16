<?php /** The language choice, for the signed-in menu and public pages. */ ?>
<div class="lang-pick" role="group" aria-label="Language">
  <?php foreach (['en' => 'English', 'hinglish' => 'Hinglish', 'hi' => 'हिंदी'] as $k => $label): ?>
    <button type="button" data-lang="<?= $k ?>" class="<?= lang() === $k ? 'is-on' : '' ?>" aria-pressed="<?= lang() === $k ? 'true' : 'false' ?>"><?= $label ?></button>
  <?php endforeach; ?>
</div>
