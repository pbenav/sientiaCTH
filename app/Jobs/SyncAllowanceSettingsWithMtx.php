<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Jobs;

use App\Models\User;
use App\Models\UserAllowanceSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SyncAllowanceSettingsWithMtx implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public static bool $suppressOutbound = false;

    public int $userId;

    public function __construct(int $userId)
    {
        $this->userId = $userId;
    }

    public function handle(): void
    {
        $this->execute();
    }

    /**
     * @return array{ok: bool, skipped: bool, status: ?int, error: ?string}
     */
    public function execute(): array
    {
        if (self::$suppressOutbound) {
            return ['ok' => false, 'skipped' => true, 'status' => null, 'error' => 'Outbound suppressed'];
        }

        $user = User::find($this->userId);
        if (!$user) {
            return ['ok' => false, 'skipped' => true, 'status' => null, 'error' => 'Usuario no encontrado'];
        }

        $setting = UserAllowanceSetting::where('user_id', $user->id)->first();
        if (!$setting) {
            return ['ok' => false, 'skipped' => true, 'status' => null, 'error' => null];
        }

        $userSecret = $user->meta()->where('meta_key', 'mtx_s2s_secret')->value('meta_value');
        $apiUrl = rtrim((string) config('services.mtx.url'), '/');
        $secret = $userSecret ?: config('services.mtx.secret');
        if (!$apiUrl || !$secret) {
            return ['ok' => false, 'skipped' => true, 'status' => null, 'error' => 'Falta URL o secreto S2S de MTX'];
        }

        $data = $setting->only([
            'entity_name', 'municipality', 'default_origin_address', 'beneficiary_treatment', 'beneficiary_name_default',
            'beneficiary_role_default', 'authorizer_treatment', 'authorizer_name', 'authorizer_role',
            'left_signature_label', 'right_signature_label', 'default_vehicle_plate',
            'km_rate', 'half_diet_rate', 'full_diet_rate', 'overnight_rate',
        ]);

        if ($setting->logo_path && Storage::disk('public')->exists($setting->logo_path)) {
            $data['logo_base64'] = base64_encode(Storage::disk('public')->get($setting->logo_path));
            $data['logo_ext'] = pathinfo($setting->logo_path, PATHINFO_EXTENSION) ?: 'png';
        } else {
            $data['remove_logo'] = true;
        }

        try {
            $response = Http::timeout(15)
                ->withHeaders(['X-S2S-Secret' => $secret])
                ->withToken($secret)
                ->acceptJson()
                ->post($apiUrl . '/api/s2s/sync-allowance-settings', [
                    'origin'   => 'cth',
                    'email'    => $user->email,
                    'settings' => $data,
                ]);

            if ($response->successful()) {
                return ['ok' => true, 'skipped' => false, 'status' => $response->status(), 'error' => null];
            }
            return ['ok' => false, 'skipped' => false, 'status' => $response->status(), 'error' => 'HTTP ' . $response->status()];
        } catch (\Throwable $e) {
            Log::error('SyncAllowanceSettingsWithMtx exception: ' . $e->getMessage());
            return ['ok' => false, 'skipped' => false, 'status' => null, 'error' => $e->getMessage()];
        }
    }
}
