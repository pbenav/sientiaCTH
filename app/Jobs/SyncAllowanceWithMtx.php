<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Jobs;

use App\Models\TravelAllowance;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SyncAllowanceWithMtx implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public static bool $suppressOutbound = false;

    public ?int $allowanceId;
    public string $action; // upsert | delete
    public ?string $uuid;
    public ?string $userEmail;

    public function __construct(?int $allowanceId, string $action = 'upsert', ?string $uuid = null, ?string $userEmail = null)
    {
        $this->allowanceId = $allowanceId;
        $this->action      = $action;
        $this->uuid        = $uuid;
        $this->userEmail   = $userEmail;
    }

    public function handle(): void
    {
        if (self::$suppressOutbound) {
            return;
        }

        $allowance = $this->allowanceId ? TravelAllowance::with(['user', 'attachments', 'team'])->find($this->allowanceId) : null;

        if ($this->action === 'upsert') {
            if (!$allowance) {
                return;
            }
            $user = $allowance->user;
            $uuid = $allowance->uuid;
        } else {
            $user = $this->userEmail ? User::where('email', $this->userEmail)->first() : null;
            $uuid = $this->uuid;
        }

        if (!$user || !$uuid) {
            return;
        }

        $userSecret = $user->meta()->where('meta_key', 'mtx_s2s_secret')->value('meta_value');
        $apiUrl = rtrim((string) config('services.mtx.url'), '/');
        $secret = $userSecret ?: config('services.mtx.secret');

        if (!$apiUrl || !$secret) {
            return;
        }

        $payload = [
            'origin' => 'cth',
            'action' => $this->action,
            'email'  => $user->email,
            'uuid'   => $uuid,
        ];

        if ($this->action === 'upsert' && $allowance) {
            $attachmentsPayload = [];
            foreach ($allowance->attachments as $att) {
                $item = [
                    'uuid'         => $att->uuid,
                    'category'     => $att->category ?: 'attachment',
                    'receipt_type' => $att->receipt_type,
                    'amount'       => $att->amount !== null ? (float) $att->amount : null,
                    'file_name'    => $att->file_name,
                    'mime_type'    => $att->mime_type,
                    'file_size'    => (int) $att->file_size,
                    'label'        => $att->label,
                    'sha256'       => $att->sha256,
                ];

                if ($att->file_size <= 5 * 1024 * 1024 && Storage::disk($att->disk)->exists($att->file_path)) {
                    $raw = Storage::disk($att->disk)->get($att->file_path);
                    $item['sha256'] = $item['sha256'] ?: hash('sha256', $raw);
                    $item['content_base64'] = base64_encode($raw);
                }

                $attachmentsPayload[] = $item;
            }

            $payload['allowance'] = [
                'uuid'                    => $allowance->uuid,
                'team_name'               => $allowance->team?->name,
                'title'                   => $allowance->title,
                'description'             => $allowance->description,
                'destination'             => $allowance->destination,
                'travel_date'             => $allowance->travel_date?->format('Y-m-d'),
                'travel_end_date'         => $allowance->travel_end_date?->format('Y-m-d'),
                'travel_schedule'         => $allowance->travel_schedule,
                'issue_date'              => $allowance->issue_date?->format('Y-m-d'),
                'beneficiary_treatment'   => $allowance->beneficiary_treatment,
                'beneficiary_name'        => $allowance->beneficiary_name,
                'beneficiary_role'        => $allowance->beneficiary_role,
                'authorizer_treatment'    => $allowance->authorizer_treatment,
                'authorizer_name'         => $allowance->authorizer_name,
                'authorizer_role'         => $allowance->authorizer_role,
                'entity_name'             => $allowance->entity_name,
                'municipality'            => $allowance->municipality,
                'left_signature_label'    => $allowance->left_signature_label,
                'right_signature_label'   => $allowance->right_signature_label,
                'distance_km'             => (float) $allowance->distance_km,
                'km_rate'                 => (float) $allowance->km_rate,
                'vehicle_plate'           => $allowance->vehicle_plate,
                'public_transport_amount' => (float) $allowance->public_transport_amount,
                'other_travel_amount'     => (float) $allowance->other_travel_amount,
                'has_allowance_right'     => (bool) $allowance->has_allowance_right,
                'half_diet_days'          => (float) $allowance->half_diet_days,
                'half_diet_rate'          => (float) $allowance->half_diet_rate,
                'full_diet_days'          => (float) $allowance->full_diet_days,
                'full_diet_rate'          => (float) $allowance->full_diet_rate,
                'overnight_days'          => (float) $allowance->overnight_days,
                'overnight_rate'          => (float) $allowance->overnight_rate,
                'status'                  => $allowance->status ?: 'pending',
                'submitted_at'            => $allowance->submitted_at?->toIso8601String(),
                'paid_at'                 => $allowance->paid_at?->toIso8601String(),
                'attachments'             => $attachmentsPayload,
            ];
        }

        try {
            $response = Http::timeout(15)
                ->withHeaders(['X-S2S-Secret' => $secret])
                ->withToken($secret)
                ->acceptJson()
                ->post($apiUrl . '/api/s2s/sync-allowance', $payload);

            if ($response->successful() && $allowance) {
                $allowance->synced_at = now();
                $allowance->saveQuietly();
            } elseif (!$response->successful() && $response->status() !== 404) {
                Log::warning('SyncAllowanceWithMtx failed', [
                    'uuid'   => $uuid,
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('SyncAllowanceWithMtx exception: ' . $e->getMessage(), ['uuid' => $uuid]);
        }
    }
}
