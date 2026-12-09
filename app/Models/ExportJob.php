<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ExportJob extends Model
{
    public const STATUS_QUEUED     = 'queued';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_READY      = 'ready';
    public const STATUS_FAILED     = 'failed';

    protected $fillable = [
        'uuid',
        'user_id',
        'team_id',
        'type',
        'label',
        'fingerprint',
        'payload',
        'status',
        'disk',
        'file_path',
        'file_name',
        'mime_type',
        'file_size',
        'inline',
        'error_message',
        'started_at',
        'completed_at',
        'expires_at',
    ];

    protected $casts = [
        'payload'      => 'array',
        'file_size'    => 'integer',
        'inline'       => 'boolean',
        'started_at'   => 'datetime',
        'completed_at' => 'datetime',
        'expires_at'   => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (ExportJob $job) {
            if (empty($job->uuid)) {
                $job->uuid = (string) Str::uuid();
            }
            if (empty($job->disk)) {
                $job->disk = 'local';
            }
            if (empty($job->expires_at)) {
                $job->expires_at = now()->addHours(24);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function fileExists(): bool
    {
        return !empty($this->file_path) && Storage::disk($this->disk ?: 'local')->exists($this->file_path);
    }

    public function deleteStoredFile(): void
    {
        if (!empty($this->file_path)) {
            Storage::disk($this->disk ?: 'local')->delete($this->file_path);
        }
    }

    public function toFrontendArray(bool $cached = false): array
    {
        $downloadUrl = $this->status === self::STATUS_READY && !$this->isExpired()
            ? route('exports.download', ['uuid' => $this->uuid]) . ($this->inline ? '?inline=1' : '')
            : null;

        return [
            'uuid'          => $this->uuid,
            'type'          => $this->type,
            'label'         => $this->label,
            'status'        => $this->status,
            'inline'        => (bool) $this->inline,
            'cached'        => $cached,
            'file_name'     => $this->file_name,
            'file_size'     => $this->file_size,
            'error_message' => $this->error_message,
            'download_url'  => $downloadUrl,
            'status_url'    => route('exports.status', ['uuid' => $this->uuid]),
            'delete_url'    => route('exports.destroy', ['uuid' => $this->uuid]),
            'created_at'    => $this->created_at?->toIso8601String(),
            'completed_at'  => $this->completed_at?->toIso8601String(),
            'expires_at'    => $this->expires_at?->toIso8601String(),
        ];
    }
}
