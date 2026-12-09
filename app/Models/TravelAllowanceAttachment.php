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
        $mime = strtolower((string) ($this->mime_type ?? ''));
        if (str_starts_with($mime, 'image/')) {
            return true;
        }
        $ext = strtolower(pathinfo((string) ($this->file_name ?: $this->file_path), PATHINFO_EXTENSION));
        return in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'], true);
    }

    public function isPdf(): bool
    {
        $mime = strtolower((string) ($this->mime_type ?? ''));
        if (in_array($mime, ['application/pdf', 'application/x-pdf', 'application/acrobat', 'applications/vnd.pdf', 'text/pdf'], true)) {
            return true;
        }
        $ext = strtolower(pathinfo((string) ($this->file_name ?: $this->file_path), PATHINFO_EXTENSION));
        return $ext === 'pdf';
    }

    public function isOfficeDocument(): bool
    {
        $ext = strtolower(pathinfo((string) ($this->file_name ?: $this->file_path), PATHINFO_EXTENSION));
        if (in_array($ext, ['doc', 'docx', 'odt', 'rtf', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'odp', 'csv', 'txt'], true)) {
            return true;
        }
        $mime = strtolower((string) ($this->mime_type ?? ''));
        return str_contains($mime, 'officedocument')
            || str_contains($mime, 'opendocument')
            || str_contains($mime, 'msword')
            || str_contains($mime, 'ms-excel')
            || str_contains($mime, 'ms-powerpoint');
    }

    public function getFileSizeHumanAttribute(): string
    {
        $bytes = $this->file_size ?? 0;
        if ($bytes < 1024) return "{$bytes} B";
        if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
        return round($bytes / 1048576, 1) . ' MB';
    }
}
