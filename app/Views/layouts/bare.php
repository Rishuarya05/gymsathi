<!doctype html>
<html lang="<?= lang_code() ?>" data-theme="<?= e($forceTheme ?? theme()) ?>" data-base="<?= e(App\Core\Request::basePath()) ?>">
<head>
<?php $public = true; require APP_PATH . '/Views/partials/head.php'; ?>
</head>
<body class="<?= e($bodyClass ?? '') ?>">
<?= $content ?>
<?php require APP_PATH . '/Views/partials/scripts.php'; ?>
</body>
</html>
