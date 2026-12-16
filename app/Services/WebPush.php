<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Free phone notifications (the Web Push standard: RFC 8030, 8291, 8292).
 *
 * Chrome/Android deliver through Google's push service, iPhone (site added to the
 * home screen) through Apple's, Firefox through Mozilla's. All free, no account,
 * no per-message cost. We sign each request with our own key pair (VAPID) and
 * encrypt the message so only the member's phone can read it.
 */
final class WebPush
{
    /** Only real browser push services. Stops anyone using us to send requests to other servers. */
    private const ALLOWED_HOSTS = [
        'fcm.googleapis.com', 'android.googleapis.com',          // Chrome, Edge on Android, Samsung Internet
        'updates.push.services.mozilla.com', 'push.services.mozilla.com', // Firefox
        'web.push.apple.com',                                    // Safari / iPhone home-screen apps
    ];
    private const ALLOWED_SUFFIXES = ['.push.apple.com', '.notify.windows.com']; // Apple, Edge on Windows

    private const RECORD_SIZE = 4096;
    private const BATCH = 50;

    private static ?array $vapid = null;
    private static array $jwtCache = [];

    // ───────────── Keys ─────────────

    /** Public key the browser needs when subscribing (base64url). */
    public static function publicKey(): string
    {
        return self::vapid()['public'];
    }

    /** Our signing key pair, created once and kept in the database. */
    private static function vapid(): array
    {
        if (self::$vapid !== null) {
            return self::$vapid;
        }
        $row = DB::value("SELECT value FROM app_settings WHERE name = 'vapid'");
        if (!$row) {
            $key = openssl_pkey_new(self::ecArgs()) ?: throw new \RuntimeException('Could not create notification keys: ' . self::opensslError());
            openssl_pkey_export($key, $pem, null, self::configArg()) ?: throw new \RuntimeException('Could not save notification keys: ' . self::opensslError());
            $d = openssl_pkey_get_details($key);
            $public = b64url_encode("\x04" . self::pad32($d['ec']['x']) . self::pad32($d['ec']['y']));
            DB::query(
                'INSERT IGNORE INTO app_settings (name, value, updated_at) VALUES (\'vapid\', ?, ?)',
                [json_encode(['private_pem' => $pem, 'public' => $public]), now()]
            );
            $row = DB::value("SELECT value FROM app_settings WHERE name = 'vapid'"); // another request may have won the race
        }
        $v = json_decode((string) $row, true);
        return self::$vapid = ['pem' => $v['private_pem'], 'public' => $v['public']];
    }

    // ───────────── Subscriptions ─────────────

    public static function isAllowedEndpoint(string $endpoint): bool
    {
        $p = parse_url($endpoint);
        if (!$p || empty($p['host']) || strlen($endpoint) > 700) {
            return false;
        }
        if (config('push_allow_any_endpoint') && config('debug')) {
            return true; // local testing only
        }
        if (($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['pass']) || (isset($p['port']) && (int) $p['port'] !== 443)) {
            return false;
        }
        $host = strtolower($p['host']);
        if (in_array($host, self::ALLOWED_HOSTS, true)) {
            return true;
        }
        foreach (self::ALLOWED_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }
        return false;
    }

    /** Checks a subscription sent by the browser. Returns [endpoint, p256dh, auth] or null. */
    public static function parseSubscription(mixed $sub): ?array
    {
        $endpoint = is_array($sub) ? (string) ($sub['endpoint'] ?? '') : '';
        $p256dh = (string) ($sub['keys']['p256dh'] ?? '');
        $auth = (string) ($sub['keys']['auth'] ?? '');
        if (!self::isAllowedEndpoint($endpoint)) {
            return null;
        }
        if (strlen(b64url_decode($p256dh)) !== 65 || strlen(b64url_decode($auth)) < 16) {
            return null;
        }
        return [$endpoint, $p256dh, $auth];
    }

    // ───────────── Sending ─────────────

    /**
     * Send one notification to many phones at once.
     *
     * @param array $subs     rows from push_subscriptions (id, endpoint, p256dh, auth)
     * @param array $payload  ['title' => …, 'body' => …, 'url' => 'm/abc', 'tag' => …]
     * @param array $opt      ttl (seconds), urgency (low|normal|high), topic
     * @return array<int,int> subscription id => HTTP status (0 = network error)
     */
    public static function send(array $subs, array $payload, array $opt = []): array
    {
        $jobs = [];
        foreach ($subs as $s) {
            $jobs[] = ['sub' => $s, 'payload' => $payload, 'opt' => $opt];
        }
        $out = [];
        foreach (self::sendJobs($jobs) as $i => $code) {
            $out[(int) $jobs[$i]['sub']['id']] = $code;
        }
        return $out;
    }

    /**
     * Send a different notification to each phone, in parallel batches.
     *
     * @param list<array{sub:array, payload:array, opt?:array}> $jobs
     * @return array<int,int> job index => HTTP status (0 = network or encryption error)
     */
    public static function sendJobs(array $jobs): array
    {
        $codes = [];
        $bySub = [];
        foreach (array_chunk($jobs, self::BATCH, true) as $batch) {
            $mh = curl_multi_init();
            $handles = [];
            foreach ($batch as $i => $job) {
                $s = $job['sub'];
                $opt = $job['opt'] ?? [];
                try {
                    $body = json_encode($job['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if (strlen($body) > self::RECORD_SIZE - 120) {
                        throw new \LengthException('Notification text is too long.');
                    }
                    $data = self::encrypt($body, b64url_decode($s['p256dh']), b64url_decode($s['auth']));
                } catch (\Throwable $e) {
                    error_log('WebPush: could not prepare message for subscription ' . $s['id'] . ': ' . $e->getMessage());
                    $codes[$i] = 0;
                    continue;
                }
                $headers = [
                    'Content-Type: application/octet-stream',
                    'Content-Encoding: aes128gcm',
                    'TTL: ' . (int) ($opt['ttl'] ?? 12 * 3600),
                    'Urgency: ' . ($opt['urgency'] ?? 'normal'),
                    'Authorization: vapid t=' . self::jwt(self::audience($s['endpoint'])) . ', k=' . self::publicKey(),
                ];
                if (!empty($opt['topic'])) {
                    $headers[] = 'Topic: ' . substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $opt['topic']), 0, 32);
                }
                $ch = curl_init($s['endpoint']);
                curl_setopt_array($ch, [
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => $data,
                    CURLOPT_HTTPHEADER     => $headers,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 5,
                    CURLOPT_TIMEOUT        => 10,
                    CURLOPT_FOLLOWLOCATION => false,
                ]);
                curl_multi_add_handle($mh, $ch);
                $handles[$i] = $ch;
            }
            do {
                $status = curl_multi_exec($mh, $running);
                if ($running) {
                    curl_multi_select($mh, 1.0);
                }
            } while ($running && $status === CURLM_OK);

            foreach ($handles as $i => $ch) {
                $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                if ($code === 0 || ($code >= 400 && $code !== 404 && $code !== 410)) {
                    error_log('WebPush: subscription ' . $jobs[$i]['sub']['id'] . " got HTTP {$code} " . curl_error($ch) . ' ' . substr((string) curl_multi_getcontent($ch), 0, 200));
                }
                $codes[$i] = $code;
                $bySub[(int) $jobs[$i]['sub']['id']] = $code;
                curl_multi_remove_handle($mh, $ch);
            }
            curl_multi_close($mh);
        }

        self::housekeeping($bySub);
        ksort($codes);
        return $codes;
    }

    /** Did at least one phone accept it? */
    public static function anyDelivered(array $results): bool
    {
        foreach ($results as $code) {
            if ($code >= 200 && $code < 300) {
                return true;
            }
        }
        return false;
    }

    /** Forget phones that unsubscribed (404/410) or keep failing. */
    private static function housekeeping(array $results): void
    {
        $ok = $gone = $failed = [];
        foreach ($results as $id => $code) {
            if ($code >= 200 && $code < 300) {
                $ok[] = $id;
            } elseif ($code === 404 || $code === 410) {
                $gone[] = $id;
            } else {
                $failed[] = $id;
            }
        }
        $in = static fn(array $ids) => implode(',', array_fill(0, count($ids), '?'));
        if ($ok) {
            DB::query('UPDATE push_subscriptions SET fail_count = 0, last_ok_at = ? WHERE id IN (' . $in($ok) . ')', [now(), ...$ok]);
        }
        if ($gone) {
            DB::query('DELETE FROM push_subscriptions WHERE id IN (' . $in($gone) . ')', $gone);
        }
        if ($failed) {
            DB::query('UPDATE push_subscriptions SET fail_count = LEAST(fail_count + 1, 250) WHERE id IN (' . $in($failed) . ')', $failed);
            DB::query('DELETE FROM push_subscriptions WHERE fail_count >= 20');
        }
    }

    // ───────────── Encryption (RFC 8291, aes128gcm) ─────────────

    /**
     * Encrypt a message for one browser subscription.
     * $fixed is only for tests: [server private key PEM, server public key (65 bytes), salt (16 bytes)].
     */
    public static function encrypt(string $plaintext, string $uaPublic, string $authSecret, ?array $fixed = null): string
    {
        if (strlen($uaPublic) !== 65 || $uaPublic[0] !== "\x04") {
            throw new \InvalidArgumentException('Bad subscription key.');
        }
        if ($fixed) {
            [$asPrivate, $asPublic, $salt] = $fixed;
        } else {
            $key = openssl_pkey_new(self::ecArgs()) ?: throw new \RuntimeException('Key error: ' . self::opensslError());
            $d = openssl_pkey_get_details($key);
            $asPrivate = $key;
            $asPublic = "\x04" . self::pad32($d['ec']['x']) . self::pad32($d['ec']['y']);
            $salt = random_bytes(16);
        }

        $shared = openssl_pkey_derive(self::publicKeyPem($uaPublic), $asPrivate, 32);
        if ($shared === false) {
            throw new \RuntimeException('Key agreement failed: ' . self::opensslError());
        }
        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\x00" . $uaPublic . $asPublic, $authSecret);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

        $tag = '';
        $cipher = openssl_encrypt($plaintext . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cipher === false) {
            throw new \RuntimeException('Encryption failed: ' . self::opensslError());
        }
        return $salt . pack('N', self::RECORD_SIZE) . chr(65) . $asPublic . $cipher . $tag;
    }

    // ───────────── Signing (RFC 8292, VAPID) ─────────────

    private static function jwt(string $audience): string
    {
        $cached = self::$jwtCache[$audience] ?? null;
        if ($cached && $cached['exp'] > time() + 600) {
            return $cached['token'];
        }
        $exp = time() + 12 * 3600;
        $head = b64url_encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = b64url_encode(json_encode(['aud' => $audience, 'exp' => $exp, 'sub' => self::subject()], JSON_UNESCAPED_SLASHES));
        if (!openssl_sign("{$head}.{$claims}", $der, self::vapid()['pem'], OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Signing failed: ' . self::opensslError());
        }
        $token = "{$head}.{$claims}." . b64url_encode(self::derToRaw($der));
        self::$jwtCache[$audience] = ['token' => $token, 'exp' => $exp];
        return $token;
    }

    private static function subject(): string
    {
        $s = trim((string) config('push_subject', ''));
        if ($s !== '') {
            return $s;
        }
        $url = (string) config('app_url', '');
        return str_starts_with($url, 'https://') ? rtrim($url, '/') : 'mailto:admin@example.com';
    }

    private static function audience(string $endpoint): string
    {
        $p = parse_url($endpoint);
        return $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    }

    /** OpenSSL gives ECDSA signatures as DER; JWT wants the raw 64-byte r‖s. */
    private static function derToRaw(string $der): string
    {
        $pos = 2;
        if (ord($der[1]) & 0x80) {
            $pos += ord($der[1]) & 0x7f;
        }
        $parts = [];
        for ($i = 0; $i < 2; $i++) {
            $pos++; // 0x02 INTEGER
            $len = ord($der[$pos++]);
            $parts[] = self::pad32(ltrim(substr($der, $pos, $len), "\x00"));
            $pos += $len;
        }
        return $parts[0] . $parts[1];
    }

    // ───────────── Helpers ─────────────

    /** Raw P-256 public point (65 bytes) → PEM that OpenSSL understands. */
    public static function publicKeyPem(string $raw): string
    {
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw;
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /** Raw P-256 private key + public point → PEM (used by tests with fixed keys). */
    public static function privateKeyPem(string $d, string $publicRaw): string
    {
        $der = hex2bin('30770201010420') . self::pad32($d)
             . hex2bin('a00a06082a8648ce3d030107a144034200') . $publicRaw;
        return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
    }

    private static function pad32(string $bin): string
    {
        return str_pad($bin, 32, "\x00", STR_PAD_LEFT);
    }

    private static function ecArgs(): array
    {
        return ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC] + self::configArg();
    }

    /**
     * Windows/XAMPP PHP can't find openssl.cnf on its own; point it there. Linux hosts don't need this.
     * XAMPP's Apache sets OPENSSL_CONF to C:/xampp/apache/bin/openssl.cnf, a file it doesn't ship,
     * so that setting is only trusted when the file is really there.
     */
    private static function configArg(): array
    {
        static $arg = null;
        if ($arg === null) {
            $arg = [];
            $env = getenv('OPENSSL_CONF');
            if (!$env || !is_file($env)) {
                foreach ([dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf', 'C:/xampp/php/extras/ssl/openssl.cnf', 'C:/xampp/apache/conf/openssl.cnf'] as $file) {
                    if (is_file($file)) {
                        $arg = ['config' => $file];
                        break;
                    }
                }
            }
        }
        return $arg;
    }

    private static function opensslError(): string
    {
        $last = '';
        while ($m = openssl_error_string()) {
            $last = $m;
        }
        return $last;
    }
}
