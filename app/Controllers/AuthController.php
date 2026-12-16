<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Core\Session;
use App\Core\Validator;
use App\Services\GymRegistration;

final class AuthController
{
    public function showLogin(): void
    {
        view('auth/login', ['title' => 'Sign in'], 'auth');
    }

    public function login(): void
    {
        $login = (string) Request::input('login', '');
        $password = (string) ($_POST['password'] ?? '');
        if ($login === '' || $password === '') {
            back_with_errors(['login' => 'Enter your mobile/email and password.'], 'Enter your mobile/email and password.');
        }

        $error = Auth::attempt($login, $password);
        if ($error !== null) {
            back_with_errors(['login' => $error], $error);
        }

        $intended = Session::get('intended');
        Session::forget('intended');
        if (Auth::isSuperAdmin()) {
            redirect('/admin');
        }
        flash('success', 'Welcome back, ' . first_name(Auth::user()['name']) . '!');
        redirect(is_string($intended) && str_starts_with($intended, '/') && !str_starts_with($intended, '/admin') ? $intended : '/dashboard');
    }

    public function showSignup(): void
    {
        view('auth/signup', ['title' => 'Start your free trial'], 'auth');
    }

    public function signup(): void
    {
        $v = Validator::make($_POST, [
            'gym_name'   => 'required|min:3|max:120',
            'owner_name' => 'required|min:2|max:100',
            'phone'      => 'required|phone',
            'email'      => 'nullable|email|max:160',
            'city'       => 'nullable|max:80',
            'password'   => 'required|min:8|max:72',
        ], ['gym_name' => 'Gym name', 'owner_name' => 'Your name', 'phone' => 'Mobile number']);

        $errors = $v->errors();
        $data = $v->validated();
        if (empty($errors['phone']) && DB::value('SELECT 1 FROM users WHERE phone = ?', [$data['phone']])) {
            $errors['phone'] = 'This mobile number already has an account. Try signing in.';
        }
        if (!empty($data['email']) && empty($errors['email']) && DB::value('SELECT 1 FROM users WHERE email = ?', [$data['email']])) {
            $errors['email'] = 'This email already has an account. Try signing in.';
        }
        if ($errors) {
            back_with_errors($errors);
        }
        if (trim((string) ($_POST['website'] ?? '')) !== '') { // hidden field only bots fill in
            redirect('/login');
        }
        if (!Auth::allowed('signup', 3)) {
            back_with_errors(['gym_name' => 'Too many gyms were opened from this connection today. Please try again tomorrow, or contact us.']);
        }

        $userId = GymRegistration::register($data);
        Auth::login(DB::fetch('SELECT * FROM users WHERE id = ?', [$userId]));
        flash('success', 'Your gym is ready! ' . config('trial_days') . ' days free — no card needed.');
        redirect('/dashboard');
    }

    public function logout(): void
    {
        Auth::logout();
        Session::start();
        flash('info', 'You’ve been signed out.');
        redirect('/login');
    }
}
