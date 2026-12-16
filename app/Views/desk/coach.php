<?php
/** @var array $rows @var ?array $edit */
use App\Core\Request;

$open = $edit || Request::query('new') || error_for('title') || error_for('body');
?>
<div class="page-head">
  <div><h1>Workout and diet</h1><p>Write a plan once and give it to any member from their profile. They see it on their own phone page.</p></div>
  <div class="page-actions">
    <form method="post" action="<?= url('/coach') ?>"><?= csrf_field() ?><input type="hidden" name="do" value="samples"><button class="btn btn-secondary" type="submit"><?= icon('sparkles') ?> Add ready-made plans</button></form>
    <?php if ($edit): ?><a class="btn btn-primary" href="<?= url('/coach', ['new' => 1]) ?>"><?= icon('plus') ?> Write a plan</a>
    <?php else: ?><button class="btn btn-primary" type="button" data-modal-open="plan-box"><?= icon('plus') ?> Write a plan</button><?php endif; ?>
  </div>
</div>
<section class="card">
    <?php if (!$rows): ?><div class="empty"><?= illus('gym') ?><h3>No plans yet</h3><p>Start with the ready-made ones (beginner, fat loss, muscle gain, simple Indian diets) and change them as you like.</p></div>
    <?php else: ?>
    <div class="list">
      <?php foreach ($rows as $c): ?>
        <a class="list-item" href="<?= url('/coach', ['edit' => $c['id']]) ?>"><span class="ico <?= $c['kind'] === 'diet' ? 'good' : 'info' ?>"><?= icon($c['kind'] === 'diet' ? 'heart-pulse' : 'dumbbell') ?></span>
          <span class="list-main"><span class="list-title"><?= e($c['title']) ?></span><span class="list-sub"><?= $c['kind'] === 'diet' ? 'Diet' : 'Workout' ?> · given to <?= (int) $c['used'] ?> <?= plural((int) $c['used'], 'member') ?></span></span><?= icon('chevron-right') ?></a>
      <?php endforeach; ?>
    </div><?php endif; ?>
</section>

<dialog class="modal" id="plan-box" style="width:min(600px, calc(100vw - 28px))"<?= $open ? ' data-autoopen' : '' ?>>
  <form method="post" action="<?= url('/coach') ?>"><?= csrf_field() ?>
    <div class="modal-head"><div><h2><?= $edit ? 'Change plan' : 'Write a plan' ?></h2><p>Plain text. Members see each line as you type it.</p></div></div>
    <div class="modal-body stack">
      <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
      <div class="seg seg-fill"><?php foreach (['workout' => 'Workout', 'diet' => 'Diet'] as $k => $l): ?><label><input type="radio" name="kind" value="<?= $k ?>" <?= old('kind', $edit['kind'] ?? 'workout') === $k ? 'checked' : '' ?>><span><?= $l ?></span></label><?php endforeach; ?></div>
      <div class="field"><label class="label" for="ct">Title</label><input class="input<?= invalid('title') ?>" id="ct" name="title" maxlength="80" required value="<?= e(old('title', $edit['title'] ?? '')) ?>" placeholder="For example: Beginner, 3 days a week"><?= field_error('title') ?></div>
      <div class="field"><label class="label" for="cb">The plan</label><textarea class="textarea<?= invalid('body') ?>" id="cb" name="body" rows="11" maxlength="6000" required placeholder="Monday: Chest and triceps&#10;Bench press 3 × 10&#10;..."><?= e(old('body', $edit['body'] ?? '')) ?></textarea><?= field_error('body') ?></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-ghost" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Save plan</button></div>
  </form>
</dialog>
