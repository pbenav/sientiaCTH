<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class UserAllowanceSetting extends Model
{
    protected $fillable = [
        'user_id',
        'entity_name',
        'municipality',
        'default_origin_address',
        'logo_path',
        'beneficiary_treatment',
        'beneficiary_name_default',
        'beneficiary_role_default',
        'authorizer_treatment',
        'authorizer_name',
        'authorizer_role',
        'left_signature_label',
        'right_signature_label',
        'default_vehicle_plate',
        'km_rate',
        'half_diet_rate',
        'full_diet_rate',
        'overnight_rate',
    ];

    protected $casts = [
        'km_rate'        => 'decimal:4',
        'half_diet_rate' => 'decimal:2',
        'full_diet_rate' => 'decimal:2',
        'overnight_rate' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function forUser(?User $user): self
    {
        if ($user) {
            $existing = static::where('user_id', $user->id)->first();
            if ($existing) {
                return $existing;
            }
        }

        $fullName = $user ? trim($user->name . ' ' . ($user->family_name1 ?? '') . ' ' . ($user->family_name2 ?? '')) : '';

        return new self([
            'user_id'                  => $user?->id,
            'entity_name'              => '',
            'municipality'             => '',
            'default_origin_address'   => '',
            'logo_path'                => null,
            'beneficiary_treatment'    => 'D.',
            'beneficiary_name_default' => $fullName,
            'beneficiary_role_default' => 'Concejal/Funcionario/Personal municipal',
            'authorizer_treatment'     => 'D./Dña.',
            'authorizer_name'          => '',
            'authorizer_role'          => '',
            'left_signature_label'     => 'EL/LA RESPONSABLE',
            'right_signature_label'    => 'El CONCEJAL O FUNCIONARIO.',
            'default_vehicle_plate'    => null,
            'km_rate'                  => 0.26,
            'half_diet_rate'           => 20.42,
            'full_diet_rate'           => 40.82,
            'overnight_rate'           => 64.27,
        ]);
    }

    public function getLogoDataUriAttribute(): ?string
    {
        if (!$this->logo_path) {
            return null;
        }

        foreach (['public', 'local'] as $disk) {
            if (Storage::disk($disk)->exists($this->logo_path)) {
                $bytes = Storage::disk($disk)->get($this->logo_path);
                $mime = Storage::disk($disk)->mimeType($this->logo_path) ?: 'image/png';
                return $this->optimizeLogoDataUri($bytes, $mime);
            }
        }

        return null;
    }

    protected function optimizeLogoDataUri(string $bytes, string $mime): string
    {
        if (function_exists('imagecreatefromstring') && strlen($bytes) > 60000) {
            try {
                $img = @imagecreatefromstring($bytes);
                if ($img) {
                    $w = imagesx($img);
                    $h = imagesy($img);
                    $maxDim = 320;
                    if ($w > $maxDim || $h > $maxDim) {
                        $ratio = min($maxDim / max(1, $w), $maxDim / max(1, $h));
                        $newW = max(1, (int) round($w * $ratio));
                        $newH = max(1, (int) round($h * $ratio));
                        $resized = imagecreatetruecolor($newW, $newH);
                        imagealphablending($resized, false);
                        imagesavealpha($resized, true);
                        $transparent = imagecolorallocatealpha($resized, 255, 255, 255, 127);
                        imagefilledrectangle($resized, 0, 0, $newW, $newH, $transparent);
                        imagecopyresampled($resized, $img, 0, 0, 0, 0, $newW, $newH, $w, $h);
                        imagedestroy($img);
                        $img = $resized;
                    }
                    ob_start();
                    imagepng($img, null, 6);
                    $pngBytes = ob_get_clean();
                    imagedestroy($img);
                    if (is_string($pngBytes) && strlen($pngBytes) > 0 && strlen($pngBytes) < strlen($bytes)) {
                        return 'data:image/png;base64,' . base64_encode($pngBytes);
                    }
                }
            } catch (\Throwable) {
            }
        }

        return 'data:' . $mime . ';base64,' . base64_encode($bytes);
    }

    public function getLogoUrlAttribute(): ?string
    {
        if (!$this->logo_path) {
            return null;
        }
        if (Storage::disk('public')->exists($this->logo_path)) {
            return asset('storage/' . $this->logo_path);
        }
        return null;
    }
}
