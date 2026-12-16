<?php
declare(strict_types=1);

// PHP built-in server (php -S): serve real files directly.
if (PHP_SAPI === 'cli-server') {
    $path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (str_contains($path, '/assets/')) {
        require_once dirname(__DIR__) . '/app/static.php';
        if (serve_asset($path)) {
            return true;
        }
    }
    if (is_file(__DIR__ . $path)) {
        return false;
    }
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;

header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Speculation-Rules: "' . asset('speculation.json') . '"'); // the next page is fetched while the finger is on its link
header('Permissions-Policy: camera=(self), microphone=(self), geolocation=(), payment=()');
// Pages may only run our own scripts. Inline styles are allowed (small layout values); images may be
// photos taken on the phone (blob:/data:). UPI and WhatsApp links are ordinary links, not loads.
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; worker-src 'self' blob:; frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
if (Request::isHttps()) {
    header('Strict-Transport-Security: max-age=31536000');
}

Request::sanitizeInput();
Session::start();

$router = new Router();
require APP_PATH . '/routes.php';

try {
    $router->dispatch(Request::method(), Request::path());
} catch (HttpException $e) {
    http_response_code($e->status);
    if (Request::expectsJson()) {
        json_response(['error' => $e->getMessage() ?: 'Error'], $e->status);
    }
    echo View::render('errors/http', ['status' => $e->status, 'message' => $e->getMessage(), 'title' => 'Error ' . $e->status], 'bare');
} catch (Throwable $e) {
    error_log((string) $e);
    // Database down, restarting or overloaded: say "try again", not "error"
    $status = DB::isUnavailable($e) ? 503 : 500;
    http_response_code($status);
    if ($status === 503) {
        header('Retry-After: 30');
    }
    // On your own computer only ('debug' on, opened from this machine): setup mistakes get the fix, anything else the technical detail
    $debug = config('debug') && in_array(Request::ip(), ['127.0.0.1', '::1'], true) ? (DB::setupHint($e) ?? $e->getMessage() . ' in ' . basename($e->getFile()) . ':' . $e->getLine()) : '';
    if (Request::expectsJson()) {
        json_response(['ok' => false, 'error' => $debug ?: ($status === 503
            ? 'The server is busy right now. Please try again in a minute.'
            : 'Something went wrong. Please try again.')], $status);
    }
    echo View::render('errors/http', [
        'status'  => $status,
        'message' => $debug,
        'title'   => $status === 503 ? 'Back in a moment' : 'Something went wrong',
    ], 'bare');
}
