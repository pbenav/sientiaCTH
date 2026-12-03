<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SyncAllowanceSettingsWithMtx;
use App\Jobs\SyncAllowanceWithMtx;
use App\Models\TravelAllowance;
use App\Models\TravelAllowanceAttachment;
use App\Models\User;
use App\Models\UserAllowanceSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Receptor S2S (MTX -> CTH) para sincronización bidireccional de Dietas y Desplazamientos.
 */
class S2SAllowanceSyncController extends Controller
{
    protected function authenticateUser(Request $request): array
    {
        $isValid = false;
        $user = auth('sanctum')->user();
        $receivedSecret = $request->header('X-S2S-Secret') ?: $request->bearerToken();

        if ($user) {
            $isValid = true;
        } elseif ($receivedSecret && str_contains($receivedSecret, '|')) {
            $token = \Laravel\Sanctum\PersonalAccessToken::findToken($receivedSecret);
            if ($token && $token->tokenable) {
                $user = $token->tokenable;
                $isValid = true;
            }
        }

        if (!$user) {
            $email = $request->input('email');
            $user = $email ? User::where('email', $email)->first() : null;
            if (!$user) {
                return [null, response()->json(['message' => 'User not found'], 404)];
            }
        }

        if (!$isValid) {
            $globalSecret = config('services.mtx.secret');
            $userSecret = $user->meta()->where('meta_key', 'mtx_s2s_secret')->value('meta_value');

            if (($globalSecret && $receivedSecret === $globalSecret) || ($userSecret && $receivedSecret === $userSecret)) {
                $isValid = true;
            }
        }

        if (!$isValid) {
            return [null, response()->json(['message' => 'Unauthorized'], 401)];
        }

        return [$user, null];
    }

    public function syncAllowance(Request $request)
    {
        [$user, $errorResponse] = $this->authenticateUser($request);
        if ($errorResponse) {
            return $errorResponse;
        }

        $action = $request->input('action', 'upsert');
        $uuid = $request->input('uuid') ?: $request->input('allowance.uuid');
        if (!$uuid) {
            return response()->json(['message' => 'Missing uuid'], 422);
        }

        SyncAllowanceWithMtx::$suppressOutbound = true;
        try {
            if ($action === 'delete') {
                $existing = TravelAllowance::where('uuid', $uuid)->first();
                if ($existing) {
                    $existing->delete();
                }
                return response()->json(['success' => true, 'action' => 'deleted']);
            }

            $payload = $request->input('allowance', []);
            if (empty($payload) || empty($payload['title'])) {
                return response()->json(['message' => 'Invalid allowance payload'], 422);
            }

            $allowance = DB::transaction(function () use ($user, $uuid, $payload) {
                $allowance = TravelAllowance::withTrashed()->where('uuid', $uuid)->first();
                if ($allowance && $allowance->trashed()) {
                    $allowance->restore();
                }

                if (!$allowance) {
                    $team = null;
                    if (!empty($payload['team_name'])) {
                        $team = $user->allTeams()->firstWhere('name', $payload['team_name']);
                    }
                    $team = $team ?? $user->currentTeam ?? $user->allTeams()->first();
                    if (!$team) {
                        throw new \RuntimeException('No target team available for user in CTH');
                    }

                    $allowance = new TravelAllowance();
                    $allowance->uuid = $uuid;
                    $allowance->team_id = $team->id;
                    $allowance->user_id = $user->id;
                    $allowance->created_by_id = $user->id;
                }

                $allowance->fill([
                    'title'                   => $payload['title'],
                    'description'             => $payload['description'] ?? null,
                    'destination'             => $payload['destination'] ?? null,
                    'travel_date'             => $payload['travel_date'] ?: now()->format('Y-m-d'),
                    'travel_end_date'         => $payload['travel_end_date'] ?? null,
                    'travel_schedule'         => $payload['travel_schedule'] ?? null,
                    'issue_date'              => $payload['issue_date'] ?? null,
                    'beneficiary_treatment'   => $payload['beneficiary_treatment'] ?? 'D.',
                    'beneficiary_name'        => $payload['beneficiary_name'] ?? null,
                    'beneficiary_role'        => $payload['beneficiary_role'] ?? null,
                    'authorizer_treatment'    => $payload['authorizer_treatment'] ?? null,
                    'authorizer_name'         => $payload['authorizer_name'] ?? null,
                    'authorizer_role'         => $payload['authorizer_role'] ?? null,
                    'entity_name'             => $payload['entity_name'] ?? null,
                    'municipality'            => $payload['municipality'] ?? null,
                    'left_signature_label'    => $payload['left_signature_label'] ?? null,
                    'right_signature_label'   => $payload['right_signature_label'] ?? null,
                    'distance_km'             => $payload['distance_km'] ?? 0,
                    'km_rate'                 => $payload['km_rate'] ?? 0.26,
                    'vehicle_plate'           => $payload['vehicle_plate'] ?? null,
                    'public_transport_amount' => $payload['public_transport_amount'] ?? 0,
                    'other_travel_amount'     => $payload['other_travel_amount'] ?? 0,
                    'has_allowance_right'     => (bool) ($payload['has_allowance_right'] ?? true),
                    'half_diet_days'          => $payload['half_diet_days'] ?? 0,
                    'half_diet_rate'          => $payload['half_diet_rate'] ?? 20.42,
                    'full_diet_days'          => $payload['full_diet_days'] ?? 0,
                    'full_diet_rate'          => $payload['full_diet_rate'] ?? 40.82,
                    'overnight_days'          => $payload['overnight_days'] ?? 0,
                    'overnight_rate'          => $payload['overnight_rate'] ?? 64.27,
                    'status'                  => in_array($payload['status'] ?? 'pending', TravelAllowance::STATUSES, true) ? $payload['status'] : 'pending',
                    'submitted_at'            => $payload['submitted_at'] ?? null,
                    'paid_at'                 => $payload['paid_at'] ?? null,
                    'external_source'         => 'mtx',
                    'synced_at'               => now(),
                ]);
                $allowance->save();

                if (isset($payload['attachments']) && is_array($payload['attachments'])) {
                    $incomingUuids = [];
                    foreach ($payload['attachments'] as $attData) {
                        $attUuid = $attData['uuid'] ?? null;
                        if (!$attUuid) continue;
                        $incomingUuids[] = $attUuid;

                        $existingAtt = TravelAllowanceAttachment::withTrashed()
                            ->where('travel_allowance_id', $allowance->id)
                            ->where('uuid', $attUuid)
                            ->first();

                        if ($existingAtt) {
                            if ($existingAtt->trashed()) $existingAtt->restore();
                            $cat = in_array($attData['category'] ?? 'attachment', ['receipt', 'accreditation', 'attachment'], true)
                                ? $attData['category']
                                : 'attachment';
                            $existingAtt->update([
                                'category'     => $cat,
                                'receipt_type' => $attData['receipt_type'] ?? null,
                                'amount'       => $attData['amount'] ?? null,
                                'label'        => $attData['label'] ?? null,
                            ]);
                            continue;
                        }

                        if (!empty($attData['content_base64'])) {
                            $binary = base64_decode($attData['content_base64'], true);
                            if ($binary === false) continue;

                            $ext = pathinfo($attData['file_name'] ?? 'file.bin', PATHINFO_EXTENSION);
                            $storedName = Str::uuid()->toString() . ($ext ? '.' . $ext : '');
                            $storedPath = "travel_allowances/{$allowance->id}/{$storedName}";
                            Storage::disk('local')->put($storedPath, $binary);

                            $cat = in_array($attData['category'] ?? 'attachment', ['receipt', 'accreditation', 'attachment'], true)
                                ? $attData['category']
                                : 'attachment';
                            TravelAllowanceAttachment::create([
                                'uuid'                => $attUuid,
                                'travel_allowance_id' => $allowance->id,
                                'uploaded_by_id'      => $user->id,
                                'category'            => $cat,
                                'receipt_type'        => $attData['receipt_type'] ?? null,
                                'amount'              => $attData['amount'] ?? null,
                                'file_name'           => $attData['file_name'] ?? $storedName,
                                'file_path'           => $storedPath,
                                'disk'                => 'local',
                                'mime_type'           => $attData['mime_type'] ?? 'application/octet-stream',
                                'file_size'           => strlen($binary),
                                'label'               => $attData['label'] ?? null,
                                'sha256'              => $attData['sha256'] ?? hash('sha256', $binary),
                            ]);
                        }
                    }

                    $allowance->attachments()
                        ->whereNotIn('uuid', $incomingUuids)
                        ->get()
                        ->each(function (TravelAllowanceAttachment $old) {
                            if (Storage::disk($old->disk)->exists($old->file_path)) {
                                Storage::disk($old->disk)->delete($old->file_path);
                            }
                            $old->delete();
                        });
                }

                return $allowance;
            });

            return response()->json(['success' => true, 'allowance_id' => $allowance->id, 'uuid' => $allowance->uuid]);
        } catch (\Throwable $e) {
            Log::error('CTH S2S syncAllowance error: ' . $e->getMessage());
            return response()->json(['message' => 'Sync error: ' . $e->getMessage()], 500);
        } finally {
            SyncAllowanceWithMtx::$suppressOutbound = false;
        }
    }

    public function syncSettings(Request $request)
    {
        [$user, $errorResponse] = $this->authenticateUser($request);
        if ($errorResponse) {
            return $errorResponse;
        }

        $settingsData = $request->input('settings', []);
        if (!is_array($settingsData)) {
            return response()->json(['message' => 'Invalid settings'], 422);
        }

        SyncAllowanceSettingsWithMtx::$suppressOutbound = true;
        try {
            $setting = UserAllowanceSetting::firstOrNew(['user_id' => $user->id]);
            $setting->fill(collect($settingsData)->only([
                'entity_name', 'municipality', 'default_origin_address', 'beneficiary_treatment', 'beneficiary_name_default',
                'beneficiary_role_default', 'authorizer_treatment', 'authorizer_name', 'authorizer_role',
                'left_signature_label', 'right_signature_label', 'default_vehicle_plate',
                'km_rate', 'half_diet_rate', 'full_diet_rate', 'overnight_rate',
            ])->toArray());

            if (!empty($settingsData['remove_logo']) && $setting->logo_path) {
                Storage::disk('public')->delete($setting->logo_path);
                $setting->logo_path = null;
            } elseif (!empty($settingsData['logo_base64'])) {
                $binary = base64_decode($settingsData['logo_base64'], true);
                if ($binary !== false) {
                    $ext = preg_replace('/[^a-zA-Z0-9]/', '', (string) ($settingsData['logo_ext'] ?? 'png')) ?: 'png';
                    $path = "allowance_logos/user_{$user->id}/logo.{$ext}";
                    Storage::disk('public')->put($path, $binary);
                    $setting->logo_path = $path;
                }
            }

            $setting->user_id = $user->id;
            $setting->save();

            return response()->json(['success' => true]);
        } finally {
            SyncAllowanceSettingsWithMtx::$suppressOutbound = false;
        }
    }
}
