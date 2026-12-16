<?php
$user = App\Core\Auth::user();
$path = App\Core\Request::path();
$object3d = 'settings';
$filter = (string) App\Core\Request::query('filter', '');
$items = [['/admin', [], 'building-2', 'Gyms', $path !== '/account' && $filter !== 'due'], ['/admin', ['filter' => 'due'], 'clock', 'Renewals due', $filter === 'due'], ['/account', [], 'key', 'Password', $path === '/account']];
?>
<!doctype html>
<html lang="<?= lang_code() ?>" data-theme="<?= theme() ?>" data-base="<?= e(App\Core\Request::basePath()) ?>">
<head><?php require APP_PATH . '/Views/partials/head.php'; ?></head>
<body>
<div class="app">
  <aside class="sidebar" aria-label="Admin menu">
    <?php $class = ''; require APP_PATH . '/Views/partials/brand.php'; ?>
    <div class="gym-switch"><span class="avatar avatar-sm tone-1"><?= icon('crown') ?></span><div><div class="gym-switch-name">Platform admin</div><div class="gym-switch-meta">All gyms</div></div></div>
    <nav class="nav">
      <?php foreach ($items as [$href, $q, $ico, $label, $on]): ?><a href="<?= url($href, $q) ?>" class="<?= $on ? 'is-active' : '' ?>"><?= icon($ico) ?><span><?= $label ?></span></a><?php endforeach; ?>
      <a href="<?= url('/') ?>" target="_blank"><?= icon('globe') ?><span>Public website</span></a>
    </nav>
  </aside>
  <div class="scrim"></div>
  <div class="main">
    <header class="topbar">
      <button class="btn btn-ghost btn-icon menu-btn only-phone" type="button" data-menu aria-label="Open menu"><?= icon('menu') ?></button>
      <div class="topbar-actions">
        <button class="btn btn-ghost btn-icon" type="button" data-theme-toggle aria-label="Switch between light and dark"><span class="t-sun"><?= icon('sun') ?></span><span class="t-moon"><?= icon('moon') ?></span></button>
        <span class="row small muted"><?= avatar($user['name'], null, 'sm') ?> <span class="hide-sm"><?= e($user['name']) ?></span></span>
        <form method="post" action="<?= url('/logout') ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit"><?= icon('log-out') ?> Sign out</button></form>
      </div>
    </header>
    <main class="content" data-sec="settings"><?= $content ?></main>
  </div>
</div>
<?php require APP_PATH . '/Views/partials/scripts.php'; ?>
</body>
</html>
