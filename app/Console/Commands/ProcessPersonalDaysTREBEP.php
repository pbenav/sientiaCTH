<?php

namespace App\Console\Commands;

use App\Services\PersonalDaysService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ProcessPersonalDaysTREBEP extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'hr:process-personal-days {--date= : Fecha de simulación (formato YYYY-MM-DD)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Procesa el devengo diario de trienios y la caducidad de remanentes de días de asuntos particulares según TREBEP';

    /**
     * Execute the console command.
     */
    public function handle(PersonalDaysService $service): int
    {
        $dateStr = $this->option('date');
        $evalDate = $dateStr ? Carbon::parse($dateStr) : Carbon::today();

        $this->info("Procesando reglas TREBEP para la fecha: {$evalDate->format('d/m/Y')}...");

        // 1. Devengo automático de trienios
        $accruals = $service->processDailyTrienniumAccrual($evalDate);
        $this->line(" - Empleados con devengo de trienio abonado: {$accruals}");

        // 2. Comprobación y caducidad de remanentes del ejercicio anterior
        $expirations = $service->processCarryoverExpirations($evalDate);
        $this->line(" - Bolsas de remanentes caducadas: {$expirations}");

        $this->info('Proceso finalizado correctamente.');
        return Command::SUCCESS;
    }
}
