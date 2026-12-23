<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class income_goal_result extends Model
{
    use HasFactory;

    protected $fillable = [
        'income_goal_id',
        'frequency_months',
        'period_start_date',
        'period_end_date',
        'target_amount',
        'actual_amount',
    ];

    protected $casts = [
        'frequency_months' => 'integer',
        'period_start_date' => 'date:Y-m-d',
        'period_end_date' => 'date:Y-m-d',
        'target_amount' => 'decimal:2',
        'actual_amount' => 'decimal:2',
    ];

    public function goal()
    {
        return $this->belongsTo(income_goal::class, 'income_goal_id');
    }
}
