<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Jobs;

use App\Models\ExportJob;
use App\Models\Team;
use App\Models\TravelAllowance;
use App\Models\User;
use App\Models\UserAllowanceSetting;
use App\Services\AllowancePdfComposer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Procesa exportaciones pesadas de Dietas y Desplazamientos en la cola dedicada `exports`
 * para no bloquear workers web (PHP-FPM) ni saturar CPU/RAM.
 */
class ProcessAllowanceExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 180;

    public function __construct(public int $exportJobId)
    {
        $this->onQueue('exports');
    }

    public function handle(AllowancePdfComposer $pdfComposer): void
    {
        $exportJob = ExportJob::find($this->exportJobId);
        if (!$exportJob) {
            return;
        }

        $exportJob->update([
            'status'        => ExportJob::STATUS_PROCESSING,
            'started_at'    => now(),
            'error_message' => null,
        ]);

        try {
            @set_time_limit(180);

            $user = User::findOrFail($exportJob->user_id);
            $team = Team::findOrFail($exportJob->team_id);
            $payload = $exportJob->payload ?? [];

            $diskName = $exportJob->disk ?: 'local';
            $disk = Storage::disk($diskName);
            $disk->makeDirectory('exports');

            if ($exportJob->type === 'allowance_batch_pdf') {
                [$relativePath, $fileName, $mime] = $this->buildBatchPdf($exportJob, $user, $team, $payload, $pdfComposer, $disk);
            } elseif ($exportJob->type === 'allowance_report_pdf') {
                [$relativePath, $fileName, $mime] = $this->buildReportPdf($exportJob, $user, $team, $payload, $disk);
            } elseif ($exportJob->type === 'allowance_batch_json') {
                [$relativePath, $fileName, $mime] = $this->buildBatchJsonStreaming($exportJob, $user, $team, $payload, $disk);
            } else {
                throw new \RuntimeException('Tipo de exportación no soportado: ' . $exportJob->type);
            }

            $size = $disk->exists($relativePath) ? (int) $disk->size($relativePath) : 0;

            $exportJob->update([
                'status'       => ExportJob::STATUS_READY,
                'file_path'    => $relativePath,
                'file_name'    => $fileName,
                'mime_type'    => $mime,
                'file_size'    => $size,
                'completed_at' => now(),
                'expires_at'   => now()->addHours(24),
            ]);
        } catch (\Throwable $e) {
            Log::error('CTH ProcessAllowanceExportJob failed', [
                'export_job_id' => $exportJob->id,
                'type'          => $exportJob->type,
                'error'         => $e->getMessage(),
            ]);

            $exportJob->update([
                'status'        => ExportJob::STATUS_FAILED,
                'error_message' => mb_substr($e->getMessage() ?: 'Error al generar el fichero de exportación.', 0, 300),
                'completed_at'  => now(),
            ]);
        }
    }

    protected function isTeamAdmin(User $user, Team $team): bool
    {
        return (bool) ($user->is_admin
            || $user->ownsTeam($team)
            || $user->hasTeamRole($team, 'admin')
            || $user->hasTeamRole($team, 'administrador'));
    }

    protected function buildBatchPdf(ExportJob $exportJob, User $user, Team $team, array $payload, AllowancePdfComposer $pdfComposer, $disk): array
    {
        $ids = array_map('intval', $payload['ids'] ?? []);
        $isAdmin = $this->isTeamAdmin($user, $team);

        $query = TravelAllowance::with(['user', 'attachments'])
            ->where('team_id', $team->id)
            ->whereIn('id', $ids);

        if (!$isAdmin) {
            $query->where('user_id', $user->id);
        }

        $allowances = $query->orderBy('travel_date')->orderBy('id')->get();
        if ($allowances->isEmpty()) {
            throw new \RuntimeException('No se encontraron dietas válidas para generar el dossier.');
        }

        $includeSummary = array_key_exists('include_summary', $payload)
            ? (bool) $payload['include_summary']
            : ($allowances->count() > 1);
        $includeTickets = (bool) ($payload['include_tickets'] ?? false);
        $includeAccreditations = (bool) ($payload['include_accreditations'] ?? false);

        $entries = [];
        $logoCache = [];

        foreach ($allowances as $a) {
            $owner = $a->user ?? $user;
            $ownerKey = $owner ? $owner->id : 0;
            if (!array_key_exists($ownerKey, $logoCache)) {
                $logoCache[$ownerKey] = UserAllowanceSetting::forUser($owner)->logo_data_uri;
            }

            $entries[] = [
                'uuid'        => $a->uuid,
                'title'       => $a->title,
                'ownerName'   => $owner?->name ?? '',
                'logoDataUri' => $logoCache[$ownerKey],
                'data'        => [
                    'entity_name'             => $a->entity_name,
                    'municipality'            => $a->municipality,
                    'beneficiary_treatment'   => $a->beneficiary_treatment,
                    'beneficiary_name'        => $a->beneficiary_name,
                    'beneficiary_role'        => $a->beneficiary_role,
                    'authorizer_treatment'    => $a->authorizer_treatment,
                    'authorizer_name'         => $a->authorizer_name,
                    'authorizer_role'         => $a->authorizer_role,
                    'left_signature_label'    => $a->left_signature_label,
                    'right_signature_label'   => $a->right_signature_label,
                    'destination'             => $a->destination,
                    'travel_date'             => $a->travel_date?->format('Y-m-d'),
                    'travel_end_date'         => $a->travel_end_date?->format('Y-m-d'),
                    'travel_schedule'         => $a->travel_schedule,
                    'issue_date'              => $a->issue_date?->format('Y-m-d'),
                    'vehicle_plate'           => $a->vehicle_plate,
                    'distance_km'             => (float) $a->distance_km,
                    'km_rate'                 => (float) $a->km_rate,
                    'own_vehicle_total'       => (float) $a->own_vehicle_total,
                    'public_transport_amount' => (float) $a->public_transport_amount,
                    'other_travel_amount'     => (float) $a->other_travel_amount,
                    'total_a'                 => (float) $a->total_a,
                    'has_allowance_right'     => (bool) $a->has_allowance_right,
                    'half_diet_days'          => (float) $a->half_diet_days,
                    'half_diet_rate'          => (float) $a->half_diet_rate,
                    'half_diet_total'         => (float) $a->half_diet_total,
                    'full_diet_days'          => (float) $a->full_diet_days,
                    'full_diet_rate'          => (float) $a->full_diet_rate,
                    'full_diet_total'         => (float) $a->full_diet_total,
                    'overnight_days'          => (float) $a->overnight_days,
                    'overnight_rate'          => (float) $a->overnight_rate,
                    'overnight_total'         => (float) $a->overnight_total,
                    'total_b'                 => (float) $a->total_b,
                    'total_amount'            => (float) $a->total_amount,
                ],
            ];
        }

        $userSettings = UserAllowanceSetting::forUser($user);
        $pdfBytes = Pdf::loadView('pdf.allowance-batch', [
            'entries'            => $entries,
            'includeSummary'     => $includeSummary,
            'receiptAnnexes'     => [],
            'userSettings'       => $userSettings,
            'summaryLogoDataUri' => $userSettings->logo_data_uri,
            'teamName'           => $team->name,
            'generatedBy'        => $user,
        ])->setPaper('a4', 'portrait')->output();

        if ($includeTickets || $includeAccreditations) {
            $annexItems = $this->collectComposerAttachments($allowances, $includeTickets, $includeAccreditations);
            if (!empty($annexItems)) {
                $pdfBytes = $pdfComposer->appendAttachments($pdfBytes, $annexItems);
            }
        }

        $relativePath = 'exports/' . $exportJob->uuid . '.pdf';
        $disk->put($relativePath, $pdfBytes);
        unset($pdfBytes);

        $fileName = 'dossier-dietas-' . count($entries) . '-registros-' . date('Ymd-His') . '.pdf';
        return [$relativePath, $fileName, 'application/pdf'];
    }

    protected function buildReportPdf(ExportJob $exportJob, User $user, Team $team, array $payload, $disk): array
    {
        $filters = $payload['filters'] ?? [];
        $isAdmin = $this->isTeamAdmin($user, $team);

        $query = TravelAllowance::with(['user', 'receipts', 'accreditations'])
            ->where('team_id', $team->id);

        if (!$isAdmin) {
            $query->where('user_id', $user->id);
        } elseif (!empty($filters['user_id'])) {
            $query->where('user_id', (int) $filters['user_id']);
        }

        if (!empty($filters['from'])) {
            $query->whereDate('travel_date', '>=', $filters['from']);
        }
        if (!empty($filters['to'])) {
            $query->whereDate('travel_date', '<=', $filters['to']);
        }
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(function ($q) use ($s) {
                $q->where('title', 'like', "%{$s}%")
                  ->orWhere('destination', 'like', "%{$s}%")
                  ->orWhere('entity_name', 'like', "%{$s}%")
                  ->orWhere('beneficiary_name', 'like', "%{$s}%");
            });
        }

        $allowances = $query->orderByDesc('travel_date')->orderByDesc('id')->get();

        $kpis = [
            'count'            => $allowances->count(),
            'total_km'         => round((float) $allowances->sum('distance_km'), 2),
            'total_a'          => round((float) $allowances->sum('total_a'), 2),
            'total_b'          => round((float) $allowances->sum('total_b'), 2),
            'total_amount'     => round((float) $allowances->sum('total_amount'), 2),
            'pending_count'    => $allowances->where('status', 'pending')->count(),
            'pending_amount'   => round((float) $allowances->where('status', 'pending')->sum('total_amount'), 2),
            'submitted_count'  => $allowances->where('status', 'submitted')->count(),
            'submitted_amount' => round((float) $allowances->where('status', 'submitted')->sum('total_amount'), 2),
            'paid_count'       => $allowances->where('status', 'paid')->count(),
            'paid_amount'      => round((float) $allowances->where('status', 'paid')->sum('total_amount'), 2),
        ];

        $userSettings = UserAllowanceSetting::forUser($user);
        $pdfBytes = Pdf::loadView('pdf.allowance-report', [
            'team'        => $team,
            'allowances'  => $allowances,
            'filters'     => $filters,
            'kpis'        => $kpis,
            'logoDataUri' => $userSettings->logo_data_uri,
            'entityName'  => $userSettings->entity_name ?: $team->name,
            'generatedBy' => $user,
        ])->setPaper('a4', 'landscape')->output();

        $relativePath = 'exports/' . $exportJob->uuid . '.pdf';
        $disk->put($relativePath, $pdfBytes);
        unset($pdfBytes);

        $fileName = 'informe-dietas-' . ($filters['from'] ?? 'inicio') . '-a-' . ($filters['to'] ?? date('Y-m-d')) . '.pdf';
        return [$relativePath, $fileName, 'application/pdf'];
    }

    /**
     * Escribe el JSON de lote en streaming incremental a disco (1 dieta a la vez)
     * para evitar picos de RAM cuando se incluyen adjuntos en base64.
     */
    protected function buildBatchJsonStreaming(ExportJob $exportJob, User $user, Team $team, array $payload, $disk): array
    {
        $ids = array_map('intval', $payload['ids'] ?? []);
        $isAdmin = $this->isTeamAdmin($user, $team);

        $query = TravelAllowance::with(['user', 'attachments'])
            ->where('team_id', $team->id)
            ->whereIn('id', $ids);

        if (!$isAdmin) {
            $query->where('user_id', $user->id);
        }

        $allowances = $query->orderBy('travel_date')->orderBy('id')->get();
        if ($allowances->isEmpty()) {
            throw new \RuntimeException('No se seleccionaron dietas válidas para exportar.');
        }

        $includeTickets = array_key_exists('include_tickets', $payload) ? (bool) $payload['include_tickets'] : true;
        $includeAccreditations = array_key_exists('include_accreditations', $payload) ? (bool) $payload['include_accreditations'] : true;

        $relativePath = 'exports/' . $exportJob->uuid . '.json';
        $fullPath = $disk->path($relativePath);
        $fh = fopen($fullPath, 'wb');
        if (!$fh) {
            throw new \RuntimeException('No se pudo abrir el fichero temporal de exportación JSON.');
        }

        $totalBytes = 0;
        $maxFileBytes = 10 * 1024 * 1024;
        $maxTotalBytes = 20 * 1024 * 1024;

        try {
            $count = $allowances->count();
            if ($count === 1) {
                $item = $this->buildJsonItem($allowances->first(), $includeTickets, $includeAccreditations, $totalBytes, $maxFileBytes, $maxTotalBytes);
                fwrite($fh, json_encode($item, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                $fileName = 'dieta-' . Str::slug($allowances->first()->title) . '-' . date('Ymd-His') . '.json';
            } else {
                $header = "{\n"
                    . '  "$schema": "https://sientia.com/schemas/activity-batch-v2.json",' . "\n"
                    . '  "version": "sientia_activity_batch_v2",' . "\n"
                    . '  "exported_at": ' . json_encode(now()->toIso8601String()) . ",\n"
                    . '  "team_name": ' . json_encode($team->name, JSON_UNESCAPED_UNICODE) . ",\n"
                    . '  "count": ' . $count . ",\n"
                    . '  "activities": [' . "\n";
                fwrite($fh, $header);

                foreach ($allowances as $idx => $a) {
                    $item = $this->buildJsonItem($a, $includeTickets, $includeAccreditations, $totalBytes, $maxFileBytes, $maxTotalBytes);
                    $chunk = json_encode($item, JSON_UNESCAPED_UNICODE);
                    fwrite($fh, ($idx > 0 ? ",\n" : '') . '    ' . $chunk);
                    unset($item, $chunk);
                }

                fwrite($fh, "\n  ]\n}\n");
                $fileName = 'dietas-lote-' . $count . '-' . date('Ymd-His') . '.json';
            }
        } finally {
            fclose($fh);
        }

        return [$relativePath, $fileName, 'application/json; charset=UTF-8'];
    }

    protected function buildJsonItem(TravelAllowance $a, bool $includeTickets, bool $includeAccreditations, int &$totalBytes, int $maxFileBytes, int $maxTotalBytes): array
    {
        $sched = $a->travel_date ? $a->travel_date->copy()->setTime(9, 0) : null;
        $due = $a->travel_end_date ? $a->travel_end_date->copy()->setTime(18, 0) : null;
        if ($sched && preg_match_all('/\b(\d{1,2}):(\d{2})\b/', (string) ($a->travel_schedule ?? ''), $hm) && !empty($hm[0])) {
            $sched->setTime(min(23, (int) $hm[1][0]), min(59, (int) $hm[2][0]));
            if (count($hm[0]) >= 2) {
                $due = ($due ?? $sched->copy())->setTime(min(23, (int) $hm[1][1]), min(59, (int) $hm[2][1]));
            }
        }

        $atts = [];
        foreach ($a->attachments as $att) {
            $cat = $att->category ?: 'attachment';
            if ($cat === 'receipt' && !$includeTickets) continue;
            if ($cat === 'accreditation' && !$includeAccreditations) continue;

            $entry = [
                'uuid'         => $att->uuid,
                'file_name'    => $att->file_name,
                'mime_type'    => $att->mime_type,
                'file_size'    => (int) ($att->file_size ?? 0),
                'label'        => $att->label,
                'category'     => $cat,
                'receipt_type' => $att->receipt_type,
                'amount'       => $att->amount !== null ? (float) $att->amount : null,
                'sha256'       => $att->sha256,
                'disk'         => $att->disk,
            ];

            if ($att->file_path && Storage::disk($att->disk)->exists($att->file_path)) {
                $size = (int) Storage::disk($att->disk)->size($att->file_path);
                if ($size > 0 && $size <= $maxFileBytes && ($totalBytes + $size) <= $maxTotalBytes) {
                    $raw = Storage::disk($att->disk)->get($att->file_path);
                    $entry['content_base64'] = base64_encode($raw);
                    $entry['sha256'] = $entry['sha256'] ?: hash('sha256', $raw);
                    $totalBytes += $size;
                }
                $atts[] = $entry;
            }
        }

        $item = [
            '$schema'     => 'https://sientia.com/schemas/activity-v2.json',
            'version'     => 'sientia_activity_v2',
            'exported_at' => now()->toIso8601String(),
            'core'        => [
                'type'           => 'allowance',
                'title'          => $a->title,
                'description'    => $a->description,
                'priority'       => 'medium',
                'urgency'        => 'medium',
                'visibility'     => 'private',
                'is_template'    => false,
                'status'         => ['value' => $a->status ?: 'pending'],
                'due_date'       => $due?->toIso8601String(),
                'scheduled_date' => $sched?->toIso8601String(),
                'skills'         => [],
                'tags'           => [],
            ],
            'specs' => [
                'destination'             => $a->destination,
                'travel_date'             => $a->travel_date?->format('Y-m-d'),
                'travel_end_date'         => $a->travel_end_date?->format('Y-m-d'),
                'travel_schedule'         => $a->travel_schedule,
                'issue_date'              => $a->issue_date?->format('Y-m-d'),
                'beneficiary_treatment'   => $a->beneficiary_treatment,
                'beneficiary_name'        => $a->beneficiary_name,
                'beneficiary_role'        => $a->beneficiary_role,
                'authorizer_treatment'    => $a->authorizer_treatment,
                'authorizer_name'         => $a->authorizer_name,
                'authorizer_role'         => $a->authorizer_role,
                'entity_name'             => $a->entity_name,
                'municipality'            => $a->municipality,
                'left_signature_label'    => $a->left_signature_label,
                'right_signature_label'   => $a->right_signature_label,
                'distance_km'             => (float) $a->distance_km,
                'km_rate'                 => (float) $a->km_rate,
                'vehicle_plate'           => $a->vehicle_plate,
                'own_vehicle_total'       => (float) $a->own_vehicle_total,
                'public_transport_amount' => (float) $a->public_transport_amount,
                'other_travel_amount'     => (float) $a->other_travel_amount,
                'total_a'                 => (float) $a->total_a,
                'has_allowance_right'     => (bool) $a->has_allowance_right,
                'half_diet_days'          => (float) $a->half_diet_days,
                'half_diet_rate'          => (float) $a->half_diet_rate,
                'half_diet_total'         => (float) $a->half_diet_total,
                'full_diet_days'          => (float) $a->full_diet_days,
                'full_diet_rate'          => (float) $a->full_diet_rate,
                'full_diet_total'         => (float) $a->full_diet_total,
                'overnight_days'          => (float) $a->overnight_days,
                'overnight_rate'          => (float) $a->overnight_rate,
                'overnight_total'         => (float) $a->overnight_total,
                'total_b'                 => (float) $a->total_b,
                'total_amount'            => (float) $a->total_amount,
                'submitted_at'            => $a->submitted_at?->toIso8601String(),
                'paid_at'                 => $a->paid_at?->toIso8601String(),
            ],
        ];

        if (!empty($atts)) {
            $item['attachments'] = $atts;
        }

        return $item;
    }

    protected function collectComposerAttachments($allowances, bool $includeTickets, bool $includeAccreditations): array
    {
        $items = [];
        $receiptTypes = TravelAllowance::RECEIPT_TYPES;
        $accreditationTypes = TravelAllowance::ACCREDITATION_TYPES;

        foreach ($allowances as $a) {
            if ($includeTickets) {
                foreach ($a->attachments->where('category', 'receipt') as $att) {
                    $items[] = [
                        'section'         => 'receipt',
                        'allowance_title' => $a->title,
                        'label'           => $att->label ?: $att->file_name,
                        'type_label'      => $receiptTypes[$att->receipt_type] ?? 'Ticket / Justificante',
                        'amount'          => $att->amount !== null ? (float) $att->amount : null,
                        'is_image'        => $att->isImage(),
                        'is_pdf'          => $att->isPdf(),
                        'disk'            => $att->disk,
                        'file_path'       => $att->file_path,
                        'mime_type'       => $att->mime_type,
                    ];
                }
            }
            if ($includeAccreditations) {
                foreach ($a->attachments->where('category', 'accreditation') as $att) {
                    $items[] = [
                        'section'         => 'accreditation',
                        'allowance_title' => $a->title,
                        'label'           => $att->label ?: $att->file_name,
                        'type_label'      => $accreditationTypes[$att->receipt_type] ?? 'Documento acreditativo',
                        'amount'          => null,
                        'is_image'        => $att->isImage(),
                        'is_pdf'          => $att->isPdf(),
                        'disk'            => $att->disk,
                        'file_path'       => $att->file_path,
                        'mime_type'       => $att->mime_type,
                    ];
                }
            }
        }

        return $items;
    }
}
