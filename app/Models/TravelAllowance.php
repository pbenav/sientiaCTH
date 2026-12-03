<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class TravelAllowance extends Model
{
    use SoftDeletes;

    public const STATUSES = ['pending', 'submitted', 'paid', 'cancelled'];

    public const STATUS_LABELS = [
        'pending'   => 'Pendiente',
        'submitted' => 'Presentada',
        'paid'      => 'Cobrada',
        'cancelled' => 'Anulada',
    ];

    public const RECEIPT_TYPES = [
        'fuel'         => 'Combustible / Kilometraje',
        'toll'         => 'Peaje',
        'parking'      => 'Aparcamiento',
        'transport'    => 'Billete transporte público',
        'meal'         => 'Manutención / Comida',
        'lodging'      => 'Alojamiento / Hotel',
        'registration' => 'Inscripción / Congreso',
        'attendance'   => 'Justificante de asistencia',
        'other'        => 'Otro justificante',
    ];

    public const ACCREDITATION_TYPES = [
        'minutes'     => 'Acta de reunión / sesión',
        'certificate' => 'Certificado de asistencia',
        'diploma'     => 'Título / Diploma (congreso, curso)',
        'summons'     => 'Convocatoria / Orden del día',
        'resolution'  => 'Resolución / Comisión de servicio',
        'other_doc'   => 'Otro documento acreditativo',
    ];

    protected $fillable = [
        'uuid',
        'team_id',
        'user_id',
        'created_by_id',
        'title',
        'description',
        'destination',
        'travel_date',
        'travel_end_date',
        'travel_schedule',
        'issue_date',
        'beneficiary_treatment',
        'beneficiary_name',
        'beneficiary_role',
        'authorizer_treatment',
        'authorizer_name',
        'authorizer_role',
        'entity_name',
        'municipality',
        'left_signature_label',
        'right_signature_label',
        'distance_km',
        'km_rate',
        'vehicle_plate',
        'own_vehicle_total',
        'public_transport_amount',
        'other_travel_amount',
        'total_a',
        'has_allowance_right',
        'half_diet_days',
        'half_diet_rate',
        'half_diet_total',
        'full_diet_days',
        'full_diet_rate',
        'full_diet_total',
        'overnight_days',
        'overnight_rate',
        'overnight_total',
        'total_b',
        'total_amount',
        'status',
        'submitted_at',
        'paid_at',
        'external_source',
        'synced_at',
    ];

    protected $casts = [
        'travel_date'             => 'date',
        'travel_end_date'         => 'date',
        'issue_date'              => 'date',
        'submitted_at'            => 'datetime',
        'paid_at'                 => 'datetime',
        'synced_at'               => 'datetime',
        'has_allowance_right'     => 'boolean',
        'distance_km'             => 'decimal:2',
        'km_rate'                 => 'decimal:4',
        'own_vehicle_total'       => 'decimal:2',
        'public_transport_amount' => 'decimal:2',
        'other_travel_amount'     => 'decimal:2',
        'total_a'                 => 'decimal:2',
        'half_diet_days'          => 'decimal:2',
        'half_diet_rate'          => 'decimal:2',
        'half_diet_total'         => 'decimal:2',
        'full_diet_days'          => 'decimal:2',
        'full_diet_rate'          => 'decimal:2',
        'full_diet_total'         => 'decimal:2',
        'overnight_days'          => 'decimal:2',
        'overnight_rate'          => 'decimal:2',
        'overnight_total'         => 'decimal:2',
        'total_b'                 => 'decimal:2',
        'total_amount'            => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
            $model->recalculateTotals();
        });

        static::updating(function (self $model) {
            $model->recalculateTotals();
        });
    }

    public function recalculateTotals(): void
    {
        $distanceKm      = max(0, (float) ($this->distance_km ?? 0));
        $kmRate          = max(0, (float) ($this->km_rate ?? 0.26));
        $ownVehicleTotal = round($distanceKm * $kmRate, 2);
        $publicTransport = max(0, round((float) ($this->public_transport_amount ?? 0), 2));
        $otherTravel     = max(0, round((float) ($this->other_travel_amount ?? 0), 2));
        $totalA          = round($ownVehicleTotal + $publicTransport + $otherTravel, 2);

        $hasRight      = (bool) ($this->has_allowance_right ?? true);
        $halfDays      = $hasRight ? max(0, (float) ($this->half_diet_days ?? 0)) : 0.0;
        $fullDays      = $hasRight ? max(0, (float) ($this->full_diet_days ?? 0)) : 0.0;
        $overnightDays = $hasRight ? max(0, (float) ($this->overnight_days ?? 0)) : 0.0;

        $halfRate      = max(0, (float) ($this->half_diet_rate ?? 20.42));
        $fullRate      = max(0, (float) ($this->full_diet_rate ?? 40.82));
        $overnightRate = max(0, (float) ($this->overnight_rate ?? 64.27));

        $halfTotal      = round($halfDays * $halfRate, 2);
        $fullTotal      = round($fullDays * $fullRate, 2);
        $overnightTotal = round($overnightDays * $overnightRate, 2);
        $totalB         = round($halfTotal + $fullTotal + $overnightTotal, 2);

        $this->distance_km             = $distanceKm;
        $this->km_rate                 = $kmRate;
        $this->own_vehicle_total       = $ownVehicleTotal;
        $this->public_transport_amount = $publicTransport;
        $this->other_travel_amount     = $otherTravel;
        $this->total_a                 = $totalA;
        $this->half_diet_days          = $halfDays;
        $this->half_diet_rate          = $halfRate;
        $this->half_diet_total         = $halfTotal;
        $this->full_diet_days          = $fullDays;
        $this->full_diet_rate          = $fullRate;
        $this->full_diet_total         = $fullTotal;
        $this->overnight_days          = $overnightDays;
        $this->overnight_rate          = $overnightRate;
        $this->overnight_total         = $overnightTotal;
        $this->total_b                 = $totalB;
        $this->total_amount            = round($totalA + $totalB, 2);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TravelAllowanceAttachment::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(TravelAllowanceAttachment::class)->where('category', 'receipt');
    }

    public function accreditations(): HasMany
    {
        return $this->hasMany(TravelAllowanceAttachment::class)->where('category', 'accreditation');
    }

    public function generalAttachments(): HasMany
    {
        return $this->hasMany(TravelAllowanceAttachment::class)->where(function ($q) {
            $q->whereNull('category')->orWhere('category', 'attachment');
        });
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst((string) $this->status);
    }
}
