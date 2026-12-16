<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Tenant;
use App\Core\Validator;
use App\Services\PasswordReset;

/** Staff logins. Nobody hands passwords around: each person gets a link and chooses their own. Owner only. */
final class StaffController
{
    public const ROLES = [
        'manager'      => 'Everything except settings, staff and subscription',
        'receptionist' => 'Members, payments, cash count, shop, join requests and reminders. Can’t cancel receipts or see income',
        'trainer'      => 'Sees members, marks visits, gives workout and diet plans, runs classes. No payments or income',
    ];

    public function index(): void
    {
        $staff = DB::fetchAll(
            "SELECT u.*, (SELECT MAX(r.created_at) FROM password_resets r WHERE r.user_id = u.id AND r.status = 'asked') AS asked_at
               FROM users u WHERE u.gym_id = ? ORDER BY (u.role = 'owner') DESC, (u.status = 'active') DESC, u.name",
            [Tenant::id()]
        );
        view('staff/index', [
            'title' => 'Staff',
            'staff' => $staff,
            'limit' => $this->limit(),
            'used'  => $this->used(),
            'gym'   => Tenant::gym(),
            'invite' => \App\Core\Session::getFlash('invite'),
        ]);
    }

    public function store(): void
    {
        $v = Validator::make($_POST, [
            'name'  => 'required|min:2|max:100',
            'phone' => 'required|phone',
            'role'  => 'required|in:' . implode(',', array_keys(self::ROLES)),
        ], ['phone' => 'Mobile number']);
        $errors = $v->errors();
        $in = $v->validated();
        if (empty($errors['phone']) && DB::value('SELECT 1 FROM users WHERE phone = ?', [$in['phone']])) {
            $errors['phone'] = 'This number already has a login.';
        }
        $limit = $this->limit();
        if (!$errors && $limit !== null && $this->used() >= $limit) {
            $errors['name'] = 'Your plan has ' . $limit . ' staff logins. Turn one off first, or upgrade your plan.';
        }
        if ($errors) {
            back_with_errors($errors);
        }
        $id = DB::insert('users', [
            'gym_id' => Tenant::id(), 'name' => $in['name'], 'phone' => $in['phone'], 'role' => $in['role'],
            'password_hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), // nobody knows it: they choose their own from the link
            'created_at' => now(),
        ]);
        audit('staff.added', 'user', $id, ['name' => $in['name'], 'role' => $in['role']]);
        $this->invite($id, $in['name'], $in['phone'], 'new');
    }

    /** A new link: they lost the first one, or forgot their password. */
    public function link(string $id): void
    {
        $u = $this->member($id);
        if ($u['status'] !== 'active') {
            flash('error', 'Turn this login on first.');
            redirect('/staff');
        }
        audit('staff.link_sent', 'user', (int) $u['id']);
        $this->invite((int) $u['id'], $u['name'], (string) $u['phone'], $u['last_login_at'] ? 'reset' : 'new');
    }

    public function update(string $id): void
    {
        $u = $this->member($id);
        $role = (string) ($_POST['role'] ?? '');
        if (!isset(self::ROLES[$role])) {
            throw new HttpException(400);
        }
        DB::update('users', ['role' => $role], 'id = ? AND gym_id = ?', [$u['id'], Tenant::id()]);
        audit('staff.role_changed', 'user', (int) $u['id'], ['from' => $u['role'], 'to' => $role]);
        flash('success', first_name($u['name']) . ' is now ' . strtolower(Auth::ROLE_LABELS[$role]) . '.');
        redirect('/staff');
    }

    public function toggle(string $id): void
    {
        $u = $this->member($id);
        $on = $u['status'] !== 'active';
        $limit = $this->limit();
        if ($on && $limit !== null && $this->used() >= $limit) {
            flash('error', 'Your plan has ' . $limit . ' staff logins. Turn another one off first.');
            redirect('/staff');
        }
        DB::update('users', ['status' => $on ? 'active' : 'disabled'], 'id = ? AND gym_id = ?', [$u['id'], Tenant::id()]);
        if (!$on) {
            DB::query('DELETE FROM push_subscriptions WHERE gym_id = ? AND user_id = ?', [Tenant::id(), $u['id']]);
        }
        audit($on ? 'staff.enabled' : 'staff.disabled', 'user', (int) $u['id']);
        flash('success', first_name($u['name']) . ($on ? ' can sign in again.' : ' is signed out and can’t sign in any more.'));
        redirect('/staff');
    }

    private function invite(int $id, string $name, string $phone, string $why): never
    {
        \App\Core\Session::flash('invite', [
            'name' => $name, 'phone' => $phone, 'why' => $why, 'link' => PasswordReset::link($id, 72),
        ]);
        redirect('/staff');
    }

    /** Never the owner's own login. */
    private function member(string $id): array
    {
        return DB::fetch("SELECT * FROM users WHERE id = ? AND gym_id = ? AND role <> 'owner'", [(int) $id, Tenant::id()]) ?? throw new HttpException(404);
    }

    private function limit(): ?int
    {
        $n = DB::value('SELECT max_staff FROM saas_plans WHERE id = ?', [Tenant::gym()['saas_plan_id']]);
        return $n === null || $n === false ? null : (int) $n;
    }

    private function used(): int
    {
        return (int) DB::value("SELECT COUNT(*) FROM users WHERE gym_id = ? AND role <> 'owner' AND status = 'active'", [Tenant::id()]);
    }
}
