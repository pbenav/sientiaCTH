<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\User;
use App\Models\UserAllowanceSetting;
use App\Services\AnnualLeaveRequestService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AnnualLeaveDocumentController extends Controller
{
    public function downloadPdf(Request $request, AnnualLeaveRequestService $service)
    {
        [$targetUser, $team, $validated, $summary] = $this->resolveSummary($request, $service);

        $settings = UserAllowanceSetting::forUser($targetUser);
        $allowsPersonalDays = $team->allowsPersonalDays();
        $inline = $request->boolean('inline', true);

        $pdf = Pdf::loadView('pdf.annual-leave-request', [
            'targetUser'         => $targetUser,
            'team'               => $team,
            'settings'           => $settings,
            'summary'            => $summary,
            'typesFilter'        => $validated['types'] ?? 'all',
            'observations'       => $validated['observations'] ?? null,
            'allowsPersonalDays' => $allowsPersonalDays,
        ])->setPaper('a4', 'portrait');

        $fileName = sprintf(
            'solicitud-dias-%s-a-%s.pdf',
            $summary['from']->format('Ymd'),
            $summary['to']->format('Ymd')
        );

        return $inline ? $pdf->stream($fileName) : $pdf->download($fileName);
    }

    public function previewText(Request $request, AnnualLeaveRequestService $service)
    {
        [$targetUser, $team, $validated, $summary] = $this->resolveSummary($request, $service);

        $text = $service->formatInstanceText(
            $targetUser,
            $team,
            $summary,
            $validated['observations'] ?? null
        );

        return response()->json([
            'ok'     => true,
            'text'   => $text,
            'counts' => $summary['counts'],
        ]);
    }

    /**
     * @return array{0: User, 1: Team, 2: array, 3: array}
     */
    protected function resolveSummary(Request $request, AnnualLeaveRequestService $service): array
    {
        $validated = $request->validate([
            'from'         => 'required|date',
            'to'           => 'required|date|after_or_equal:from',
            'user_id'      => 'nullable|integer',
            'types'        => 'nullable|in:all,vacation,personal',
            'observations' => 'nullable|string|max:1000',
        ]);

        $currentUser = auth()->user();
        $team = $currentUser->currentTeam;
        if (!$team) {
            abort(403, 'No hay equipo activo.');
        }

        $targetUser = $currentUser;
        if (!empty($validated['user_id']) && (int) $validated['user_id'] !== (int) $currentUser->id) {
            $canManageUsers = $currentUser->is_admin || $currentUser->isTeamAdmin() || $currentUser->isInspector();
            if (!$canManageUsers) {
                abort(403, 'No tienes permiso para generar documentos de otro trabajador.');
            }
            $candidate = User::findOrFail((int) $validated['user_id']);
            if (!$team->hasUser($candidate)) {
                abort(403, 'El trabajador no pertenece al equipo actual.');
            }
            $targetUser = $candidate;
        }

        $typesFilter = $validated['types'] ?? 'all';
        if (!$team->allowsPersonalDays() && $typesFilter === 'all') {
            $typesFilter = 'vacation';
        }

        $summary = $service->collectLeaveDaysInRange(
            $targetUser,
            $team,
            Carbon::parse($validated['from']),
            Carbon::parse($validated['to']),
            $typesFilter
        );

        return [$targetUser, $team, $validated, $summary];
    }
}
