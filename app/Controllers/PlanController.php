<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Tenant;
use App\Core\Validator;
use App\Models\Plan;
use App\Services\Settings;

final class PlanController
{
    public function index(): void
    {
        Settings::set('plans_reviewed', true);
        $plans = DB::fetchAll(
            "SELECT p.*,
                (SELECT COUNT(*) FROM members m WHERE m.gym_id = p.gym_id AND m.current_plan_id = p.id AND m.expires_on >= ?) AS active_members
             FROM membership_plans p WHERE p.gym_id = ? ORDER BY p.is_active DESC, p.sort_order, p.price",
            [today(), Tenant::id()]
        );
        view('plans/index', ['title' => 'Plans', 'plans' => $plans]);
    }

    public function store(): void
    {
        $data = $this->validate();
        $data['sort_order'] = (int) DB::value('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM membership_plans WHERE gym_id = ?', [Tenant::id()]);
        $data['created_at'] = now();
        $id = Plan::create($data);
        audit('plan.created', 'plan', $id, ['name' => $data['name'], 'price' => $data['price']]);
        flash('success', '“' . named($data['name']) . '” plan created.');
        redirect('/plans');
    }

    public function update(string $id): void
    {
        $plan = Plan::findOrFail($id);
        $data = $this->validate();
        Plan::updateById($plan['id'], $data);
        audit('plan.updated', 'plan', (int) $plan['id'], ['from' => $plan['price'], 'to' => $data['price']]);
        flash('success', 'Plan updated. Existing memberships keep the price they were sold at.');
        redirect('/plans');
    }

    public function toggle(string $id): void
    {
        $plan = Plan::findOrFail($id);
        Plan::updateById($plan['id'], ['is_active' => $plan['is_active'] ? 0 : 1]);
        flash('success', $plan['is_active'] ? '“' . named($plan['name']) . '” hidden. Members already on it are not affected.' : '“' . named($plan['name']) . '” is available again.');
        redirect('/plans');
    }

    private function validate(): array
    {
        $v = Validator::make($_POST, [
            'name'           => 'required|max:80',
            'duration_value' => 'required|integer|min:1|max:1000',
            'duration_unit'  => 'required|in:day,month',
            'price'          => 'required|numeric|min:0|max:1000000',
            'admission_fee'  => 'nullable|numeric|min:0|max:100000',
            'description'    => 'nullable|max:255',
        ], ['duration_value' => 'Duration', 'admission_fee' => 'Admission fee']);
        if ($v->fails()) {
            back_with_errors($v->errors());
        }
        $data = $v->validated();
        $data['admission_fee'] ??= 0;
        return $data;
    }
}
