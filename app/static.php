<?php
declare(strict_types=1);

/**
 * PHP's own server (start.bat) hands out files without telling the browser it may keep them, so every page
 * would fetch all styles, scripts and fonts again, one at a time. This serves them with that permission.
 * Their addresses carry ?v=<file time>, so a changed file is always fetched fresh. Apache does this itself
 * (public/.htaccess). Returns false if the request isn't for a file in public/assets.
 */
function serve_asset(string $uriPath): bool
{
    $root = realpath(dirname(__DIR__) . '/public/assets');
    $at = strpos($uriPath, '/assets/');
    $file = $at === false || !$root ? false : realpath($root . '/' . rawurldecode(substr($uriPath, $at + 8)));
    if (!$file || !is_file($file) || !str_starts_with($file, $root . DIRECTORY_SEPARATOR)) {
        return false;
    }
    $types = ['css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'woff2' => 'font/woff2', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml', 'txt' => 'text/plain; charset=utf-8', 'json' => 'application/speculationrules+json'];
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if (!isset($types[$ext])) {
        return false;
    }
    $tag = '"' . dechex((int) filemtime($file)) . '-' . dechex((int) filesize($file)) . '"';
    header_remove('X-Powered-By');
    header('Cache-Control: public, max-age=31536000, immutable');
    header('ETag: ' . $tag);
    header('X-Content-Type-Options: nosniff');
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $tag) {
        http_response_code(304);
        return true;
    }
    header('Content-Type: ' . $types[$ext]);
    if (in_array($ext, ['css', 'js', 'svg'], true) && str_contains($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip') && function_exists('gzencode')) {
        $body = gzencode((string) file_get_contents($file), 5);
        header('Content-Encoding: gzip');
        header('Vary: Accept-Encoding');
        header('Content-Length: ' . strlen($body));
        echo $body;
        return true;
    }
    header('Content-Length: ' . filesize($file));
    readfile($file);
    return true;
}
