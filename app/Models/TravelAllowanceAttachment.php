<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class TravelAllowanceAttachment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'travel_allowance_id',
        'uploaded_by_id',
        'category',
        'receipt_type',
        'amount',
        'file_name',
        'file_path',
        'disk',
        'mime_type',
        'file_size',
        'label',
        'sha256',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'amount'    => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function allowance(): BelongsTo
    {
        return $this->belongsTo(TravelAllowance::class, 'travel_allowance_id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_id');
    }

    public function isReceipt(): bool
    {
        return $this->category === 'receipt';
    }

    public function isAccreditation(): bool
    {
        return $this->category === 'accreditation';
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type ?? '', 'image/');
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf';
    }

    public function getFileSizeHumanAttribute(): string
    {
        $bytes = $this->file_size ?? 0;
        if ($bytes < 1024) return "{$bytes} B";
        if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
        return round($bytes / 1048576, 1) . ' MB';
    }
}
