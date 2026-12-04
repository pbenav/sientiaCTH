<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Services;

use App\Models\ExportJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Protege el servidor frente a picos simultáneos de generación de PDF/JSON:
 * - Rate limit por usuario
 * - Límite de trabajos activos simultáneos por usuario
 * - Límite de elementos por lote
 * - Caché por huella (fingerprint) para evitar regenerar el mismo fichero
 * - Semáforo de concurrencia global para descargas síncronas ligeras
 */
class ExportGuardService
{
    public const MAX_REQUESTS_PER_MINUTE = 6;
    public const MAX_ACTIVE_JOBS_PER_USER = 2;
    public const MAX_BATCH_PDF_ITEMS = 50;
    public const MAX_BATCH_JSON_ITEMS = 100;
    public const CACHE_WINDOW_MINUTES = 15;
    public const SYNC_CONCURRENCY_SLOTS = 3;

    /**
     * Comprueba rate limit y trabajos activos antes de encolar una exportación pesada.
     * Devuelve null si puede continuar o un mensaje de error amigable si debe frenarse.
     */
    public function checkCanEnqueue(int $userId, int $itemCount = 1, string $format = 'pdf'): ?string
    {
        $maxItems = $format === 'json' ? self::MAX_BATCH_JSON_ITEMS : self::MAX_BATCH_PDF_ITEMS;
        if ($itemCount > $maxItems) {
            return "Has seleccionado {$itemCount} dietas. El límite por exportación {$format} es de {$maxItems} dietas por lote para proteger el servidor; divídelo en varios lotes.";
        }

        $rateKey = "exports:rate:user:{$userId}";
        if (RateLimiter::tooManyAttempts($rateKey, self::MAX_REQUESTS_PER_MINUTE)) {
            $seconds = RateLimiter::availableIn($rateKey);
            return "Has solicitado demasiadas exportaciones seguidas. Espera {$seconds} segundo(s) antes de lanzar otra.";
        }

        $activeCount = ExportJob::where('user_id', $userId)
            ->whereIn('status', [ExportJob::STATUS_QUEUED, ExportJob::STATUS_PROCESSING])
            ->where('created_at', '>=', now()->subMinutes(15))
            ->count();

        if ($activeCount >= self::MAX_ACTIVE_JOBS_PER_USER) {
            return 'Ya tienes ' . $activeCount . ' exportación(es) en proceso. Espera unos segundos a que terminen antes de solicitar una nueva.';
        }

        RateLimiter::hit($rateKey, 60);
        return null;
    }

    /**
     * Calcula una huella determinista para deduplicar/cachear exportaciones idénticas.
     */
    public function makeFingerprint(array $parts): string
    {
        return hash('sha256', json_encode($parts, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Busca una exportación ya generada (ready, no expirada y existente en disco)
     * con la misma huella dentro de la ventana de caché.
     */
    public function findCachedReady(int $userId, ?int $teamId, string $type, string $fingerprint): ?ExportJob
    {
        $candidate = ExportJob::query()
            ->where('user_id', $userId)
            ->when($teamId !== null, fn ($q) => $q->where('team_id', $teamId))
            ->where('type', $type)
            ->where('fingerprint', $fingerprint)
            ->where('status', ExportJob::STATUS_READY)
            ->where('completed_at', '>=', now()->subMinutes(self::CACHE_WINDOW_MINUTES))
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->latest('completed_at')
            ->first();

        if ($candidate && $candidate->fileExists()) {
            return $candidate;
        }

        return null;
    }

    /**
     * Ejecuta una generación síncrona ligera (ej. PDF individual o CSV) dentro de un semáforo
     * de concurrencia global para evitar que múltiples peticiones simultáneas saturen PHP-FPM.
     */
    public function runWithSyncSlot(callable $callback, int $maxSlots = self::SYNC_CONCURRENCY_SLOTS, int $ttlSeconds = 90)
    {
        $acquiredLock = null;
        for ($slot = 1; $slot <= $maxSlots; $slot++) {
            $lock = Cache::lock("exports:sync_slot:{$slot}", $ttlSeconds);
            if ($lock->get()) {
                $acquiredLock = $lock;
                break;
            }
        }

        if (!$acquiredLock) {
            $fallback = Cache::lock('exports:sync_slot:1', $ttlSeconds);
            try {
                return $fallback->block(4, $callback);
            } catch (\Throwable $e) {
                throw new TooManyRequestsHttpException(5, 'El servidor está generando varios documentos en este momento. Inténtalo de nuevo en unos segundos.');
            }
        }

        try {
            return $callback();
        } finally {
            optional($acquiredLock)->release();
        }
    }
}
