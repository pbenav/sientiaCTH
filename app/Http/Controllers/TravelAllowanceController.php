<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Http\Controllers;

use App\Models\AllowanceRoute;
use App\Models\TravelAllowance;
use App\Models\TravelAllowanceAttachment;
use App\Models\UserAllowanceSetting;
use App\Services\AllowancePdfComposer;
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

        if (class_exists(\App\Jobs\SyncAllowanceWithMtx::class)) {
            \App\Jobs\SyncAllowanceWithMtx::dispatch($allowance->id);
        }

        return back()->with('success', 'Archivo eliminado correctamente.');
    }

    /**
     * Genera el PDF oficial "JUSTIFICACIÓN DE DIETAS" clonado.
     */
    public function pdf(Request $request, TravelAllowance $allowance, AllowancePdfComposer $pdfComposer)
    {
        $this->authorizeView(auth()->user(), $allowance);
        $owner = $allowance->user ?? auth()->user();
        $userSettings = UserAllowanceSetting::forUser($owner);

        $pdfBytes = Pdf::loadView('pdf.allowance-justification', [
            'allowance'   => $allowance,
            'logoDataUri' => $userSettings->logo_data_uri,
            'owner'       => $owner,
        ])->setPaper('a4', 'portrait')->output();

        $includeTickets = $request->boolean('include_tickets', false);
        $includeAccreditations = $request->boolean('include_accreditations', false);

        if ($includeTickets || $includeAccreditations) {
            $allowance->loadMissing('attachments');
            $annexItems = $this->collectComposerAttachments(collect([$allowance]), $includeTickets, $includeAccreditations);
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
    }

    /**
     * Exporta informe consolidado en PDF entre fechas desde - hasta.
     */
    public function exportReportPdf(Request $request)
    {
        $user = auth()->user();
        $team = $user->currentTeam;
        if (!$team) abort(403);
        $this->ensureAllowancesEnabled($user, $team);

        [$allowances, $filters, $kpis] = $this->buildFilteredQuery($request, $user, $team);
        $userSettings = UserAllowanceSetting::forUser($user);

        $pdf = Pdf::loadView('pdf.allowance-report', [
            'team'        => $team,
            'allowances'  => $allowances,
            'filters'     => $filters,
            'kpis'        => $kpis,
            'logoDataUri' => $userSettings->logo_data_uri,
            'entityName'  => $userSettings->entity_name ?: $team->name,
            'generatedBy' => $user,
        ])->setPaper('a4', 'landscape');

        $filename = 'informe-dietas-' . ($filters['from'] ?: 'inicio') . '-a-' . ($filters['to'] ?: date('Y-m-d')) . '.pdf';
        return $pdf->download($filename);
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
     * Genera un único Dossier PDF con las dietas seleccionadas (portada resumen + 1 hoja oficial por dieta + anexo opcional de tickets).
     */
    public function batchPdf(Request $request, AllowancePdfComposer $pdfComposer)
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
            'inline'                 => 'nullable|boolean',
        ]);

        $isAdmin = $this->isTeamAdmin($user, $team);
        $query = TravelAllowance::with(['user', 'attachments'])
            ->where('team_id', $team->id)
            ->whereIn('id', $validated['ids']);

        if (!$isAdmin) {
            $query->where('user_id', $user->id);
        }

        $allowances = $query->orderBy('travel_date')->orderBy('id')->get();
        if ($allowances->isEmpty()) {
            return back()->with('error', 'No se seleccionaron dietas válidas para imprimir.');
        }

        $includeSummary = $request->has('include_summary')
            ? $request->boolean('include_summary')
            : ($allowances->count() > 1);
        $includeTickets = $request->boolean('include_tickets', false);
        $includeAccreditations = $request->boolean('include_accreditations', false);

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

        $filename = 'dossier-dietas-' . count($entries) . '-registros-' . date('Ymd-His') . '.pdf';
        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';

        return response($pdfBytes, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => $disposition . '; filename="' . $filename . '"',
        ]);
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
     * Exporta las dietas seleccionadas en CTH a JSON compatible con sientia_activity_v2 / batch_v2 (incluye adjuntos).
     */
    public function batchJson(Request $request)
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
        $query = TravelAllowance::with(['user', 'attachments'])
            ->where('team_id', $team->id)
            ->whereIn('id', $validated['ids']);

        if (!$isAdmin) {
            $query->where('user_id', $user->id);
        }

        $allowances = $query->orderBy('travel_date')->orderBy('id')->get();
        if ($allowances->isEmpty()) {
            return back()->with('error', 'No se seleccionaron dietas válidas para exportar.');
        }

        $includeTickets = $request->has('include_tickets') ? $request->boolean('include_tickets') : true;
        $includeAccreditations = $request->has('include_accreditations') ? $request->boolean('include_accreditations') : true;

        $exportedItems = [];
        $totalBytes = 0;
        $maxFileBytes = 10 * 1024 * 1024;
        $maxTotalBytes = 20 * 1024 * 1024;

        foreach ($allowances as $a) {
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
            $exportedItems[] = $item;
        }

        if (count($exportedItems) === 1) {
            $payload = $exportedItems[0];
            $filename = 'dieta-' . Str::slug($allowances->first()->title) . '-' . date('Ymd-His') . '.json';
        } else {
            $payload = [
                '$schema'     => 'https://sientia.com/schemas/activity-batch-v2.json',
                'version'     => 'sientia_activity_batch_v2',
                'exported_at' => now()->toIso8601String(),
                'team_name'   => $team->name,
                'count'       => count($exportedItems),
                'activities'  => $exportedItems,
            ];
            $filename = 'dietas-lote-' . count($exportedItems) . '-' . date('Ymd-His') . '.json';
        }

        return response()->streamDownload(function () use ($payload) {
            echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }, $filename, ['Content-Type' => 'application/json; charset=UTF-8']);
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
