<?php
/**
 * Safety net for running the site from this folder.
 *
 * The website lives in public/. Apache is sent there by .htaccess, and start.bat
 * starts PHP's own server the right way ("-t public public\index.php"). If PHP's
 * server is started here without that, this file makes the pages work anyway
 * instead of showing "404 Not Found" everywhere. CSS/JS links then point into
 * /public/ (see asset()). Phone notifications need start.bat or Apache.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli-server') {
    header('Location: public/', true, 302); // Apache without mod_rewrite
    exit;
}

$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/index.php/assets/')) { // see asset()
    require_once __DIR__ . '/app/static.php';
    if (!serve_asset($path)) {
        http_response_code(404);
    }
    exit;
}

define('GS_SERVED_FROM_ROOT', true);
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = __DIR__ . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'index.php';
require __DIR__ . '/public/index.php';
