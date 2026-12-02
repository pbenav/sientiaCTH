<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonalDayBalance extends Model
{
    use HasFactory;

    protected $table = 'personal_day_balances';

    protected $fillable = [
        'user_id',
        'team_id',
        'year',
        'base_days',
        'seniority_days',
        'global_extra_days',
        'carryover_days',
        'carryover_used',
        'carryover_expired',
        'total_allocated',
        'days_used',
    ];

    protected $casts = [
        'year' => 'integer',
        'base_days' => 'integer',
        'seniority_days' => 'integer',
        'global_extra_days' => 'integer',
        'carryover_days' => 'integer',
        'carryover_used' => 'integer',
        'carryover_expired' => 'boolean',
        'total_allocated' => 'integer',
        'days_used' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Días anuales disponibles sin contar remanente
     */
    public function getAnnualRemainingAttribute(): int
    {
        return max(0, $this->total_allocated - $this->days_used);
    }

    /**
     * Días de remanente aún disponibles (solo si no han caducado)
     */
    public function getCarryoverRemainingAttribute(): int
    {
        if ($this->carryover_expired) {
            return 0;
        }
        return max(0, $this->carryover_days - $this->carryover_used);
    }

    /**
     * Total absoluto disponible hoy
     */
    public function getTotalAvailableAttribute(): int
    {
        return $this->annual_remaining + $this->carryover_remaining;
    }
}
