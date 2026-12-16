<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Request;

/** One-time links to choose a password: forgotten passwords and new staff. Only a hash is stored. */
final class PasswordReset
{
    /** Make a link for this user. Older unused links stop working. */
    public static function link(int $userId, int $hours = 24): string
    {
        $token = b64url_encode(random_bytes(24));
        DB::query("UPDATE password_resets SET expires_at = ? WHERE user_id = ? AND status = 'sent' AND expires_at > ?", [now(), $userId, now()]);
        DB::query("UPDATE password_resets SET status = 'helped' WHERE user_id = ? AND status = 'asked'", [$userId]);
        DB::insert('password_resets', [
            'user_id' => $userId, 'token_hash' => hash('sha256', $token), 'status' => 'sent',
            'expires_at' => date('Y-m-d H:i:s', time() + $hours * 3600), 'ip' => Request::ip(), 'created_at' => now(),
        ]);
        return full_url('/reset/' . $token);
    }

    /** @return ?array the user, if the link is still good */
    public static function user(string $token): ?array
    {
        return DB::fetch(
            "SELECT u.*, r.id AS reset_id FROM password_resets r JOIN users u ON u.id = r.user_id
              WHERE r.token_hash = ? AND r.status = 'sent' AND r.expires_at > ? AND u.status = 'active'",
            [hash('sha256', $token), now()]
        );
    }

    /** True only for the first use, even if the form is sent twice at once. */
    public static function consume(int $resetId): bool
    {
        return DB::query("UPDATE password_resets SET status = 'used' WHERE id = ? AND status = 'sent'", [$resetId])->rowCount() === 1;
    }

    /** Somebody forgot their password: email the link, or ask the person who can help. */
    public static function forgot(array $user): void
    {
        $recent = (int) DB::value('SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > ?', [$user['id'], date('Y-m-d H:i:s', time() - 3600)]);
        if ($recent >= 3) {
            return;
        }
        if ($user['email'] && Mailer::leftToday() > 0) {
            $url = self::link((int) $user['id'], 1);
            $text = 'Hi ' . first_name($user['name']) . ",\n\nOpen this link to choose a new password. It works once, for 1 hour:\n{$url}\n\n"
                . "If you didn’t ask for this, ignore this email. Your password has not changed.\n\n" . config('app_name');
            if (Mailer::send($user['email'], 'Choose a new password', $text)) {
                return;
            }
        }
        DB::insert('password_resets', ['user_id' => $user['id'], 'status' => 'asked', 'ip' => Request::ip(), 'created_at' => now()]);
        if ($user['gym_id'] !== null && $user['role'] !== 'owner') {
            Reminders::notifyOwner((int) $user['gym_id'], [
                'title' => $user['name'] . ' forgot their password',
                'body'  => 'Tap to send them a new link on WhatsApp.',
                'url'   => 'staff',
                'tag'   => 'gs-reset-' . $user['id'],
            ]);
        }
    }

    /** Owners waiting for a link from the platform admin. */
    public static function waitingOwners(): array
    {
        return DB::fetchAll(
            "SELECT u.id, u.name, u.phone, g.id AS gym_id, g.name AS gym_name, MAX(r.created_at) AS asked_at
               FROM password_resets r JOIN users u ON u.id = r.user_id JOIN gyms g ON g.id = u.gym_id
              WHERE r.status = 'asked' AND u.role = 'owner' AND u.status = 'active' AND r.created_at >= ?
              GROUP BY u.id, u.name, u.phone, g.id, g.name ORDER BY asked_at DESC",
            [date('Y-m-d H:i:s', time() - 7 * 86400)]
        );
    }
}
