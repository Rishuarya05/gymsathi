<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Validator;
use App\Services\Mailer;
use App\Services\PasswordReset;

/** Forgotten passwords, the one-time link, and changing your own password. */
final class PasswordController
{
    private const RULE = ['password' => 'required|min:8|max:72'];

    public function forgotForm(): void
    {
        view('auth/forgot', ['title' => 'Forgot password', 'sent' => Request::query('sent') === '1', 'email' => Mailer::enabled()], 'auth');
    }

    public function forgot(): void
    {
        $login = mb_strtolower((string) Request::input('login', ''));
        $phone = str_contains($login, '@') ? null : normalize_phone($login);
        if (!$phone && !filter_var($login, FILTER_VALIDATE_EMAIL)) {
            back_with_errors(['login' => 'Enter your mobile number or email.']);
        }
        // One phone or office can't use this to flood people with messages
        $ip = Request::ip();
        $tries = (int) DB::value("SELECT COUNT(*) FROM login_attempts WHERE identifier = 'forgot' AND ip = ? AND attempted_at > ?", [$ip, date('Y-m-d H:i:s', time() - 3600)]);
        if ($tries < 10) {
            DB::insert('login_attempts', ['identifier' => 'forgot', 'ip' => $ip, 'attempted_at' => now()]);
            $user = $phone ? DB::fetch("SELECT * FROM users WHERE phone = ? AND status = 'active'", [$phone])
                           : DB::fetch("SELECT * FROM users WHERE email = ? AND status = 'active'", [$login]);
            if ($user) {
                PasswordReset::forgot($user);
            }
        }
        redirect('/forgot?sent=1'); // the same answer whether or not the account exists
    }

    public function resetForm(string $token): void
    {
        header('Referrer-Policy: no-referrer'); // the link is a secret
        $user = PasswordReset::user($token);
        view('auth/reset', ['title' => 'Choose a password', 'token' => $token, 'user' => $user], 'auth');
    }

    public function reset(string $token): void
    {
        $user = PasswordReset::user($token);
        if (!$user) {
            redirect('/reset/' . $token); // explains that the link is used up
        }
        $v = Validator::make($_POST, self::RULE);
        if ($v->fails()) {
            \App\Core\Session::flash('errors', $v->errors());
            redirect('/reset/' . $token);
        }
        if (!PasswordReset::consume((int) $user['reset_id'])) {
            redirect('/reset/' . $token);
        }
        Auth::setPassword((int) $user['id'], (string) $_POST['password']);
        DB::query('DELETE FROM login_attempts WHERE identifier IN (?, ?)', [(string) $user['phone'], (string) $user['email']]);
        DB::insert('activity_log', [
            'gym_id' => $user['gym_id'], 'user_id' => $user['id'], 'action' => 'password.reset', 'entity_type' => 'user', 'entity_id' => $user['id'],
            'ip' => Request::ip(), 'created_at' => now(),
        ]);
        if ($user['gym_id'] !== null && DB::value('SELECT status FROM gyms WHERE id = ?', [$user['gym_id']]) === 'suspended') {
            flash('info', 'Password saved. This gym account is suspended, so you can’t sign in yet.');
            redirect('/login');
        }
        Auth::login($user);
        flash('success', 'Your password is set. Use it with your mobile number next time.');
        redirect($user['role'] === 'super_admin' ? '/admin' : '/dashboard');
    }

    public function accountForm(): void
    {
        view('auth/account', ['title' => 'Change password', 'user' => Auth::user()], Auth::isSuperAdmin() ? 'admin' : 'app');
    }

    public function change(): void
    {
        $user = Auth::user() ?? throw new HttpException(403);
        $v = Validator::make($_POST, self::RULE);
        $errors = $v->errors();
        if (!password_verify((string) ($_POST['current'] ?? ''), $user['password_hash'])) {
            $errors['current'] = 'That isn’t your current password.';
        }
        if ($errors) {
            \App\Core\Session::flash('errors', $errors);
            flash('error', 'Please fix the highlighted fields.');
            redirect('/account');
        }
        Auth::setPassword((int) $user['id'], (string) $_POST['password']);
        audit('password.changed', 'user', (int) $user['id']);
        flash('success', 'Password changed. Other phones and computers are signed out.');
        redirect('/account');
    }
}
