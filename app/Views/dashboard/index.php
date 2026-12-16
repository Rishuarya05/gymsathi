<?php
/**
 * Home answers three questions, in this order: what do you want to do, who needs you today, how is today going.
 * Charts and everything else live on their own pages (Reports).
 * @var array $gym @var array $s @var array $jobs @var bool $money @var array $setup
 */
use App\Core\Auth;

$hour = (int) date('G');
$hello = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$part = $hour < 5 || $hour >= 21 ? 'night' : ($hour < 12 ? 'morning' : ($hour < 17 ? 'day' : 'evening'));
$n = count($jobs);
$next = null;
foreach ($setup as $i => $step) {
    if (!$step[3]) {
        $next = [$i + 1, ...$step];
        break;
    }
}
$job = static function (array $j): void {
    parse_str((string) parse_url($j['go'][1], PHP_URL_QUERY), $query);
    $hash = parse_url($j['go'][1], PHP_URL_FRAGMENT); ?>
  <a class="job plate-<?= e($j['tone']) ?>" href="<?= url((string) parse_url($j['go'][1], PHP_URL_PATH), $query) . ($hash ? '#' . e($hash) : '') ?>">
    <span class="job-ico"><?= icon($j['icon']) ?></span>
    <span class="job-text"><b><?= e($j['title']) ?></b><small><?= e($j['text']) ?></small></span>
    <span class="job-go"><?= e($j['go'][0]) ?> <?= icon('arrow-right') ?></span>
  </a>
<?php };
?>
<section class="hello" data-part="<?= $part ?>">
  <div>
    <h1><span><?= $hello ?></span>, <?= e(first_name(Auth::user()['name'])) ?></h1>
    <p class="hello-sub"><?= $n ? ($n === 1 ? 'One thing needs' : $n . ' things need') . ' you today. The rest runs by itself.' : 'Nothing needs you right now. Everything runs by itself.' ?></p>
    <p class="hello-in"><i class="live"></i><b data-live="in"><?= (int) $s['inside'] ?></b> <span>in the gym now</span></p>
  </div>
  <canvas class="hello-bar" data-lift="home" data-plates="<?= min(5, $n) ?>" data-lib="<?= asset('js/barbell.js') ?>" aria-hidden="true"></canvas>
</section>

<?php if ($next): ?>
<a class="next-step" href="<?= url($next[3]) ?>">
  <span class="next-n"><?= $next[0] ?>/<?= count($setup) ?></span>
  <span class="job-text"><b><span>Finish setting up</span>: <span><?= e($next[1]) ?></span></b><small><?= e($next[2]) ?></small></span>
  <span class="job-go">Do it <?= icon('arrow-right') ?></span>
</a>
<?php endif; ?>

<?php if (Auth::can('members.manage')): ?>
<section class="part">
  <h2 class="part-h">What do you want to do?</h2>
  <div class="acts">
    <a class="act plate-blue" href="<?= url('/members/new') ?>"><span class="act-ico"><?= icon('user-plus') ?></span><b>Add a member</b><small>Someone new is joining</small></a>
    <?php if (Auth::can('payments.collect')): ?><button class="act plate-green" type="button" data-cmdk="fee"><span class="act-ico"><?= icon('indian-rupee') ?></span><b>Take a fee</b><small>Renew a plan or clear dues</small></button><?php endif; ?>
    <button class="act plate-yellow" type="button" data-cmdk="visit"><span class="act-ico"><?= icon('door-open') ?></span><b>Mark a visit</b><small>Someone came in to train</small></button>
    <button class="act plate-steel" type="button" data-cmdk="find"><span class="act-ico"><?= icon('search') ?></span><b>Find a member</b><small>See their plan and payments</small></button>
  </div>
</section>
<?php endif; ?>

<section class="part" id="todo">
  <h2 class="part-h">Needs you today</h2>
  <?php if (!$jobs): ?>
    <div class="card empty"><?= illus($s['total'] ? 'done' : 'members') ?><h3><?= $s['total'] ? 'All done' : 'This list fills itself' ?></h3><p><?= $s['total'] ? 'New forms, renewals and dues show up here by themselves.' : 'Add your members. Then this list tells you each morning whom to remind or call.' ?></p></div>
  <?php else: ?>
    <div class="jobs card">
      <?php foreach (array_slice($jobs, 0, 5) as $j) { $job($j); } ?>
      <?php if ($n > 5): ?><details class="jobs-more"><summary>Show <?= $n - 5 ?> more</summary><?php foreach (array_slice($jobs, 5) as $j) { $job($j); } ?></details><?php endif; ?>
    </div>
  <?php endif; ?>
</section>

<section class="part">
  <div class="row-between"><h2 class="part-h">Today so far</h2><?php if ($money): ?><a class="link" href="<?= url('/overview') ?>">See how the gym is going</a><?php endif; ?></div>
  <div class="three">
    <?php if (Auth::can('payments.collect')): ?><a class="fig" href="<?= url('/payments', ['range' => 'today']) ?>"><b data-countup><?= money($money ? $s['today'] : $s['mine']) ?></b><span>fees received</span></a><?php endif; ?>
    <div class="fig"><b data-live="visits"><?= $s['visits'] ?></b><span><?= plural($s['visits'], 'visit') ?> today</span></div>
    <a class="fig" href="<?= url('/members', ['filter' => 'active']) ?>"><b data-countup><?= $s['active'] ?></b><span>members with a running plan</span></a>
  </div>
</section>
