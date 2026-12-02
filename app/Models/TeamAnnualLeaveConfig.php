<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamAnnualLeaveConfig extends Model
{
    use HasFactory;

    protected $table = 'team_annual_leave_configs';

    protected $fillable = [
        'team_id',
        'year',
        'base_personal_days',
        'extra_calendar_days',
        'carryover_deadline_month',
        'carryover_deadline_day',
        'notes',
    ];

    protected $casts = [
        'year' => 'integer',
        'base_personal_days' => 'integer',
        'extra_calendar_days' => 'integer',
        'carryover_deadline_month' => 'integer',
        'carryover_deadline_day' => 'integer',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
