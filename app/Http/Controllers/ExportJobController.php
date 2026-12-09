<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Http\Controllers;

use App\Models\ExportJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Gestión segura de descargas generadas en cola (`exports`):
 * - Polling de estado (`status`)
 * - Listado reciente del usuario (`recent`)
 * - Descarga autenticada desde almacenamiento privado (`download`)
 */
class ExportJobController extends Controller
{
    public function recent(Request $request)
    {
        $user = auth()->user();
        $teamId = $request->filled('team_id') ? (int) $request->input('team_id') : ($user->currentTeam?->id);

        $jobs = ExportJob::query()
            ->where('user_id', $user->id)
            ->when($teamId !== null, fn ($q) => $q->where('team_id', $teamId))
            ->where(function ($q) {
                $q->whereIn('status', [ExportJob::STATUS_QUEUED, ExportJob::STATUS_PROCESSING])
                  ->orWhere('created_at', '>=', now()->subHours(24));
            })
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(fn (ExportJob $job) => $job->toFrontendArray())
            ->values();

        return response()->json(['ok' => true, 'jobs' => $jobs]);
    }

    public function status(string $uuid)
    {
        $job = ExportJob::where('uuid', $uuid)->firstOrFail();
        $user = auth()->user();

        if ((int) $job->user_id !== (int) $user->id && !($user->is_admin ?? false)) {
            abort(403);
        }

        return response()->json([
            'ok'  => true,
            'job' => $job->toFrontendArray(),
        ]);
    }

    public function download(Request $request, string $uuid)
    {
        $job = ExportJob::where('uuid', $uuid)->firstOrFail();
        $user = auth()->user();

        if ((int) $job->user_id !== (int) $user->id && !($user->is_admin ?? false)) {
            abort(403, 'No tienes permiso para descargar este fichero.');
        }

        if ($job->status !== ExportJob::STATUS_READY || $job->isExpired() || !$job->fileExists()) {
            abort(404, 'El fichero de exportación ya no está disponible o ha expirado. Vuelve a generarlo.');
        }

        $disk = Storage::disk($job->disk ?: 'local');
        $fullPath = $disk->path($job->file_path);
        $fileName = $job->file_name ?: ('export_' . $job->uuid);
        $mime = $job->mime_type ?: 'application/octet-stream';
        $inline = $request->boolean('inline', (bool) $job->inline);

        if ($inline && $mime === 'application/pdf') {
            return response()->file($fullPath, [
                'Content-Type'        => $mime,
                'Content-Disposition' => 'inline; filename="' . addslashes($fileName) . '"',
                'Cache-Control'       => 'private, max-age=300',
            ]);
        }

        return response()->download($fullPath, $fileName, [
            'Content-Type'  => $mime,
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function destroy(string $uuid)
    {
        $job = ExportJob::where('uuid', $uuid)->firstOrFail();
        $user = auth()->user();

        if ((int) $job->user_id !== (int) $user->id && !($user->is_admin ?? false)) {
            abort(403, 'No tienes permiso para eliminar este fichero.');
        }

        $job->deleteStoredFile();
        $job->delete();

        return response()->json(['ok' => true]);
    }

    public function clear(Request $request)
    {
        $user = auth()->user();
        $teamId = $request->filled('team_id') ? (int) $request->input('team_id') : ($user->currentTeam?->id);

        $jobs = ExportJob::query()
            ->where('user_id', $user->id)
            ->when($teamId !== null, fn ($q) => $q->where('team_id', $teamId))
            ->get();

        $deleted = 0;
        foreach ($jobs as $job) {
            $job->deleteStoredFile();
            $job->delete();
            $deleted++;
        }

        return response()->json(['ok' => true, 'deleted' => $deleted]);
    }
}
