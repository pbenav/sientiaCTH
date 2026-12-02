<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Holiday;
use App\Models\PersonalDayBalance;
use App\Models\Team;
use App\Models\TeamAnnualLeaveConfig;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class PersonalDaysService
{
    /**
     * Calcula la bolsa base anual según Art. 48.k TREBEP:
     * 6 días por año completo. Si no está en activo todo el año,
     * se prorratea: 6 * dias_activos / dias_anio, redondeando >= 0.5 hacia arriba.
     */
    public function calculateBaseDays(User $user, int $year, int $baseConfigDays = 6): int
    {
        $yearStart = Carbon::create($year, 1, 1)->startOfDay();
        $yearEnd = Carbon::create($year, 12, 31)->endOfDay();
        $daysInYear = $yearStart->daysInYear;

        // Determinar periodo en activo dentro del año
        $activeStart = $yearStart->copy();
        if ($user->contract_start_date) {
            $contractStart = Carbon::parse($user->contract_start_date)->startOfDay();
            if ($contractStart->gt($activeStart)) {
                $activeStart = $contractStart;
            }
        }

        $activeEnd = $yearEnd->copy();
        if ($user->contract_end_date) {
            $contractEnd = Carbon::parse($user->contract_end_date)->endOfDay();
            if ($contractEnd->lt($activeEnd)) {
                $activeEnd = $contractEnd;
            }
        }

        // Si el contrato terminó antes de iniciar el año o empieza después
        if ($activeStart->gt($yearEnd) || $activeEnd->lt($yearStart) || $activeStart->gt($activeEnd)) {
            return 0;
        }

        $activeDays = $activeStart->diffInDays($activeEnd) + 1;

        if ($activeDays >= $daysInYear) {
            return $baseConfigDays;
        }

        // Prorrateo exacto: 6 * dias_activos / dias_anio con redondeo estándar (>= 0.5 hacia arriba)
        $exactDays = ($baseConfigDays * $activeDays) / $daysInYear;
        return (int) round($exactDays, 0, PHP_ROUND_HALF_UP);
    }

    /**
     * Calcula los trienios cumplidos a una fecha dada, restando periodos no computables.
     */
    public function calculateTrienniums(User $user, Carbon $targetDate): int
    {
        if (!$user->seniority_date) {
            return 0;
        }

        $seniorityDate = Carbon::parse($user->seniority_date)->startOfDay();
        // Protección contra años inválidos (ej. año < 1950) o fechas futuras
        if ($seniorityDate->year < 1950 || $seniorityDate->gt($targetDate)) {
            return 0;
        }

        // Días totales de antigüedad hasta la fecha de cálculo
        $totalDays = $seniorityDate->diffInDays($targetDate) + 1;

        // Descontar periodos no computables (ej. excedencias voluntarias, suspensiones)
        $nonComputableDays = 0;
        if ($user->relationLoaded('nonComputablePeriods')) {
            $periods = $user->nonComputablePeriods;
        } else {
            $periods = $user->nonComputablePeriods()->get();
        }

        foreach ($periods as $period) {
            $pStart = Carbon::parse($period->start_date)->startOfDay();
            $pEnd = Carbon::parse($period->end_date)->endOfDay();

            // Intersección con el periodo devengado hasta targetDate
            if ($pStart->lte($targetDate)) {
                $clampedEnd = $pEnd->gt($targetDate) ? $targetDate : $pEnd;
                $nonComputableDays += ($pStart->diffInDays($clampedEnd) + 1);
            }
        }

        $effectiveDays = max(0, $totalDays - $nonComputableDays);
        $yearsOfService = (int) floor($effectiveDays / 365.25);

        // Límite razonable de años de servicio (máx 50 años / ~16 trienios)
        $yearsOfService = min(50, $yearsOfService);

        return (int) floor($yearsOfService / 3);
    }

    /**
     * Días adicionales por trienios según Disposición Adicional 13ª TREBEP:
     * - 0 a 5 trienios (0-17 años): +0 días (Total 6)
     * - 6 trienios (18 años): +2 días (Total 8)
     * - 7 trienios (21 años): +2 días (mantiene los 2 del 6º, Total 8)
     * - 8 trienios (24 años): +3 días (Total 9)
     * - 9 trienios (27 años): +4 días (Total 10)
     * - n trienios (>=8): 2 + (n - 7) = n - 5 días adicionales
     */
    public function calculateExtraSeniorityDays(int $trienniums): int
    {
        if ($trienniums < 6) {
            return 0;
        }

        if ($trienniums === 6 || $trienniums === 7) {
            return 2;
        }

        // A partir del 8º trienio: +1 día por cada nuevo trienio cumplido
        return 2 + ($trienniums - 7);
    }

    /**
     * Sincroniza o crea el balance para un usuario y año fiscal concreto
     */
    public function syncBalanceForYear(User $user, int $year, ?int $forcedTeamId = null): PersonalDayBalance
    {
        $team = $user->currentTeam;
        $teamId = $forcedTeamId ?? ($team ? $team->id : ($user->teams()->first()?->id ?? 1));

        $config = TeamAnnualLeaveConfig::firstOrCreate(
            ['team_id' => $teamId, 'year' => $year],
            [
                'base_personal_days' => 6,
                'extra_calendar_days' => 0,
                'carryover_deadline_month' => 1,
                'carryover_deadline_day' => 31,
            ]
        );

        $balance = PersonalDayBalance::firstOrNew([
            'user_id' => $user->id,
            'team_id' => $teamId,
            'year' => $year,
        ]);

        // 1. Bolsa base
        $baseDays = $this->calculateBaseDays($user, $year, $config->base_personal_days);

        // 2. Antigüedad y trienios: calculados a la fecha actual si es el año en curso, o al 31 de diciembre si es año pasado
        $evalDate = (int) now()->year === $year ? now() : Carbon::create($year, 12, 31);
        $trienniums = $this->calculateTrienniums($user, $evalDate);
        $seniorityDays = $this->calculateExtraSeniorityDays($trienniums);

        // 3. Días adicionales de mesa de negociación / calendario
        $globalExtra = $config->extra_calendar_days;

        // 4. Remanente del año anterior N-1
        $carryoverDays = 0;
        if (!$balance->exists) {
            $prevBalance = PersonalDayBalance::where('user_id', $user->id)
                ->where('team_id', $teamId)
                ->where('year', $year - 1)
                ->first();

            if ($prevBalance) {
                $carryoverDays = max(0, $prevBalance->total_allocated - $prevBalance->days_used);
            }
        } else {
            $carryoverDays = $balance->carryover_days;
        }

        // 5. Comprobar caducidad del remanente si ya pasó el plazo límite (por defecto 31 de enero de este año N)
        $now = now();
        $deadline = Carbon::create($year, $config->carryover_deadline_month, $config->carryover_deadline_day)->endOfDay();
        $isExpired = $now->gt($deadline);

        // 6. Días disfrutados reales del año
        $daysUsed = $this->countUsedPersonalDaysInYear($user, $teamId, $year);

        $balance->base_days = $baseDays;
        $balance->seniority_days = $seniorityDays;
        $balance->global_extra_days = $globalExtra;
        $balance->carryover_days = $carryoverDays;
        $balance->carryover_expired = $isExpired;
        $balance->total_allocated = $baseDays + $seniorityDays + $globalExtra;
        $balance->days_used = $daysUsed;
        $balance->save();

        return $balance;
    }

    /**
     * Obtiene el mapa de fechas festivas (Y-m-d => true) de un equipo en un año,
     * trasladando automáticamente los festivos en domingo al lunes siguiente.
     */
    public function getHolidayDatesForTeamYear(int $teamId, int $year): array
    {
        $rawHolidays = Holiday::where('team_id', $teamId)
            ->whereYear('date', $year)
            ->get();

        $holidays = [];
        foreach ($rawHolidays as $h) {
            $c = Carbon::parse($h->date);
            $holidays[$c->format('Y-m-d')] = true;

            if ($c->dayOfWeekIso === 7) {
                $nextMonday = $c->copy()->addDay();
                if ((int) $nextMonday->year === $year) {
                    $holidays[$nextMonday->format('Y-m-d')] = true;
                }
            }
        }

        return $holidays;
    }

    /**
     * Cuenta cuántos días hábiles de asuntos propios ha consumido el usuario en el año
     * (excluyendo siempre fines de semana y festivos, incluso en registros de varios días).
     */
    public function countUsedPersonalDaysInYear(User $user, int $teamId, int $year): int
    {
        $events = Event::where('user_id', $user->id)
            ->where('team_id', $teamId)
            ->where(function ($q) use ($year) {
                $q->whereYear('start', $year)
                  ->orWhereYear('end', $year);
            })
            ->whereHas('eventType', function ($q) {
                $q->where('name', 'like', '%Asuntos%')
                  ->orWhere('name', 'like', '%Propios%');
            })
            ->get();

        $holidays = $this->getHolidayDatesForTeamYear($teamId, $year);
        $tz = $user->currentTeam->timezone ?? config('app.timezone');
        $countedDates = [];
        foreach ($events as $event) {
            $hasTime = (strpos($event->start, '00:00:00') === false);
            if ($hasTime) {
                $start = Carbon::parse($event->start, 'UTC')->setTimezone($tz);
                $end = Carbon::parse($event->end, 'UTC')->setTimezone($tz);
            } else {
                $start = Carbon::parse($event->start);
                $end = Carbon::parse($event->end);
            }

            $period = CarbonPeriod::create(
                $start->format('Y-m-d'),
                $end->format('Y-m-d')
            );

            foreach ($period as $dt) {
                if ((int)$dt->year !== $year) continue;
                // Los asuntos propios solo computan días hábiles (nunca fines de semana ni festivos)
                if ($dt->isWeekend()) continue;
                $dateKey = $dt->format('Y-m-d');
                if (isset($holidays[$dateKey])) continue;
                if (isset($countedDates[$dateKey])) continue;
                $countedDates[$dateKey] = true;
            }
        }

        return count($countedDates);
    }

    /**
     * Devengo diario de trienios:
     * Si hoy es el día siguiente a cumplir el trienio (es decir, el trienio se cumplió ayer),
     * se actualiza automáticamente el saldo del empleado.
     */
    public function processDailyTrienniumAccrual(Carbon $currentDate): int
    {
        $currentYear = $currentDate->year;
        $usersUpdated = 0;

        $users = User::with('currentTeam')->whereNotNull('seniority_date')->get();

        foreach ($users as $user) {
            if ($user->currentTeam && !$user->currentTeam->allowsPersonalDays()) {
                continue;
            }
            // Comprobar trienios a fecha de ayer vs fecha de hoy
            $trienniumsYesterday = $this->calculateTrienniums($user, $currentDate->copy()->subDay());
            $trienniumsToday = $this->calculateTrienniums($user, $currentDate);

            if ($trienniumsToday > $trienniumsYesterday) {
                // Se ha cumplido un nuevo trienio! Devenga con efecto desde hoy (día siguiente al cumplimiento)
                $oldDays = $this->calculateExtraSeniorityDays($trienniumsYesterday);
                $newDays = $this->calculateExtraSeniorityDays($trienniumsToday);
                $addedDays = $newDays - $oldDays;

                if ($addedDays > 0) {
                    $balance = $this->syncBalanceForYear($user, $currentYear);
                    $usersUpdated++;
                }
            }
        }

        return $usersUpdated;
    }

    /**
     * Proceso de cierre y caducidad de remanentes (ej. al terminar el 31 de enero)
     */
    public function processCarryoverExpirations(Carbon $currentDate): int
    {
        $year = $currentDate->year;
        $configs = TeamAnnualLeaveConfig::with('team')->where('year', $year)->get();
        $expiredCount = 0;

        foreach ($configs as $config) {
            if ($config->team && !$config->team->allowsPersonalDays()) {
                continue;
            }
            $deadline = Carbon::create($year, $config->carryover_deadline_month, $config->carryover_deadline_day)->endOfDay();
            if ($currentDate->gt($deadline)) {
                $affected = PersonalDayBalance::where('team_id', $config->team_id)
                    ->where('year', $year)
                    ->where('carryover_expired', false)
                    ->update(['carryover_expired' => true]);

                $expiredCount += $affected;
            }
        }

        return $expiredCount;
    }
}
