<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Sends plain-text email through any SMTP account, e.g. a free Gmail one (with an app password).
 * Settings: 'mail' in config.local.php. Without them email is simply off.
 */
final class Mailer
{
    public static function enabled(): bool
    {
        return (string) config('mail.host', '') !== '' && (string) config('mail.user', '') !== '';
    }

    /** Free accounts have a daily limit (Gmail: 500), shared by everything we send. */
    public static function leftToday(): int
    {
        if (!self::enabled()) {
            return 0;
        }
        [$day, $n] = explode(':', DB::value("SELECT value FROM app_settings WHERE name = 'mail_count'") . ':0');
        return max(0, (int) config('mail.daily_limit', 400) - ($day === today() ? (int) $n : 0));
    }

    public static function send(string $to, string $subject, string $text, ?string $fromName = null): bool
    {
        if (self::leftToday() <= 0 || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        try {
            self::deliver($to, $subject, $text, $fromName ?: (string) config('app_name'));
        } catch (\Throwable $e) {
            error_log('Email not sent: ' . $e->getMessage());
            return false;
        }
        $today = today();
        DB::query(
            "INSERT INTO app_settings (name, value, updated_at) VALUES ('mail_count', CONCAT(?, ':1'), ?)
             ON DUPLICATE KEY UPDATE value = IF(value LIKE CONCAT(?, ':%'), CONCAT(?, ':', SUBSTRING_INDEX(value, ':', -1) + 1), VALUES(value)), updated_at = VALUES(updated_at)",
            [$today, now(), $today, $today]
        );
        return true;
    }

    private static function deliver(string $to, string $subject, string $text, string $fromName): void
    {
        $host = (string) config('mail.host');
        $port = (int) config('mail.port', 587);
        $secure = (string) config('mail.secure', $port === 465 ? 'ssl' : 'tls'); // tls | ssl | none
        $user = (string) config('mail.user');
        $from = (string) config('mail.from', '') ?: $user;

        $s = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $err, 10);
        if (!$s) {
            throw new \RuntimeException("cannot reach {$host}:{$port} ({$err})");
        }
        stream_set_timeout($s, 15);
        $say = static function (?string $line, int $expect) use ($s): void {
            if ($line !== null) {
                fwrite($s, $line . "\r\n");
            }
            do {
                $reply = fgets($s, 1024);
                if ($reply === false) {
                    throw new \RuntimeException('the mail server stopped answering');
                }
            } while (($reply[3] ?? ' ') === '-');
            if ((int) $reply !== $expect) {
                throw new \RuntimeException('mail server said: ' . trim($reply));
            }
        };
        try {
            $say(null, 220);
            $say('EHLO gymsathi', 250);
            if ($secure === 'tls') {
                $say('STARTTLS', 220);
                if (!@stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new \RuntimeException('secure connection failed');
                }
                $say('EHLO gymsathi', 250);
            }
            $say('AUTH LOGIN', 334);
            $say(base64_encode($user), 334);
            $say(base64_encode((string) config('mail.pass', '')), 235);
            $say('MAIL FROM:<' . $from . '>', 250);
            $say('RCPT TO:<' . $to . '>', 250);
            $say('DATA', 354);
            $enc = static fn(string $v) => '=?UTF-8?B?' . base64_encode(trim((string) preg_replace('/\s+/u', ' ', mb_substr($v, 0, 120)))) . '?=';
            $say(implode("\r\n", [
                'Date: ' . date('r'),
                'From: ' . $enc($fromName) . ' <' . $from . '>',
                'To: <' . $to . '>',
                'Subject: ' . $enc($subject),
                'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (substr((string) strrchr($from, '@'), 1) ?: 'localhost') . '>',
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
                '',
                rtrim(chunk_split(base64_encode($text), 76, "\r\n")),
                '.',
            ]), 250);
            fwrite($s, "QUIT\r\n");
        } finally {
            fclose($s);
        }
    }
}
