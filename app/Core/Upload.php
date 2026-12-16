<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Safe image uploads. Every image is decoded and re-encoded as JPEG, which
 * strips anything hidden inside the file (scripts, EXIF/GPS data) and keeps
 * files small on slow connections. Files are stored outside /public and only
 * served through a controller that checks the gym.
 */
final class Upload
{
    private const TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/bmp', 'image/x-ms-bmp', 'image/avif'];
    private const MAX_PIXELS = 50_000_000; // bigger than any normal phone photo; protects the server's memory
    private const DRAFTS = 'drafts';

    /**
     * The photo sent with a form, kept safe until the form is accepted.
     *
     * Browsers empty the file box whenever a page reloads, so a photo would be lost each time
     * another field has a mistake. Here it is saved straight away as a draft; the form comes back
     * with a hidden draft number (see photo_draft_field()) and the next try picks the photo up.
     *
     * @return array{0:?string,1:?string} [draft path, error message]
     */
    public static function draft(string $field = 'photo'): array
    {
        $key = $_POST['photo_draft'] ?? '';
        unset($_POST['photo_draft']);
        $drafts = (array) Session::get('photo_drafts', []);
        $path = is_string($key) ? ($drafts[$key] ?? null) : null;

        $file = Request::file($field);
        if ($file) {
            try {
                $path = self::image($file, self::DRAFTS);
            } catch (\RuntimeException $e) {
                return [null, $e->getMessage()];
            }
            self::sweepDrafts();
            $key = bin2hex(random_bytes(8));
            Session::put('photo_drafts', array_slice([$key => $path] + $drafts, 0, 5, true));
        }
        if (!self::absolute($path)) {
            return [null, null];
        }
        $_POST['photo_draft'] = $key; // comes back to the form if another field has a mistake
        return [$path, null];
    }

    /** The form was accepted: move the draft to its real folder. */
    public static function keep(?string $draft, string $folder): ?string
    {
        $from = self::absolute($draft);
        if (!$from) {
            return null;
        }
        $to = trim($folder, '/') . '/' . basename($from);
        self::makeDir(dirname($to));
        if (!rename($from, STORAGE_PATH . '/uploads/' . $to)) {
            throw new \RuntimeException('Could not save the photo.');
        }
        Session::put('photo_drafts', array_filter((array) Session::get('photo_drafts', []), static fn($p) => $p !== $draft));
        return $to;
    }

    /** The draft's picture for the form that came back, as a data: address (drafts have no public URL). */
    public static function draftPreview(string $key): ?string
    {
        $path = self::absolute(((array) Session::get('photo_drafts', []))[$key] ?? null);
        return $path ? 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($path)) : null;
    }

    /** Forms that were never finished: remove their photos after a day. */
    private static function sweepDrafts(): void
    {
        foreach (glob(STORAGE_PATH . '/uploads/' . self::DRAFTS . '/*.jpg') ?: [] as $f) {
            if (filemtime($f) < time() - 86400) {
                @unlink($f);
            }
        }
    }

    private static function makeDir(string $folder): string
    {
        $dir = STORAGE_PATH . '/uploads/' . $folder;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            error_log('Photo folder cannot be created: ' . $dir);
            throw new \RuntimeException('Could not save the photo.');
        }
        return $dir;
    }

    /**
     * @return string path relative to storage/uploads
     * @throws \RuntimeException with a user-friendly message
     */
    public static function image(array $file, string $folder, int $maxSide = 720): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException(match ($file['error'] ?? null) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'That photo is too large.',
                default => 'The photo could not be uploaded. Please try again.',
            });
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            throw new \RuntimeException('The photo could not be uploaded. Please try again.');
        }
        $maxBytes = (int) config('upload_max_mb', 15) * 1024 * 1024;
        if ($file['size'] > $maxBytes) {
            throw new \RuntimeException('Photo must be smaller than ' . config('upload_max_mb', 15) . ' MB.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime, self::TYPES, true)) {
            throw new \RuntimeException(str_contains((string) $mime, 'hei')
                ? 'This is an iPhone HEIC photo, which can’t be read here. Please choose a JPG or PNG.'
                : 'Please choose a JPG, PNG or WEBP photo.');
        }
        [$pw, $ph] = @getimagesize($file['tmp_name']) ?: [0, 0];
        if ($pw * $ph > self::MAX_PIXELS) {
            throw new \RuntimeException('That photo is too large. Please choose a smaller one.');
        }

        $src = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
        if ($src === false) {
            throw new \RuntimeException('That file doesn’t look like a valid photo.');
        }
        $src = self::fixOrientation($src, $file['tmp_name'], $mime);

        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, $maxSide / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // flatten transparency
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        $folder = trim($folder, '/');
        $dir = self::makeDir($folder);
        $name = bin2hex(random_bytes(16)) . '.jpg';
        if (!@imagejpeg($dst, $dir . '/' . $name, 82)) {
            error_log('Photo cannot be written to ' . $dir);
            throw new \RuntimeException('Could not save the photo. Please try again.');
        }
        imagedestroy($src);
        imagedestroy($dst);

        return $folder . '/' . $name;
    }

    public static function absolute(?string $relative): ?string
    {
        if (!$relative || str_contains($relative, '..')) {
            return null;
        }
        $path = STORAGE_PATH . '/uploads/' . $relative;
        return is_file($path) ? $path : null;
    }

    public static function delete(?string $relative): void
    {
        $path = self::absolute($relative);
        if ($path) {
            @unlink($path);
        }
    }

    /** Stream a stored image to the browser. */
    public static function serve(?string $relative): never
    {
        $path = self::absolute($relative);
        if (!$path) {
            throw new HttpException(404);
        }
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=604800');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    /** Phone photos are often stored sideways with an EXIF rotation flag. */
    private static function fixOrientation(\GdImage $img, string $path, string $mime): \GdImage
    {
        if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data($path);
        $rotated = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => imagerotate($img, 180, 0),
            6 => imagerotate($img, -90, 0),
            8 => imagerotate($img, 90, 0),
            default => $img,
        };
        return $rotated ?: $img;
    }
}
