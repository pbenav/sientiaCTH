<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Console\Commands;

use App\Models\ExportJob;
use Illuminate\Console\Command;

class CleanupExpiredExports extends Command
{
    protected $signature = 'exports:cleanup {--hours=24 : Borra también trabajos fallidos/huérfanos más antiguos que N horas}';
    protected $description = 'Elimina ficheros de exportación expirados del disco privado y purga sus registros en export_jobs';

    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $cutoff = now()->subHours($hours);

        $expired = ExportJob::query()
            ->where(function ($q) use ($cutoff) {
                $q->whereNotNull('expires_at')->where('expires_at', '<', now())
                  ->orWhere(function ($sq) use ($cutoff) {
                      $sq->whereIn('status', [ExportJob::STATUS_FAILED, ExportJob::STATUS_QUEUED, ExportJob::STATUS_PROCESSING])
                         ->where('created_at', '<', $cutoff);
                  });
            })
            ->get();

        $deleted = 0;
        foreach ($expired as $job) {
            $job->deleteStoredFile();
            $job->delete();
            $deleted++;
        }

        $this->info("Se purgaron {$deleted} trabajo(s) de exportación expirado(s).");
        return self::SUCCESS;
    }
}
