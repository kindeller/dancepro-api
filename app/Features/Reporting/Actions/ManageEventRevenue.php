<?php

namespace App\Features\Reporting\Actions;

use App\Features\Reporting\Models\EventRevenueChange;
use App\Features\Reporting\Models\EventRevenueExpense;
use App\Features\Reporting\Models\EventRevenueSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ManageEventRevenue
{
    public function settings(User $user, array $event, array $data): void
    {
        DB::transaction(function () use ($user, $event, $data): void {
            $setting = EventRevenueSetting::query()->firstOrCreate(['kind' => $event['kind'], 'event_uuid' => $event['uuid']]);
            $setting = EventRevenueSetting::query()->lockForUpdate()->findOrFail($setting->id);
            $before = $setting->only(['days', 'routines', 'crew_wages_cents', 'target_per_day_cents']);
            $setting->fill(['days' => $data['days'] ?? null, 'routines' => $data['routines'] ?? null,
                'crew_wages_cents' => isset($data['crew_wages']) ? $this->cents($data['crew_wages']) : null,
                'target_per_day_cents' => $this->cents($data['target_per_day']), 'updated_by_user_id' => $user->id])->save();
            $this->audit($user, $event, 'settings', ['before' => $before, 'after' => $setting->only(array_keys($before))]);
        });
    }

    public function expense(User $user, array $event, array $data): void
    {
        DB::transaction(function () use ($user, $event, $data): void {
            $expense = EventRevenueExpense::query()->create(['kind' => $event['kind'], 'event_uuid' => $event['uuid'],
                'category' => $data['category'], 'description' => $data['description'], 'amount_cents' => $this->cents($data['amount']),
                'expense_date' => $data['expense_date'], 'created_by_user_id' => $user->id]);
            $this->audit($user, $event, 'expense_added', $expense->only(['uuid', 'category', 'description', 'amount_cents', 'expense_date']));
        });
    }

    public function voidExpense(User $user, array $event, EventRevenueExpense $expense): void
    {
        DB::transaction(function () use ($user, $event, $expense): void {
            $expense = EventRevenueExpense::query()->lockForUpdate()->findOrFail($expense->id);
            abort_unless($expense->kind === $event['kind'] && $expense->event_uuid === $event['uuid'], 404);
            if ($expense->voided_at) {
                return;
            }
            $expense->update(['voided_at' => now()]);
            $this->audit($user, $event, 'expense_voided', ['uuid' => $expense->uuid, 'amount_cents' => $expense->amount_cents]);
        });
    }

    private function cents(string|int|float $value): int
    {
        return (int) round((float) $value * 100);
    }

    private function audit(User $user, array $event, string $action, array $details): void
    {
        EventRevenueChange::query()->create(['kind' => $event['kind'], 'event_uuid' => $event['uuid'], 'user_id' => $user->id,
            'action' => $action, 'details' => $details, 'created_at' => now()]);
    }
}
