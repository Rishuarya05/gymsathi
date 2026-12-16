<?php
use App\Core\Auth;
use App\Core\Tenant;
use App\Services\Automation;
use App\Services\Menu;

$user = Auth::user();
$gym = Tenant::gym();
$access = Tenant::access();
$daysLeft = Tenant::daysLeft();
$trialTotal = (int) config('trial_days', 14);
$menu = Menu::sections();
$here = array_filter($menu, static fn($s) => $s['on']);
$here = reset($here) ?: null;
// Keep reminders moving in the background (also works where no scheduled job is set up)
$tick = $access !== 'readonly';
$section = Menu::currentSection();
$object3d = $section === 'home' ? null : $section; // Home has the live barbell instead
$logo = photo_url('g/' . $gym['slug'] . '/image/logo', $gym['logo_path']);
?>
<!doctype html>
<html lang="<?= lang_code() ?>" data-theme="<?= theme() ?>" data-base="<?= e(App\Core\Request::basePath()) ?>"<?= $tick ? ' data-tick="1"' : '' ?><?= Auth::can('payments.collect') && Automation::on($gym, 'voice') ? ' data-voice="1"' : '' ?>>
<head><?php require APP_PATH . '/Views/partials/head.php'; ?></head>
<body>
<div class="app">
  <aside class="sidebar" aria-label="Main menu">
    <?php require APP_PATH . '/Views/partials/brand.php'; ?>
    <div class="gym-switch">
      <?= avatar($gym['name'], $logo, 'sm') ?>
      <div>
        <div class="gym-switch-name"><?= e($gym['name']) ?></div>
        <div class="gym-switch-meta"><?= e($gym['city'] ?: 'Your gym') ?></div>
      </div>
    </div>
    <nav class="nav">
      <?php foreach ($menu as $s): ?>
        <a href="<?= url($s['href']) ?>" class="<?= $s['on'] ? 'is-active' : '' ?>"<?= $s['on'] ? ' aria-current="true"' : '' ?>><?= icon($s['icon']) ?><span><?= e($s['label']) ?></span><?php if ($s['count'] > 0): ?><span class="count"><?= min(99, $s['count']) ?></span><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">
      <?php if ($gym['status'] === 'trial' && $daysLeft !== null && $daysLeft >= 0): ?>
        <?php $pill = Auth::can('settings.manage') ? ['a href="' . url('/billing') . '"', 'a'] : ['div', 'div']; // staff can't open the subscription ?>
        <<?= $pill[0] ?> class="trial-pill">
          <strong><?= $daysLeft ?> <?= plural($daysLeft, 'day') ?> left in free trial</strong>
          <span>Everything is open.</span>
          <div class="trial-meter"><span style="width:<?= max(4, min(100, round(($trialTotal - $daysLeft) / max(1, $trialTotal) * 100))) ?>%"></span></div>
        </<?= $pill[1] ?>>
      <?php endif; ?>
    </div>
  </aside>
  <div class="scrim"></div>

  <div class="main">
    <header class="topbar">
            <button class="find" type="button" data-cmdk aria-haspopup="dialog"><?= icon('search') ?><span>Find a member or a page</span><kbd>Ctrl K</kbd></button>
      <div class="topbar-actions">
        <?php if (Auth::can('members.manage')): ?>
          <button class="btn btn-ghost btn-icon hide-sm" type="button" data-modal-open="say" title="Say or type a payment" aria-label="Say or type a payment"><?= icon('mic') ?></button>
          <div class="user-menu">
            <button class="btn btn-primary" type="button" data-dropdown="add-menu" aria-haspopup="true" aria-expanded="false" aria-label="Add"><?= icon('plus') ?><span class="hide-sm">Add</span></button>
            <div class="dropdown" id="add-menu">
              <a href="<?= url('/members/new') ?>"><?= icon('user-plus') ?> New member</a>
              <button type="button" data-modal-open="say"><?= icon('mic') ?> Say or type a payment</button>
              <?php if (Auth::can('requests.manage')): ?><a href="<?= url('/enquiries#add') ?>"><?= icon('phone') ?> Enquiry</a><?php endif; ?>
              <?php if (Auth::can('expenses.manage')): ?><a href="<?= url('/expenses#add') ?>"><?= icon('arrow-down') ?> Expense</a><?php endif; ?>
              <?php if (Auth::can('payments.collect')): ?><a href="<?= url('/shop') ?>"><?= icon('shopping-bag') ?> Shop sale</a><?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
        <button class="btn btn-ghost btn-icon" type="button" data-theme-toggle title="Light or dark" aria-label="Switch between light and dark"><span class="t-sun"><?= icon('sun') ?></span><span class="t-moon"><?= icon('moon') ?></span></button>
        <div class="user-menu">
          <button class="user-btn" type="button" data-dropdown="user-dropdown" aria-haspopup="true" aria-expanded="false" aria-label="Your menu">
            <?= avatar($user['name'], null, 'sm') ?>
            <span class="user-btn-text">
              <span class="user-btn-name" style="display:block"><?= e(first_name($user['name'])) ?></span>
              <span class="user-btn-role"><?= e(Auth::ROLE_LABELS[$user['role']] ?? $user['role']) ?></span>
            </span>
          </button>
          <div class="dropdown" id="user-dropdown">
            <?php if (Auth::can('settings.manage')): ?>
              <a href="<?= url('/settings') ?>"><?= icon('settings') ?> Gym settings</a>
              <a href="<?= url('/billing') ?>"><?= icon('badge-indian-rupee') ?> Subscription</a>
            <?php endif; ?>
            <a href="<?= url('/account') ?>"><?= icon('key') ?> Change password</a>
            <div class="dropdown-sep"></div>
            <?php require APP_PATH . '/Views/partials/lang.php'; ?>
            <div class="dropdown-sep"></div>
            <form method="post" action="<?= url('/logout') ?>"><?= csrf_field() ?><button type="submit"><?= icon('log-out') ?> Sign out</button></form>
          </div>
        </div>
      </div>
    </header>

    <main class="content" data-sec="<?= e($section) ?>">
      <?php if ($here && count($here['pages']) > 1): ?>
        <nav class="subtabs" aria-label="<?= e($here['label']) ?>">
          <?php foreach ($here['pages'] as $p): ?><a href="<?= url($p['href']) ?>" class="<?= $p['on'] ? 'is-active' : '' ?>"><?= e($p['label']) ?><?php if ($p['count'] > 0): ?> <span class="count"><?= min(99, $p['count']) ?></span><?php endif; ?></a><?php endforeach; ?>
        </nav>
      <?php elseif (Menu::inTool()): ?>
        <a class="to-tools" href="<?= url('/more') ?>"><?= icon('arrow-left') ?> Gym tools</a>
      <?php endif; ?>
      <?php if ($access === 'readonly'): ?>
        <div class="banner banner-bad"><?= icon('lock') ?>
          <div><strong>Your subscription has ended.</strong> Your data is safe, but nothing can be changed until you renew.</div>
          <?php if (Auth::can('settings.manage')): ?><a class="btn btn-sm btn-danger" href="<?= url('/billing') ?>">Renew now</a><?php endif; ?>
        </div>
      <?php elseif ($access === 'grace'): ?>
        <div class="banner banner-bad"><?= icon('triangle-alert') ?>
          <div><strong>Your subscription ended <?= abs((int) $daysLeft) ?> <?= plural(abs((int) $daysLeft), 'day') ?> ago.</strong> Renew within <?= (int) config('grace_days') + (int) $daysLeft + 1 ?> days so nothing stops.</div>
          <?php if (Auth::can('settings.manage')): ?><a class="btn btn-sm btn-danger" href="<?= url('/billing') ?>">Renew</a><?php endif; ?>
        </div>
      <?php elseif ($gym['status'] === 'active' && $daysLeft !== null && $daysLeft <= (int) config('warn_days', 7) && Auth::can('settings.manage')): ?>
        <div class="banner banner-warn"><?= icon('clock') ?>
          <div>Your subscription ends in <strong><?= $daysLeft ?> <?= plural($daysLeft, 'day') ?></strong> (<?= fmt_date(Tenant::periodEnd()) ?>).</div>
          <a class="btn btn-sm btn-secondary" href="<?= url('/billing') ?>">View</a>
        </div>
      <?php endif; ?>
      <?= $content ?>
    </main>
  </div>
</div>

<nav class="bottom-nav" aria-label="Main menu">
  <?php foreach (array_intersect_key($menu, ['home' => 1, 'members' => 1, 'fees' => 1, 'messages' => 1]) as $s): ?>
    <a href="<?= url($s['href']) ?>" class="<?= $s['on'] ? 'is-active' : '' ?>"><span class="bn-ico"><?= icon($s['icon']) ?><?php if ($s['count'] > 0): ?><span class="bn-dot"><?= min(99, $s['count']) ?></span><?php endif; ?></span><?= e($s['label']) ?></a>
  <?php endforeach; ?>
  <button type="button" data-menu><span class="bn-ico"><?= icon('menu') ?></span>All</button>
</nav>

<dialog class="cmdk" id="cmdk" aria-label="Find anything">
  <div class="cmdk-top"><?= icon('search') ?><input class="cmdk-input" type="search" autocomplete="off" spellcheck="false" placeholder="Name, phone, or what you want to do" aria-label="Find"><kbd>Esc</kbd></div>
  <p class="cmdk-mode" data-mode="fee" hidden>Who is paying? Type their name or phone number.</p>
  <p class="cmdk-mode" data-mode="visit" hidden>Who came in? Type their name or phone number.</p>
  <form method="post" action="" id="visit-form" hidden><?= csrf_field() ?></form>
  <div class="cmdk-list">
    <span class="cmdk-hi"></span>
    <div class="cmdk-h" data-cmdk-members-h hidden>Members</div><div data-cmdk-members></div>
    <?php
    $go = [];
    if (Auth::can('members.manage')) { $go[] = ['/members/new', 'New member', 'user-plus', 'Add someone and take the first payment']; }
    if (Auth::can('expenses.manage')) { $go[] = ['/expenses#add', 'Add an expense', 'arrow-down', 'Rent, salary, electricity and other costs']; }
    if (Auth::can('requests.manage')) { $go[] = ['/enquiries#add', 'Add an enquiry', 'phone', 'Someone asked about joining']; }
    $all = [];
    foreach ($menu as $key => $s) { foreach ($s['pages'] as $p) { if ($key !== 'more') { $all[$p['href']] = [$p['href'], $p['label'], $p['icon'], $p['line']]; } } }
    foreach (Menu::tools() as $pages) { foreach ($pages as $p) { $all[$p[0]] = [$p[0], $p[1], $p[2], $p[4]]; } }
    foreach ([['do', 'Do something', $go], ['pages', 'Go to', $all]] as [$gk, $gh, $rows]): if (!$rows) { continue; } ?>
      <div class="cmdk-h" data-for="<?= $gk ?>"><?= $gh ?></div>
      <?php foreach ($rows as [$href, $label, $ico, $line]): ?><a class="cmdk-i" data-group="<?= $gk ?>" data-k="<?= e(mb_strtolower($label . ' ' . $line)) ?>" href="<?= url($href) ?>"><span class="ico"><?= icon($ico) ?></span><span><b><?= e($label) ?></b><small><?= e($line) ?></small></span></a><?php endforeach; ?>
    <?php endforeach; ?>
    <p class="cmdk-none" hidden>Nothing found. Try a name, a phone number or a page.</p>
  </div>
</dialog>

<?php if (Auth::can('members.manage')): ?>
<dialog class="modal" id="say" data-say="<?= url('/quick') ?>">
  <div class="modal-head"><div><h2>Say it or type it</h2><p>“Rohit ne 1500 cash diye” or “bijli ka bill 2200”</p></div></div>
  <div class="modal-body">
    <form class="say-line" data-say-form>
      <input class="input" name="line" autocomplete="off" placeholder="Name, amount, cash or UPI" aria-label="What happened">
      <button class="btn btn-secondary btn-icon say-mic" type="button" data-say-mic aria-label="Speak" hidden><?= icon('mic') ?></button>
      <button class="btn btn-primary" type="submit">Find</button>
    </form>
    <div class="say-heard" data-say-note>It only fills in the form. Nothing is saved until you press Save.</div>
    <div class="say-out" data-say-out></div>
  </div>
</dialog>
<?php endif; ?>

<?php require APP_PATH . '/Views/partials/scripts.php'; ?>
</body>
</html>
