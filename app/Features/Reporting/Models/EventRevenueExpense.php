<?php

namespace App\Features\Reporting\Models;

use App\Shared\Models\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

class EventRevenueExpense extends Model
{
    use HasPublicUuid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'expense_date' => 'date', 'voided_at' => 'datetime'];
    }
}
