<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Http\Controllers;

use App\Jobs\ProcessAllowanceExportJob;
use App\Models\AllowanceRoute;
use App\Models\ExportJob;
use App\Models\TravelAllowance;
use App\Models\TravelAllowanceAttachment;
use App\Models\UserAllowanceSetting;
use App\Services\AllowancePdfComposer;
use App\Services\ExportGuardService;
use App\Services\RouteDistanceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TravelAllowanceController extends Controller
{
    protected function isTeamAdmin($user, $team): bool
    {
        if (!$user || !$team) return false;
        return (bool) ($user->is_admin
            || $user->ownsTeam($team)
            || $user->hasTeamRole($team, 'admin')
            || $user->hasTeamRole($team, 'administrador'));
    }

    protected function ensureAllowancesEnabled($user, $team): void
    {
        if (!$user || !$team || !$user->hasAllowancesEnabledForTeam($team)) {
            abort(403, 'El módulo de Dietas y Desplazamientos no está habilitado para tu cuenta en este equipo.');
        }
    }

    protected function authorizeView($user, TravelAllowance $allowance): void
    {
        $team = $user->currentTeam;
        $this->ensureAllowancesEnabled($user, $team);
        if (!$team || (int) $allowance->team_id !== (int) $team->id) {
            abort(403);
        }
        if (!$this->isTeamAdmin($user, $team) && (int) $allowance->user_id !== (int) $user->id && (int) $allowance->created_by_id !== (int) $user->id) {
            abort(403);
        }
    }

    protected function authorizeManage($user, TravelAllowance $allowance): void
    {
        $this->authorizeView($user, $allowance);
    }

    /**
     * Listado e informes de Dietas y Desplazamientos (con filtro desde/hasta, estado, usuario y KPIs).
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        $team = $user->currentTeam;
        if (!$team) {
            return redirect()->route('inicio');
        }
        $this->ensureAllowancesEnabled($user, $team);

        [$allowances, $filters, $kpis] = $this->buildFilteredQuery($request, $user, $team);
        $isAdmin = $this->isTeamAdmin($user, $team);
        $userSettings = UserAllowanceSetting::forUser($user);
        $members = $team->allUsers()->sortBy('name');

        return view('allowances.index', [
            'team'         => $team,
            'allowances'   => $allowances,
            'filters'      => $filters,
            'kpis'         => $kpis,
            'isAdmin'      => $isAdmin,
            'members'      => $members,
            'userSettings' => $userSettings,
        ]);
    }

    public function create()
    {
        $user = auth()->user();
        $team = $user->currentTeam;
        if (!$team) {
            return redirect()->route('inicio');
        }
        $this->ensureAllowancesEnabled($user, $team);

        $userSettings = UserAllowanceSetting::forUser($user);
        $isAdmin = $this->isTeamAdmin($user, $team);
        $members = $team->allUsers()->sortBy('name');

        return view('allowances.form', [
            'team'         => $team,
            'allowance'    => new TravelAllowance(),
            'userSettings' => $userSettings,
            'isAdmin'      => $isAdmin,
            'members'      => $members,
        ]);
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        $team = $user->currentTeam;
        if (!$team) abort(403);
        $this->ensureAllowancesEnabled($user, $team);

        $validated = $this->validateAllowance($request);
        $isAdmin = $this->isTeamAdmin($user, $team);
        $targetUserId = ($isAdmin && !empty($validated['user_id'])) ? (int) $validated['user_id'] : $user->id;

        $allowance = new TravelAllowance($validated);
        $allowance->team_id = $team->id;
        $allowance->user_id = $targetUserId;
        $allowance->created_by_id = $user->id;
        $allowance->has_allowance_right = $request->boolean('has_allowance_right', true);

        if ($allowance->status === 'submitted') {
            $allowance->submitted_at = now();
        } elseif ($allowance->status === 'paid') {
            $allowance->submitted_at = now();
            $allowance->paid_at = now();
        }

        $allowance->save();

        // Tickets iniciales
        if ($request->hasFile('receipt_files')) {
            $this->storeFiles(
                $allowance,
                $request->file('receipt_files'),
                'receipt',
                $request->input('receipt_type'),
                $request->filled('receipt_amount') ? (float) $request->input('receipt_amount') : null,
                $request->input('receipt_label')
            );
        }

        // Documentos acreditativos iniciales (acta, certificado, título...)
        if ($request->hasFile('accreditation_files')) {
            $this->storeFiles(
                $allowance,
                $request->file('accreditation_files'),
                'accreditation',
                $request->input('accreditation_type'),
                null,
                $request->input('accreditation_label')
            );
        }

        // Adjuntos generales iniciales
        if ($request->hasFile('attachment_files')) {
            $this->storeFiles($allowance, $request->file('attachment_files'), 'attachment');
        }

        if (class_exists(\App\Jobs\SyncAllowanceWithMtx::class)) {
            \App\Jobs\SyncAllowanceWithMtx::dispatch($allowance->id);
        }

        return redirect()->route('allowances.show', $allowance)
            ->with('success', 'Dieta creada correctamente.');
    }

    public function show(TravelAllowance $allowance)
    {
        $user = auth()->user();
        $this->authorizeView($user, $allowance);

        $allowance->load(['user', 'creator', 'attachments']);
        $receipts = $allowance->attachments->where('category', 'receipt')->sortByDesc('created_at')->values();
        $accreditations = $allowance->attachments->where('category', 'accreditation')->sortByDesc('created_at')->values();
        $generalAttachments = $allowance->attachments->filter(fn($a) => !in_array($a->category ?? 'attachment', ['receipt', 'accreditation'], true))->sortByDesc('created_at')->values();

        return view('allowances.show', [
            'allowance'          => $allowance,
            'receipts'           => $receipts,
            'accreditations'     => $accreditations,
            'generalAttachments' => $generalAttachments,
        ]);
    }

    public function edit(TravelAllowance $allowance)
    {
        $user = auth()->user();
        $this->authorizeManage($user, $allowance);

        $team = $user->currentTeam;
        $userSettings = UserAllowanceSetting::forUser($allowance->user ?? $user);
        $isAdmin = $this->isTeamAdmin($user, $team);
        $members = $team->allUsers()->sortBy('name');

        return view('allowances.form', [
            'team'         => $team,
            'allowance'    => $allowance,
            'userSettings' => $userSettings,
            'isAdmin'      => $isAdmin,
            'members'      => $members,
        ]);
    }

    public function update(Request $request, TravelAllowance $allowance)
    {
        $user = auth()->user();
        $this->authorizeManage($user, $allowance);

        $validated = $this->validateAllowance($request);
        $isAdmin = $this->isTeamAdmin($user, $user->currentTeam);
        if (!$isAdmin) {
            unset($validated['user_id']);
        }

        $allowance->fill($validated);
        $allowance->has_allowance_right = $request->boolean('has_allowance_right', true);

        if ($allowance->status === 'submitted' && !$allowance->submitted_at) {
            $allowance->submitted_at = now();
        } elseif ($allowance->status === 'paid') {
            if (!$allowance->submitted_at) $allowance->submitted_at = now();
            if (!$allowance->paid_at) $allowance->paid_at = now();
        } elseif ($allowance->status === 'pending') {
            $allowance->submitted_at = null;
            $allowance->paid_at = null;
        }

        $allowance->save();

        if (class_exists(\App\Jobs\SyncAllowanceWithMtx::class)) {
            \App\Jobs\SyncAllowanceWithMtx::dispatch($allowance->id);
        }

        return redirect()->route('allowances.show', $allowance)
            ->with('success', 'Dieta actualizada correctamente.');
    }

    public function destroy(TravelAllowance $allowance)
    {
        $user = auth()->user();
        $this->authorizeManage($user, $allowance);

        $uuid = $allowance->uuid;
        $userEmail = $allowance->user?->email ?? $user->email;
        $allowance->delete();

        if (class_exists(\App\Jobs\SyncAllowanceWithMtx::class)) {
            \App\Jobs\SyncAllowanceWithMtx::dispatch(null, 'delete', $uuid, $userEmail);
        }

        return redirect()->route('allowances.index')
            ->with('success', 'Dieta eliminada correctamente.');
    }

    public function updateStatus(Request $request, TravelAllowance $allowance)
    {
        $user = auth()->user();
        $this->authorizeManage($user, $allowance);

        $validated = $request->validate([
            'status' => 'required|in:pending,submitted,paid,cancelled',
        ]);

        $newStatus = $validated['status'];
        $allowance->status = $newStatus;

        if ($newStatus === 'submitted' && !$allowance->submitted_at) {
            $allowance->submitted_at = now();
        } elseif ($newStatus === 'paid') {
            if (!$allowance->submitted_at) $allowance->submitted_at = now();
            if (!$allowance->paid_at) $allowance->paid_at = now();
        } elseif ($newStatus === 'pending') {
            $allowance->submitted_at = null;
            $allowance->paid_at = null;
        }

        $allowance->save();

        if (class_exists(\App\Jobs\SyncAllowanceWithMtx::class)) {
            \App\Jobs\SyncAllowanceWithMtx::dispatch($allowance->id);
        }

        return back()->with('success', 'Estado actualizado a "' . (TravelAllowance::STATUS_LABELS[$newStatus] ?? $newStatus) . '".');
    }

    /**
     * Subida diferenciada de tickets/justificantes o adjuntos generales en el mismo almacenamiento.
     */
    public function uploadAttachment(Request $request, TravelAllowance $allowance)
    {
        $user = auth()->user();
        $this->authorizeManage($user, $allowance);

        $validated = $request->validate([
            'files'        => 'required|array',
            'files.*'      => 'file|max:20480',
            'category'     => 'nullable|in:attachment,receipt,accreditation',
            'receipt_type' => 'nullable|string|max:64',
            'amount'       => 'nullable|numeric|min:0|max:999999.99',
            'label'        => 'nullable|string|max:255',
        ]);

        $category = $validated['category'] ?? 'attachment';
        $this->storeFiles(
            $allowance,
            $request->file('files'),
            $category,
            $validated['receipt_type'] ?? null,
            isset($validated['amount']) && $validated['amount'] !== '' ? (float) $validated['amount'] : null,
            $validated['label'] ?? null
        );
        $allowance->touch();

        if (class_exists(\App\Jobs\SyncAllowanceWithMtx::class)) {
            \App\Jobs\SyncAllowanceWithMtx::dispatch($allowance->id);
        }

        $msg = match ($category) {
            'receipt'       => 'Ticket / justificante de gasto subido correctamente.',
            'accreditation' => 'Documento acreditativo subido correctamente.',
            default         => 'Archivo adjunto subido correctamente.',
        };

        return back()->with('success', $msg);
    }

    public function downloadAttachment(TravelAllowance $allowance, TravelAllowanceAttachment $attachment)
    {
        $this->authorizeView(auth()->user(), $allowance);
        if ((int) $attachment->travel_allowance_id !== (int) $allowance->id) abort(404);
        if (!Storage::disk($attachment->disk)->exists($attachment->file_path)) abort(404);

        return Storage::disk($attachment->disk)->download($attachment->file_path, $attachment->file_name);
    }

    public function viewAttachment(TravelAllowance $allowance, TravelAllowanceAttachment $attachment)
    {
        $this->authorizeView(auth()->user(), $allowance);
        if ((int) $attachment->travel_allowance_id !== (int) $allowance->id) abort(404);
        if (!Storage::disk($attachment->disk)->exists($attachment->file_path)) abort(404);

        return Storage::disk($attachment->disk)->response($attachment->file_path);
    }

    public function deleteAttachment(TravelAllowance $allowance, TravelAllowanceAttachment $attachment)
    {
        $this->authorizeManage(auth()->user(), $allowance);
        if ((int) $attachment->travel_allowance_id !== (int) $allowance->id) abort(404);

        if (Storage::disk($attachment->disk)->exists($attachment->file_path)) {
            Storage::disk($attachment->disk)->delete($attachment->file_path);
        }
        $attachment->delete();
        $allowance->touch();

        if (class_exists(\App\Jobs\SyncAllowanceWithMtx::class)) {
            \App\Jobs\SyncAllowanceWithMtx::dispatch($allowance->id);
        }

        return back()->with('success', 'Archivo eliminado correctamente.');
    }

    /**
     * Genera el PDF oficial "JUSTIFICACIÓN DE DIETAS" clonado (con semáforo de concurrencia).
     */
    public function pdf(Request $request, TravelAllowance $allowance, AllowancePdfComposer $pdfComposer, ExportGuardService $exportGuard)
    {
        $this->authorizeView(auth()->user(), $allowance);

        return $exportGuard->runWithSyncSlot(function () use ($request, $allowance, $pdfComposer) {
            $owner = $allowance->user ?? auth()->user();
            $userSettings = UserAllowanceSetting::forUser($owner);

            $pdfBytes = Pdf::loadView('pdf.allowance-justification', [
                'allowance'   => $allowance,
                'logoDataUri' => $userSettings->logo_data_uri,
                'owner'       => $owner,
            ])->setPaper('a4', 'portrait')->output();

            $includeTickets = $request->boolean('include_tickets', false);
            $includeAccreditations = $request->boolean('include_accreditations', false);
            $includeAttachments = $request->boolean('include_attachments', false);

            if ($includeTickets || $includeAccreditations || $includeAttachments) {
                $allowance->loadMissing('attachments');
                $annexItems = AllowancePdfComposer::collectFromAllowances(
                    collect([$allowance]),
                    $includeTickets,
                    $includeAccreditations,
                    $includeAttachments
                );
                if (!empty($annexItems)) {
                    $pdfBytes = $pdfComposer->appendAttachments($pdfBytes, $annexItems);
                }
            }

            $filename = 'justificacion-dieta-' . Str::slug($allowance->title) . '-' . ($allowance->travel_date?->format('Y-m-d') ?? date('Y-m-d')) . '.pdf';
            $disposition = $request->boolean('inline') ? 'inline' : 'attachment';

            return response($pdfBytes, 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => $disposition . '; filename="' . $filename . '"',
            ]);
        });
    }

    /**
     * Encola (o devuelve desde caché) el informe consolidado en PDF entre fechas desde - hasta.
     */
    public function exportReportPdf(Request $request, ExportGuardService $exportGuard)
    {
        $user = auth()->user();
        $team = $user->currentTeam;
        if (!$team) abort(403);
        $this->ensureAllowancesEnabled($user, $team);

        $filters = [
            'from'    => $request->input('from', now()->startOfYear()->format('Y-m-d')),
            'to'      => $request->input('to', now()->endOfYear()->format('Y-m-d')),
            'status'  => (string) $request->input('status', ''),
            'user_id' => (string) $request->input('user_id', ''),
            'search'  => trim((string) $request->input('search', '')),
        ];

        $maxUpdated = TravelAllowance::where('team_id', $team->id)->max('updated_at');
        $fingerprint = $exportGuard->makeFingerprint([
            'v'           => 1,
            'type'        => 'allowance_report_pdf',
            'team_id'     => $team->id,
            'user_id'     => $user->id,
            'filters'     => $filters,
            'max_updated' => (string) $maxUpdated,
        ]);

        return $this->enqueueOrReturnCachedExport(
            $request,
            $exportGuard,
            $user,
            $team,
            'allowance_report_pdf',
            'Informe PDF (' . ($filters['from'] ?: 'inicio') . ' a ' . ($filters['to'] ?: 'hoy') . ')',
            $fingerprint,
            ['filters' => $filters],
            1,
            'pdf',
            false
        );
    }

    /**
     * Exporta informe consolidado en CSV compatible con Excel.
     */
    public function exportReportCsv(Request $request)
    {
        $user = auth()->user();
        $team = $user->currentTeam;
        if (!$team) abort(403);
        $this->ensureAllowancesEnabled($user, $team);

        [$allowances, $filters] = $this->buildFilteredQuery($request, $user, $team);
        $filename = 'informe-dietas-' . ($filters['from'] ?: 'inicio') . '-a-' . ($filters['to'] ?: date('Y-m-d')) . '.csv';

        return response()->streamDownload(function () use ($allowances) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Fecha viaje', 'Fecha fin', 'Asunto / Evento', 'Destino', 'Beneficiario', 'Entidad', 'Estado',
                'Km', 'Vehículo propio (€)', 'Transporte público (€)', 'Otros desplaz. (€)', 'Total A (€)',
                'Media dieta (€)', 'Dieta entera (€)', 'Pernoctar (€)', 'Total B (€)', 'TOTAL A+B (€)',
                'Nº Tickets', 'Nº Acreditativos', 'Fecha presentación', 'Fecha cobro',
            ], ';');

            foreach ($allowances as $a) {
                fputcsv($out, [
                    $a->travel_date?->format('d/m/Y') ?? '',
                    $a->travel_end_date?->format('d/m/Y') ?? '',
                    $a->title,
                    $a->destination ?? '',
                    trim(($a->beneficiary_treatment ?? '') . ' ' . ($a->beneficiary_name ?? '')),
                    $a->entity_name ?? '',
                    $a->status_label,
                    number_format((float) $a->distance_km, 2, ',', ''),
                    number_format((float) $a->own_vehicle_total, 2, ',', ''),
                    number_format((float) $a->public_transport_amount, 2, ',', ''),
                    number_format((float) $a->other_travel_amount, 2, ',', ''),
                    number_format((float) $a->total_a, 2, ',', ''),
                    number_format((float) $a->half_diet_total, 2, ',', ''),
                    number_format((float) $a->full_diet_total, 2, ',', ''),
                    number_format((float) $a->overnight_total, 2, ',', ''),
                    number_format((float) $a->total_b, 2, ',', ''),
                    number_format((float) $a->total_amount, 2, ',', ''),
                    $a->receipts->count(),
                    $a->accreditations->count(),
                    $a->submitted_at?->format('d/m/Y') ?? '',
                    $a->paid_at?->format('d/m/Y') ?? '',
                ], ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Guarda la configuración personal de entidad, escudo y tarifas del usuario en CTH.
     */
    public function updateSettings(Request $request)
    {
        $this->ensureAllowancesEnabled(auth()->user(), auth()->user()?->currentTeam);
        $validated = $request->validate([
            'entity_name'              => 'nullable|string|max:255',
            'municipality'             => 'nullable|string|max:255',
            'default_origin_address'   => 'nullable|string|max:255',
            'logo'                     => 'nullable|image|max:4096',
            'remove_logo'              => 'nullable|boolean',
            'beneficiary_treatment'    => 'nullable|string|max:32',
            'beneficiary_name_default' => 'nullable|string|max:255',
            'beneficiary_role_default' => 'nullable|string|max:255',
            'authorizer_treatment'     => 'nullable|string|max:32',
            'authorizer_name'          => 'nullable|string|max:255',
            'authorizer_role'          => 'nullable|string|max:255',
            'left_signature_label'     => 'nullable|string|max:255',
            'right_signature_label'    => 'nullable|string|max:255',
            'default_vehicle_plate'    => 'nullable|string|max:32',
            'km_rate'                  => 'required|numeric|min:0|max:99',
            'half_diet_rate'           => 'required|numeric|min:0|max:9999',
            'full_diet_rate'           => 'required|numeric|min:0|max:9999',
            'overnight_rate'           => 'required|numeric|min:0|max:9999',
        ]);

        $user = auth()->user();
        $setting = UserAllowanceSetting::firstOrNew(['user_id' => $user->id]);

        if ($request->boolean('remove_logo') && $setting->logo_path) {
            Storage::disk('public')->delete($setting->logo_path);
            $setting->logo_path = null;
        }

        if ($request->hasFile('logo')) {
            if ($setting->logo_path) {
                Storage::disk('public')->delete($setting->logo_path);
            }
            $setting->logo_path = $request->file('logo')->store("allowance_logos/user_{$user->id}", 'public');
        }

        $setting->fill(collect($validated)->except(['logo', 'remove_logo'])->toArray());
        $setting->user_id = $user->id;
        $setting->save();

        if (class_exists(\App\Jobs\SyncAllowanceSettingsWithMtx::class)) {
            \App\Jobs\SyncAllowanceSettingsWithMtx::dispatch($user->id);
        }

        return back()->with('success', 'Tu configuración personal de entidad, escudo y tarifas de dietas se ha guardado correctamente.');
    }

    /**
     * Calcula la distancia por carretera entre el origen habitual del usuario (o personalizado) y el destino.
     */
    public function calculateDistance(Request $request, RouteDistanceService $distanceService)
    {
        $user = auth()->user();
        if (!$user || !$user->currentTeam || !$user->hasAllowancesEnabledForTeam($user->currentTeam)) {
            return response()->json(['success' => false, 'message' => 'Módulo de Dietas no habilitado para tu cuenta en este equipo.'], 403);
        }

        $validated = $request->validate([
            'origin'        => 'nullable|string|max:255',
            'destination'   => 'required|string|max:255',
            'round_trip'    => 'nullable|boolean',
            'trips'         => 'nullable|integer|min:1|max:60',
            'force_refresh' => 'nullable|boolean',
        ]);

        $settings = UserAllowanceSetting::forUser($user);
        $origin = trim((string) ($validated['origin'] ?? ''));
        if ($origin === '') {
            $origin = trim((string) ($settings->default_origin_address ?: $settings->municipality ?: $settings->entity_name ?: ''));
        }

        if ($origin === '') {
            return response()->json([
                'success' => false,
                'message' => 'Indica una dirección de origen o configúrala en «Mi Entidad, Escudo y Tarifas».',
            ], 422);
        }

        try {
            $roundTrip = $request->has('round_trip') ? $request->boolean('round_trip') : true;
            $trips = (int) ($validated['trips'] ?? 1);
            $forceRefresh = $request->boolean('force_refresh', false);

            // 1. Reutilizar ruta ya guardada en BD local (0 peticiones externas)
            if (!$forceRefresh) {
                $saved = AllowanceRoute::findForUser($user->id, $origin, $validated['destination']);
                if ($saved) {
                    $saved->increment('times_used');
                    $saved->update(['last_used_at' => now()]);
                    return response()->json([
                        'success' => true,
                        'route'   => $saved->toRoutePayload($roundTrip, $trips),
                    ]);
                }
            }

            // 2. Calcular ruta por carretera y guardarla para futuras dietas
            $route = $distanceService->calculate(
                $origin,
                $validated['destination'],
                $roundTrip,
                $trips
            );

            $saved = AllowanceRoute::remember($user->id, $origin, $validated['destination'], $route);
            $route['from_database'] = false;
            $route['saved_to_database'] = true;
            $route['times_used'] = (int) $saved->times_used;

            return response()->json([
                'success' => true,
                'route'   => $route,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage() ?: 'No se pudo calcular la ruta.',
            ], 422);
        }
    }

    /**
     * Encola (o devuelve desde caché) un Dossier PDF con las dietas seleccionadas (portada + hojas oficiales + anexos).
     */
    public function batchPdf(Request $request, ExportGuardService $exportGuard)
    {
        $user = auth()->user();
        $team = $user->currentTeam;
        if (!$team) abort(403);
        $this->ensureAllowancesEnabled($user, $team);

        $validated = $request->validate([
            'ids'                    => 'required|array|min:1',
            'ids.*'                  => 'integer',
            'include_summary'        => 'nullable|boolean',
            'include_tickets'        => 'nullable|boolean',
            'include_accreditations' => 'nullable|boolean',
            'include_attachments'    => 'nullable|boolean',
            'inline'                 => 'nullable|boolean',
        ]);

        $isAdmin = $this->isTeamAdmin($user, $team);
        $query = TravelAllowance::where('team_id', $team->id)
            ->whereIn('id', $validated['ids']);

        if (!$isAdmin) {
            $query->where('user_id', $user->id);
        }

        $allowances = $query->get(['id', 'updated_at']);
        if ($allowances->isEmpty()) {
            $msg = 'No se seleccionaron dietas válidas para imprimir.';
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $validIds = $allowances->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all();
        $includeSummary = $request->has('include_summary')
            ? $request->boolean('include_summary')
            : (count($validIds) > 1);
        $includeTickets = $request->boolean('include_tickets', false);
        $includeAccreditations = $request->boolean('include_accreditations', false);
        $includeAttachments = $request->boolean('include_attachments', false);
        $inline = $request->boolean('inline', false);

        $maxUpdated = $allowances->max('updated_at');
        $attStats = TravelAllowanceAttachment::whereIn('travel_allowance_id', $validIds)
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(id), 0) as s, MAX(updated_at) as u')
            ->first();
        $fingerprint = $exportGuard->makeFingerprint([
            'v'                      => 2,
            'type'                   => 'allowance_batch_pdf',
            'team_id'                => $team->id,
            'ids'                    => $validIds,
            'include_summary'        => $includeSummary,
            'include_tickets'        => $includeTickets,
            'include_accreditations' => $includeAccreditations,
            'include_attachments'    => $includeAttachments,
            'max_updated'            => (string) $maxUpdated,
            'att_count'              => (int) ($attStats->c ?? 0),
            'att_sum'                => (int) ($attStats->s ?? 0),
            'att_updated'            => (string) ($attStats->u ?? ''),
        ]);

        $label = ($inline ? 'Vista previa PDF' : 'Dossier PDF') . ' (' . count($validIds) . ' dieta' . (count($validIds) > 1 ? 's' : '') . ')';

        return $this->enqueueOrReturnCachedExport(
            $request,
            $exportGuard,
            $user,
            $team,
            'allowance_batch_pdf',
            $label,
            $fingerprint,
            [
                'ids'                    => $validIds,
                'include_summary'        => $includeSummary,
                'include_tickets'        => $includeTickets,
                'include_accreditations' => $includeAccreditations,
                'include_attachments'    => $includeAttachments,
            ],
            count($validIds),
            'pdf',
            $inline
        );
    }

    /**
     * Exporta las dietas seleccionadas en CTH a CSV/Excel.
     */
    public function batchCsv(Request $request)
    {
        $user = auth()->user();
        $team = $user->currentTeam;
        if (!$team) abort(403);
        $this->ensureAllowancesEnabled($user, $team);

        $validated = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $isAdmin = $this->isTeamAdmin($user, $team);
        $query = TravelAllowance::with(['user', 'receipts', 'accreditations'])
            ->where('team_id', $team->id)
            ->whereIn('id', $validated['ids']);

        if (!$isAdmin) {
            $query->where('user_id', $user->id);
        }

        $allowances = $query->orderBy('travel_date')->orderBy('id')->get();
        $filename = 'dietas-seleccionadas-' . $allowances->count() . '-' . date('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($allowances) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Fecha viaje', 'Fecha fin', 'Asunto / Evento', 'Destino', 'Beneficiario', 'Entidad', 'Estado',
                'Km', 'Vehículo propio (€)', 'Transporte público (€)', 'Otros desplaz. (€)', 'Total A (€)',
                'Media dieta (€)', 'Dieta entera (€)', 'Pernoctar (€)', 'Total B (€)', 'TOTAL A+B (€)',
                'Nº Tickets', 'Nº Acreditativos', 'Fecha presentación', 'Fecha cobro',
            ], ';');

            foreach ($allowances as $a) {
                fputcsv($out, [
                    $a->travel_date?->format('d/m/Y') ?? '',
                    $a->travel_end_date?->format('d/m/Y') ?? '',
                    $a->title,
                    $a->destination ?? '',
                    trim(($a->beneficiary_treatment ?? '') . ' ' . ($a->beneficiary_name ?? '')),
                    $a->entity_name ?? '',
                    $a->status_label,
                    number_format((float) $a->distance_km, 2, ',', ''),
                    number_format((float) $a->own_vehicle_total, 2, ',', ''),
                    number_format((float) $a->public_transport_amount, 2, ',', ''),
                    number_format((float) $a->other_travel_amount, 2, ',', ''),
                    number_format((float) $a->total_a, 2, ',', ''),
                    number_format((float) $a->half_diet_total, 2, ',', ''),
                    number_format((float) $a->full_diet_total, 2, ',', ''),
                    number_format((float) $a->overnight_total, 2, ',', ''),
                    number_format((float) $a->total_b, 2, ',', ''),
                    number_format((float) $a->total_amount, 2, ',', ''),
                    $a->receipts->count(),
                    $a->accreditations->count(),
                    $a->submitted_at?->format('d/m/Y') ?? '',
                    $a->paid_at?->format('d/m/Y') ?? '',
                ], ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Encola (o devuelve desde caché) la exportación JSON v2 en lote (streaming a disco en cola `exports`).
     */
    public function batchJson(Request $request, ExportGuardService $exportGuard)
    {
        $user = auth()->user();
        $team = $user->currentTeam;
        if (!$team) abort(403);
        $this->ensureAllowancesEnabled($user, $team);

        $validated = $request->validate([
            'ids'                    => 'required|array|min:1',
            'ids.*'                  => 'integer',
            'include_tickets'        => 'nullable|boolean',
            'include_accreditations' => 'nullable|boolean',
        ]);

        $isAdmin = $this->isTeamAdmin($user, $team);
        $query = TravelAllowance::where('team_id', $team->id)
            ->whereIn('id', $validated['ids']);

        if (!$isAdmin) {
            $query->where('user_id', $user->id);
        }

        $allowances = $query->get(['id', 'updated_at']);
        if ($allowances->isEmpty()) {
            $msg = 'No se seleccionaron dietas válidas para exportar.';
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $validIds = $allowances->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all();
        $includeTickets = $request->has('include_tickets') ? $request->boolean('include_tickets') : true;
        $includeAccreditations = $request->has('include_accreditations') ? $request->boolean('include_accreditations') : true;

        $maxUpdated = $allowances->max('updated_at');
        $attCount = TravelAllowanceAttachment::whereIn('travel_allowance_id', $validIds)->count();
        $fingerprint = $exportGuard->makeFingerprint([
            'v'                      => 1,
            'type'                   => 'allowance_batch_json',
            'team_id'                => $team->id,
            'ids'                    => $validIds,
            'include_tickets'        => $includeTickets,
            'include_accreditations' => $includeAccreditations,
            'max_updated'            => (string) $maxUpdated,
            'att_count'              => $attCount,
        ]);

        $label = 'Exportación JSON (' . count($validIds) . ' dieta' . (count($validIds) > 1 ? 's' : '') . ')';

        return $this->enqueueOrReturnCachedExport(
            $request,
            $exportGuard,
            $user,
            $team,
            'allowance_batch_json',
            $label,
            $fingerprint,
            [
                'ids'                    => $validIds,
                'include_tickets'        => $includeTickets,
                'include_accreditations' => $includeAccreditations,
            ],
            count($validIds),
            'json',
            false
        );
    }

    /**
     * Centraliza caché por huella, rate limit, encolado en `exports` y respuesta síncrona/asíncrona.
     */
    protected function enqueueOrReturnCachedExport(
        Request $request,
        ExportGuardService $exportGuard,
        $user,
        $team,
        string $type,
        string $label,
        string $fingerprint,
        array $payload,
        int $itemCount,
        string $format,
        bool $inline
    ) {
        if ($cached = $exportGuard->findCachedReady($user->id, $team->id, $type, $fingerprint)) {
            if ((bool) $cached->inline !== $inline) {
                $cached->inline = $inline;
                $cached->saveQuietly();
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'ok'     => true,
                    'cached' => true,
                    'job'    => $cached->toFrontendArray(true),
                ]);
            }

            return redirect()->route('exports.download', ['uuid' => $cached->uuid, 'inline' => $inline ? 1 : 0]);
        }

        if ($guardError = $exportGuard->checkCanEnqueue($user->id, $itemCount, $format)) {
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $guardError], 429)
                : back()->with('error', $guardError);
        }

        $exportJob = ExportJob::create([
            'user_id'     => $user->id,
            'team_id'     => $team->id,
            'type'        => $type,
            'label'       => $label,
            'fingerprint' => $fingerprint,
            'payload'     => $payload,
            'status'      => ExportJob::STATUS_QUEUED,
            'inline'      => $inline,
            'expires_at'  => now()->addHours(24),
        ]);

        ProcessAllowanceExportJob::dispatch($exportJob->id)->onQueue('exports');
        $exportJob->refresh();

        if ($request->expectsJson()) {
            return response()->json([
                'ok'     => true,
                'cached' => false,
                'job'    => $exportJob->toFrontendArray(false),
            ]);
        }

        if ($exportJob->status === ExportJob::STATUS_READY) {
            return redirect()->route('exports.download', ['uuid' => $exportJob->uuid, 'inline' => $inline ? 1 : 0]);
        }

        if ($exportJob->status === ExportJob::STATUS_FAILED) {
            return back()->with('error', $exportJob->error_message ?: 'No se pudo generar la exportación.');
        }

        return back()->with('success', "⏳ {$label} encolada. Se descargará automáticamente en cuanto esté lista.");
    }

    /**
     * Actualiza el estado de múltiples dietas seleccionadas en bloque (y sincroniza con MTX).
     */
    public function batchStatus(Request $request)
    {
        $user = auth()->user();
        $team = $user->currentTeam;
        if (!$team) abort(403);
        $this->ensureAllowancesEnabled($user, $team);

        $validated = $request->validate([
            'ids'    => 'required|array|min:1',
            'ids.*'  => 'integer',
            'status' => 'required|in:pending,submitted,paid,cancelled',
        ]);

        $isAdmin = $this->isTeamAdmin($user, $team);
        $query = TravelAllowance::where('team_id', $team->id)->whereIn('id', $validated['ids']);
        if (!$isAdmin) {
            $query->where('user_id', $user->id);
        }

        $newStatus = $validated['status'];
        $allowances = $query->get();
        foreach ($allowances as $allowance) {
            $allowance->status = $newStatus;
            if ($newStatus === 'submitted' && !$allowance->submitted_at) {
                $allowance->submitted_at = now();
            } elseif ($newStatus === 'paid') {
                if (!$allowance->submitted_at) $allowance->submitted_at = now();
                if (!$allowance->paid_at) $allowance->paid_at = now();
            } elseif ($newStatus === 'pending') {
                $allowance->submitted_at = null;
                $allowance->paid_at = null;
            }
            $allowance->save();

            if (class_exists(\App\Jobs\SyncAllowanceWithMtx::class)) {
                \App\Jobs\SyncAllowanceWithMtx::dispatch($allowance->id);
            }
        }

        $label = TravelAllowance::STATUS_LABELS[$newStatus] ?? $newStatus;
        return back()->with('success', "Se actualizaron {$allowances->count()} dieta(s) al estado \"{$label}\".");
    }

    /**
     * Recalcula en bloque las tarifas, importes y datos de entidad/autorizante de las dietas seleccionadas
     * usando la configuración vigente de "Mi Entidad, Escudo y Tarifas".
     */
    public function batchRecalculate(Request $request)
    {
        $user = auth()->user();
        $team = $user->currentTeam;
        if (!$team) abort(403);
        $this->ensureAllowancesEnabled($user, $team);

        $validated = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $isAdmin = $this->isTeamAdmin($user, $team);
        $query = TravelAllowance::where('team_id', $team->id)
            ->whereIn('id', $validated['ids'])
            ->with('user');
        if (!$isAdmin) {
            $query->where('user_id', $user->id);
        }

        $allowances = $query->get();
        foreach ($allowances as $allowance) {
            $owner = $allowance->user ?? $user;
            $settings = UserAllowanceSetting::where('user_id', $owner->id)->first()
                ?? UserAllowanceSetting::forUser($user);

            $allowance->km_rate        = (float) $settings->km_rate;
            $allowance->half_diet_rate = (float) $settings->half_diet_rate;
            $allowance->full_diet_rate = (float) $settings->full_diet_rate;
            $allowance->overnight_rate = (float) $settings->overnight_rate;

            $allowance->entity_name           = $settings->entity_name ?? $allowance->entity_name;
            $allowance->municipality          = $settings->municipality ?? $allowance->municipality;
            $allowance->beneficiary_treatment = $settings->beneficiary_treatment ?: $allowance->beneficiary_treatment;
            if (!empty($settings->beneficiary_name_default)) {
                $allowance->beneficiary_name = $settings->beneficiary_name_default;
            }
            if (!empty($settings->beneficiary_role_default)) {
                $allowance->beneficiary_role = $settings->beneficiary_role_default;
            }
            $allowance->authorizer_treatment  = $settings->authorizer_treatment ?: $allowance->authorizer_treatment;
            $allowance->authorizer_name       = $settings->authorizer_name ?? $allowance->authorizer_name;
            $allowance->authorizer_role       = $settings->authorizer_role ?? $allowance->authorizer_role;
            $allowance->left_signature_label  = $settings->left_signature_label ?: $allowance->left_signature_label;
            $allowance->right_signature_label = $settings->right_signature_label ?: $allowance->right_signature_label;

            $allowance->save();

            if (class_exists(\App\Jobs\SyncAllowanceWithMtx::class)) {
                \App\Jobs\SyncAllowanceWithMtx::dispatch($allowance->id);
            }
        }

        return back()->with('success', "Se recalcularon {$allowances->count()} dieta(s) con las tarifas y datos de entidad actuales.");
    }

    /**
     * Sincronización manual inmediata (síncrona) de dietas existentes y configuración personal con sientiaMTX.
     * Si recibe ids[], sincroniza solo las seleccionadas; si no, sincroniza todas las dietas del usuario en su equipo actual.
     */
    public function syncWithMtx(Request $request)
    {
        $user = auth()->user();
        $team = $user->currentTeam;
        if (!$team) abort(403);
        $this->ensureAllowancesEnabled($user, $team);

        $userSecret = $user->meta()->where('meta_key', 'mtx_s2s_secret')->value('meta_value');
        $apiUrl = rtrim((string) config('services.mtx.url'), '/');
        $secret = $userSecret ?: config('services.mtx.secret');

        if (!$apiUrl || !$secret) {
            return back()->with('error', 'La integración S2S con sientiaMTX no está configurada para tu cuenta (falta URL o secreto S2S).');
        }

        @set_time_limit(180);

        $ids = collect($request->input('ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $isAdmin = $this->isTeamAdmin($user, $team);
        $query = TravelAllowance::where('team_id', $team->id);

        if (!empty($ids)) {
            $query->whereIn('id', $ids);
            if (!$isAdmin) {
                $query->where('user_id', $user->id);
            }
        } else {
            $query->where('user_id', $user->id);
        }

        $allowances = $query->orderBy('id')->get();

        $settingsSynced = false;
        if (class_exists(\App\Jobs\SyncAllowanceSettingsWithMtx::class)) {
            $settingsRes = (new \App\Jobs\SyncAllowanceSettingsWithMtx($user->id))->execute();
            $settingsSynced = !empty($settingsRes['ok']);
        }

        if ($allowances->isEmpty()) {
            if ($settingsSynced) {
                return back()->with('success', 'Configuración de entidad y tarifas sincronizada con MTX. No había dietas pendientes de sincronizar en este equipo.');
            }
            return back()->with('success', 'No se encontraron dietas para sincronizar con MTX en este equipo.');
        }

        $synced = 0;
        $skipped = 0;
        $failed = 0;
        $firstError = null;

        foreach ($allowances as $allowance) {
            $res = (new \App\Jobs\SyncAllowanceWithMtx($allowance->id))->execute();
            if (!empty($res['ok'])) {
                $synced++;
            } elseif (!empty($res['skipped'])) {
                $skipped++;
                $firstError = $firstError ?: ($res['error'] ?? null);
            } else {
                $failed++;
                $firstError = $firstError ?: ($res['error'] ?? null);
            }
        }

        if ($failed === 0 && $synced > 0) {
            $extra = $settingsSynced ? ' junto con tu configuración de entidad y tarifas' : '';
            $skipTxt = $skipped > 0 ? " ({$skipped} omitida(s))" : '';
            return back()->with('success', "✅ Sincronizadas {$synced} dieta(s) con MTX{$extra}.{$skipTxt}");
        }

        if ($synced > 0) {
            return back()->with('error', "Sincronización parcial con MTX: {$synced} enviada(s), {$failed} con error" . ($firstError ? " ({$firstError})" : '') . '.');
        }

        return back()->with('error', "No se pudo sincronizar ninguna dieta con MTX" . ($firstError ? ": {$firstError}" : '.'));
    }

    /**
     * Nivel 2 (Coordinador / Admin de equipo): autoriza o revoca el módulo de Dietas a un miembro concreto.
     */
    public function updateMemberPermission(Request $request, \App\Models\Team $team, \App\Models\User $member)
    {
        $user = auth()->user();
        if (!$this->isTeamAdmin($user, $team)) {
            abort(403);
        }
        if (!(bool) $team->allowances_enabled) {
            $msg = 'El administrador global debe activar primero el módulo de Dietas para este equipo.';
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $allow = $request->boolean('allow_allowances');
        \Illuminate\Support\Facades\DB::table('team_user')
            ->where('team_id', $team->id)
            ->where('user_id', $member->id)
            ->update(['allow_allowances' => $allow]);

        $msg = 'Permiso de Dietas y Desplazamientos actualizado para ' . $member->name . '.';
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'user_id' => (int) $member->id,
                'allow_allowances' => $allow,
                'message' => $msg,
            ]);
        }

        return back()->with('success', $msg);
    }

    /**
     * Nivel 2 (Coordinador / Admin de equipo): habilita o revoca Dietas en lote (todos o selección múltiple).
     */
    public function updateAllMembersPermission(Request $request, \App\Models\Team $team)
    {
        $user = auth()->user();
        if (!$this->isTeamAdmin($user, $team)) {
            abort(403);
        }
        if (!(bool) $team->allowances_enabled) {
            $msg = 'El administrador global debe activar primero el módulo de Dietas para este equipo.';
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        if ($request->input('mode') === 'sync' || $request->has('allowed_user_ids')) {
            $validated = $request->validate([
                'allowed_user_ids' => 'nullable|array',
                'allowed_user_ids.*' => 'integer',
            ]);

            $allowedIds = collect($validated['allowed_user_ids'] ?? [])
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            \Illuminate\Support\Facades\DB::transaction(function () use ($team, $allowedIds) {
                \Illuminate\Support\Facades\DB::table('team_user')
                    ->where('team_id', $team->id)
                    ->update(['allow_allowances' => false]);

                if (!empty($allowedIds)) {
                    \Illuminate\Support\Facades\DB::table('team_user')
                        ->where('team_id', $team->id)
                        ->whereIn('user_id', $allowedIds)
                        ->update(['allow_allowances' => true]);
                }
            });

            $actualAllowedIds = \Illuminate\Support\Facades\DB::table('team_user')
                ->where('team_id', $team->id)
                ->where('allow_allowances', true)
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            $count = count($actualAllowedIds);
            $msg = "Permisos de Dietas actualizados: {$count} miembro(s) con acceso activo.";

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'allowed_user_ids' => $actualAllowedIds,
                    'count' => $count,
                    'message' => $msg,
                ]);
            }

            return back()->with('success', $msg);
        }

        $allow = $request->boolean('allow');
        \Illuminate\Support\Facades\DB::table('team_user')
            ->where('team_id', $team->id)
            ->update(['allow_allowances' => $allow]);

        $actualAllowedIds = $allow
            ? \Illuminate\Support\Facades\DB::table('team_user')
                ->where('team_id', $team->id)
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all()
            : [];

        $msg = $allow
            ? 'Dietas habilitadas para todos los miembros del equipo.'
            : 'Dietas revocadas para todos los miembros del equipo.';

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'allowed_user_ids' => $actualAllowedIds,
                'count' => count($actualAllowedIds),
                'message' => $msg,
            ]);
        }

        return back()->with('success', $msg);
    }

    protected function storeFiles(TravelAllowance $allowance, array $files, string $category = 'attachment', ?string $receiptType = null, ?float $amount = null, ?string $label = null): void
    {
        foreach ($files as $file) {
            if (!$file) continue;
            $path = $file->store("travel_allowances/{$allowance->id}", 'local');
            $sha256 = @hash_file('sha256', $file->getRealPath()) ?: null;

            $normalizedCat = in_array($category, ['receipt', 'accreditation', 'attachment'], true)
                ? $category
                : 'attachment';

            TravelAllowanceAttachment::create([
                'travel_allowance_id' => $allowance->id,
                'uploaded_by_id'      => auth()->id(),
                'category'            => $normalizedCat,
                'receipt_type'        => in_array($normalizedCat, ['receipt', 'accreditation'], true) ? $receiptType : null,
                'amount'              => $normalizedCat === 'receipt' ? $amount : null,
                'file_name'           => $file->getClientOriginalName(),
                'file_path'           => $path,
                'disk'                => 'local',
                'mime_type'           => $file->getMimeType(),
                'file_size'           => $file->getSize(),
                'label'               => $label,
                'sha256'              => $sha256,
            ]);
        }
    }

    protected function validateAllowance(Request $request): array
    {
        return $request->validate([
            'user_id'                 => 'nullable|integer|exists:users,id',
            'title'                   => 'required|string|max:255',
            'description'             => 'nullable|string',
            'destination'             => 'nullable|string|max:255',
            'travel_date'             => 'required|date',
            'travel_end_date'         => 'nullable|date|after_or_equal:travel_date',
            'travel_schedule'         => 'nullable|string|max:255',
            'issue_date'              => 'nullable|date',
            'beneficiary_treatment'   => 'nullable|string|max:32',
            'beneficiary_name'        => 'nullable|string|max:255',
            'beneficiary_role'        => 'nullable|string|max:255',
            'authorizer_treatment'    => 'nullable|string|max:32',
            'authorizer_name'         => 'nullable|string|max:255',
            'authorizer_role'         => 'nullable|string|max:255',
            'entity_name'             => 'nullable|string|max:255',
            'municipality'            => 'nullable|string|max:255',
            'left_signature_label'    => 'nullable|string|max:255',
            'right_signature_label'   => 'nullable|string|max:255',
            'distance_km'             => 'nullable|numeric|min:0|max:999999',
            'km_rate'                 => 'nullable|numeric|min:0|max:99',
            'vehicle_plate'           => 'nullable|string|max:32',
            'public_transport_amount' => 'nullable|numeric|min:0|max:999999',
            'other_travel_amount'     => 'nullable|numeric|min:0|max:999999',
            'has_allowance_right'     => 'nullable|boolean',
            'half_diet_days'          => 'nullable|numeric|min:0|max:999',
            'half_diet_rate'          => 'nullable|numeric|min:0|max:9999',
            'full_diet_days'          => 'nullable|numeric|min:0|max:999',
            'full_diet_rate'          => 'nullable|numeric|min:0|max:9999',
            'overnight_days'          => 'nullable|numeric|min:0|max:999',
            'overnight_rate'          => 'nullable|numeric|min:0|max:9999',
            'status'                  => 'nullable|in:pending,submitted,paid,cancelled',
        ]);
    }

    protected function buildFilteredQuery(Request $request, $user, $team): array
    {
        $isAdmin = $this->isTeamAdmin($user, $team);

        $filters = [
            'from'    => $request->input('from', now()->startOfYear()->format('Y-m-d')),
            'to'      => $request->input('to', now()->endOfYear()->format('Y-m-d')),
            'status'  => $request->input('status', ''),
            'user_id' => $request->input('user_id', ''),
            'search'  => trim((string) $request->input('search', '')),
        ];

        $query = TravelAllowance::with(['user', 'receipts', 'accreditations', 'generalAttachments'])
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
            'total_amount'     => round((float) $allowances->sum('total_amount'), 2),
            'total_a'          => round((float) $allowances->sum('total_a'), 2),
            'total_b'          => round((float) $allowances->sum('total_b'), 2),
            'total_km'         => round((float) $allowances->sum('distance_km'), 2),
            'pending_count'    => $allowances->where('status', 'pending')->count(),
            'pending_amount'   => round((float) $allowances->where('status', 'pending')->sum('total_amount'), 2),
            'submitted_count'  => $allowances->where('status', 'submitted')->count(),
            'submitted_amount' => round((float) $allowances->where('status', 'submitted')->sum('total_amount'), 2),
            'paid_count'       => $allowances->where('status', 'paid')->count(),
            'paid_amount'      => round((float) $allowances->where('status', 'paid')->sum('total_amount'), 2),
        ];

        return [$allowances, $filters, $kpis];
    }
}
