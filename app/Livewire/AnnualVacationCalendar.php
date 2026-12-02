<?php

namespace App\Livewire;

use App\Models\Event;
use App\Models\EventType;
use App\Models\Holiday;
use App\Models\PersonalDayBalance;
use App\Models\TeamAnnualLeaveConfig;
use App\Models\User;
use App\Services\PersonalDaysService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class AnnualVacationCalendar extends Component
{
    public int $year;
    public ?int $selectedUserId = null;
    public string $viewMode = 'calendar'; // 'calendar' or 'optimizer'

    // Interactive action selection for clicking a day
    // Options: 'cycle', 'toggle_vacation_current', 'toggle_vacation_previous', 'toggle_personal', 'clear'
    public string $currentTool = 'cycle';

    // Annual quotas
    public int $vacationQuotaCurrent = 22;
    public int $vacationQuotaPrevious = 0;
    public int $personalQuota = 6;
    public bool $hasManualCarryoverOverride = false;
    public int $autoCalculatedCarryover = 0;
    public int $prevYearVacationUsed = 0;
    public array $prevYearVacationDates = [];

    // Toast / feedback message
    public ?string $feedbackMessage = null;
    public ?string $feedbackType = 'success'; // success, error, info
    public int $feedbackNonce = 0;

    private function setFeedback(string $message, string $type = 'success'): void
    {
        $this->feedbackMessage = $message;
        $this->feedbackType = $type;
        $this->feedbackNonce++;
    }

    /**
     * Devuelve el equipo activo sobre el que se está trabajando en el calendario anual.
     */
    private function getActiveTeam(?User $targetUser = null): ?\App\Models\Team
    {
        $currentUser = Auth::user();
        if ($currentUser && $currentUser->currentTeam) {
            return $currentUser->currentTeam;
        }

        $target = $targetUser ?? $this->getTargetUser();
        if ($target && $target->currentTeam) {
            return $target->currentTeam;
        }

        return $target?->teams()->first();
    }

    /**
     * Normaliza un color hexadecimal (#rrggbb o #rrggbbaa) a #rrggbb.
     */
    private function normalizeHexColor(?string $color, string $fallback): string
    {
        if (!$color) {
            return $fallback;
        }
        $c = trim($color);
        if (preg_match('/^#([0-9a-fA-F]{6})(?:[0-9a-fA-F]{2})?$/', $c, $m)) {
            return '#' . strtolower($m[1]);
        }
        if (preg_match('/^#([0-9a-fA-F]{3})$/', $c, $m)) {
            $h = strtolower($m[1]);
            return '#' . $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        }
        return $fallback;
    }

    /**
     * Calcula el color de texto (#ffffff o #111827) con mejor contraste sobre un fondo hex.
     */
    private function getContrastTextColor(string $hex): string
    {
        $clean = ltrim($this->normalizeHexColor($hex, '#10b981'), '#');
        $r = hexdec(substr($clean, 0, 2));
        $g = hexdec(substr($clean, 2, 2));
        $b = hexdec(substr($clean, 4, 2));
        $yiq = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;
        return $yiq >= 155 ? '#111827' : '#ffffff';
    }

    /**
     * Devuelve los colores efectivos configurados en los tipos de registro del equipo activo.
     */
    private function resolveTeamColors(?\App\Models\Team $team): array
    {
        $vacationType = $team ? $this->getVacationEventType($team) : null;
        $personalType = $team ? $this->getPersonalEventType($team) : null;

        $vacHex = $this->normalizeHexColor($vacationType?->color, '#22c55e');
        $persHex = $this->normalizeHexColor($personalType?->color, '#f97316');
        $carryHex = '#06b6d4';

        return [
            'vacation_current' => [
                'bg' => $vacHex,
                'text' => $this->getContrastTextColor($vacHex),
                'label' => $vacationType?->name ?? 'Vacaciones',
            ],
            'vacation_previous' => [
                'bg' => $carryHex,
                'text' => $this->getContrastTextColor($carryHex),
                'label' => ($vacationType?->name ?? 'Vacaciones') . ' (' . ($this->year - 1) . ')',
            ],
            'personal' => [
                'bg' => $persHex,
                'text' => $this->getContrastTextColor($persHex),
                'label' => $personalType?->name ?? 'Asuntos Propios',
            ],
        ];
    }

    public function mount(?int $userId = null, ?int $year = null)
    {
        $this->year = $year ?? (int) now()->year;
        $currentUser = Auth::user();

        // Check if current user can view other users
        $canManageUsers = $currentUser->is_admin || $currentUser->isTeamAdmin() || $currentUser->isInspector();

        if ($userId && $canManageUsers) {
            $this->selectedUserId = $userId;
        } else {
            $this->selectedUserId = $currentUser->id;
        }

        $this->loadUserQuotas();
    }

    public function loadUserQuotas()
    {
        $user = $this->getTargetUser();
        if (!$user) return;

        // Vacation limit from user model (defaults to 22 if working, 30 if natural)
        $this->vacationQuotaCurrent = $user->getVacationDaysLimit();

        // Previous year carryover quota:
        // Priority 1: user_meta 'vacation_carryover_{year}' if explicitly overridden
        // Priority 2: exact remaining vacation days from the previous year using unified dayMap
        $prevBreakdown = $this->calculatePreviousYearVacationBreakdown($user, $this->year - 1);
        $this->autoCalculatedCarryover = $prevBreakdown['remaining'];
        $this->prevYearVacationUsed = $prevBreakdown['used'];
        $this->prevYearVacationDates = $prevBreakdown['dates'];

        $carryoverMeta = $user->meta->where('meta_key', 'vacation_carryover_' . $this->year)->first();
        if ($carryoverMeta !== null) {
            $this->hasManualCarryoverOverride = true;
            $this->vacationQuotaPrevious = (int) $carryoverMeta->meta_value;
        } else {
            $this->hasManualCarryoverOverride = false;
            $this->vacationQuotaPrevious = $this->autoCalculatedCarryover;
        }

        // Personal days quota from TREBEP calculation engine & balance ledger
        $team = $this->getActiveTeam($user);
        if ($team && $team->allowsPersonalDays()) {
            $service = app(PersonalDaysService::class);
            $balance = $service->syncBalanceForYear($user, $this->year, $team->id);
            $this->personalQuota = $balance->total_allocated;
        } else {
            $this->personalQuota = 0;
            if ($this->currentTool === 'toggle_personal') {
                $this->currentTool = 'cycle';
            }
        }
    }

    /**
     * Elimina un ajuste manual de remanente guardado en user_meta para volver al cálculo automático.
     */
    public function resetCarryoverOverride()
    {
        $currentUser = Auth::user();
        $user = $this->getTargetUser();
        $team = $this->getActiveTeam($user);
        if (!$user || !$team) return;

        $canEdit = $currentUser->id === $user->id
            || $currentUser->is_admin
            || $currentUser->isTeamAdmin($team)
            || $currentUser->ownsTeam($team);

        if (!$canEdit) {
            $this->setFeedback('No tienes permisos para restablecer el remanente.', 'error');
            return;
        }

        $user->meta()->where('meta_key', 'vacation_carryover_' . $this->year)->delete();
        $this->loadUserQuotas();
        $this->setFeedback("Remanente de {$this->year} restaurado al cálculo automático ({$this->vacationQuotaPrevious} días).", 'success');
    }

    /**
     * Calcula el desglose exacto de vacaciones consumidas y remanentes del año anterior
     * reutilizando exactamente la misma lógica de buildDayMapForYear() que pinta el calendario.
     */
    public function calculatePreviousYearVacationBreakdown(User $user, int $prevYear): array
    {
        $quota = $user->getVacationDaysLimit();
        $team = $this->getActiveTeam($user);

        if (!$team) {
            return ['quota' => $quota, 'used' => 0, 'remaining' => 0, 'dates' => []];
        }

        $holidays = $this->getHolidaysForYear($prevYear);
        $isNatural = ($user->vacation_calculation_type === 'natural');
        $prevDayMap = $this->buildDayMapForYear($user, $team, $prevYear);

        $countedDates = [];
        foreach ($prevDayMap as $dateKey => $data) {
            if ($data['type'] === 'vacation_current') {
                $countedDates[$dateKey] = true;
            }
        }

        $effectiveDates = [];
        if ($isNatural) {
            $countedDates = $this->expandNaturalVacationDays($countedDates, $prevYear);
            $effectiveDates = array_keys($countedDates);
        } else {
            foreach (array_keys($countedDates) as $dateKey) {
                $dt = Carbon::parse($dateKey);
                if ($dt->isWeekend()) continue;
                if (isset($holidays[$dateKey])) continue;
                $effectiveDates[] = $dateKey;
            }
        }

        sort($effectiveDates);
        $usedDays = count($effectiveDates);

        return [
            'quota' => $quota,
            'used' => $usedDays,
            'remaining' => max(0, $quota - $usedDays),
            'dates' => $effectiveDates,
        ];
    }

    /**
     * Calculates the unused vacation days from the previous year
     */
    public function calculatePreviousYearUnusedVacations(User $user, int $prevYear): int
    {
        return $this->calculatePreviousYearVacationBreakdown($user, $prevYear)['remaining'];
    }

    public function updatedYear()
    {
        $this->loadUserQuotas();
    }

    public function updatedSelectedUserId()
    {
        $currentUser = Auth::user();
        if (!($currentUser->is_admin || $currentUser->isTeamAdmin() || $currentUser->isInspector())) {
            $this->selectedUserId = $currentUser->id;
        }
        $this->loadUserQuotas();
    }

    public function setYear(int $year)
    {
        $this->year = $year;
        $this->loadUserQuotas();
    }

    public function setTool(string $tool)
    {
        if ($tool === 'toggle_personal') {
            $team = $this->getActiveTeam($this->getTargetUser());
            if (!$team || !$team->allowsPersonalDays()) {
                $this->currentTool = 'cycle';
                $this->setFeedback('Este equipo no tiene habilitada la gestión de días de asuntos propios.', 'error');
                return;
            }
        }

        $this->currentTool = $tool;
    }

    public function saveQuotas(int $currentVacation, int $previousVacation, int $personal = 0)
    {
        $currentUser = Auth::user();
        if (!($currentUser->is_admin || $currentUser->isTeamAdmin())) {
            $this->setFeedback('No tienes permisos para modificar los cupos anuales.', 'error');
            return;
        }

        $user = $this->getTargetUser();
        if (!$user) return;

        $user->vacation_working_days = $currentVacation;
        $user->save();

        $autoCarryover = $this->calculatePreviousYearUnusedVacations($user, $this->year - 1);
        if ($previousVacation === $autoCarryover) {
            // Mantener dinámico si coincide con el cálculo automático
            $user->meta()->where('meta_key', 'vacation_carryover_' . $this->year)->delete();
        } else {
            $user->meta()->updateOrCreate(
                ['meta_key' => 'vacation_carryover_' . $this->year],
                ['meta_value' => (string) $previousVacation]
            );
        }

        $activeTeam = $this->getActiveTeam($user);
        if ($activeTeam && $activeTeam->allowsPersonalDays()) {
            $user->meta()->updateOrCreate(
                ['meta_key' => 'personal_days_quota_' . $this->year],
                ['meta_value' => (string) $personal]
            );
        }

        $this->loadUserQuotas();
        $this->setFeedback('Cupos anuales actualizados correctamente.', 'success');
    }

    /**
     * Handle single day click on the calendar
     */
    public function handleDayClick(string $dateString)
    {
        $currentUser = Auth::user();
        $targetUser = $this->getTargetUser();
        $team = $this->getActiveTeam($targetUser);

        if (!$targetUser || !$team) {
            $this->setFeedback('No se pudo determinar el usuario o el equipo activo.', 'error');
            return;
        }

        // Permission check: user themselves or team admin / owner / global admin
        $canEdit = $currentUser->id === $targetUser->id
            || $currentUser->is_admin
            || $currentUser->isTeamAdmin($team)
            || $currentUser->ownsTeam($team);

        if (!$canEdit) {
            $this->setFeedback('No tienes permiso para modificar eventos de este usuario.', 'error');
            return;
        }

        $date = Carbon::parse($dateString);
        $holidays = $this->getHolidaysForYear();

        // Si el equipo no permite asuntos propios, bloquear la herramienta toggle_personal
        if ($this->currentTool === 'toggle_personal' && !$team->allowsPersonalDays()) {
            $this->currentTool = 'cycle';
            $this->setFeedback('Este equipo no tiene habilitada la gestión de días de asuntos propios.', 'error');
            return;
        }

        // Si el usuario intenta asignar sobre un fin de semana o festivo oficial (a menos que use la herramienta clear)
        if ($this->currentTool !== 'clear') {
            if ($date->isWeekend()) {
                $this->setFeedback('No se pueden asignar vacaciones o asuntos propios en fines de semana (sábados y domingos).', 'error');
                return;
            }

            if (isset($holidays[$date->format('Y-m-d')])) {
                $hInfo = $holidays[$date->format('Y-m-d')];
                $this->setFeedback('No se pueden asignar vacaciones o asuntos propios en días festivos (' . $hInfo['name'] . ').', 'error');
                return;
            }
        }

        // Restriction: Previous year carryover vacation can ONLY be taken in January (Month 1)
        if ($this->currentTool === 'toggle_vacation_previous' && (int)$date->month !== 1) {
            $this->setFeedback('Los días de remanente de vacaciones del año anterior solo pueden disfrutarse durante el primer mes (enero).', 'error');
            return;
        }

        // Restriction: Cannot take previous year carryover if there are no remaining days from that year
        if ($this->currentTool === 'toggle_vacation_previous' && $this->vacationQuotaPrevious <= 0) {
            $this->setFeedback('No dispones de días de remanente de vacaciones pendientes del año anterior (' . ($this->year - 1) . ').', 'error');
            return;
        }

        // Determine destination event types first so matching works even with custom team names
        $vacationType = $this->getVacationEventType($team);
        $personalType = $this->getPersonalEventType($team);
        $knownTypeIds = array_values(array_filter([$vacationType?->id, $personalType?->id]));

        // Retrieve existing vacation / personal day events overlapping this date (with ±1 day buffer for UTC-shifted events)
        $tz = $team->timezone ?? config('app.timezone');
        $targetYmd = $date->format('Y-m-d');
        $candidateEvents = Event::with('eventType')
            ->where('user_id', $targetUser->id)
            ->where('team_id', $team->id)
            ->whereDate('start', '<=', $date->copy()->addDay()->format('Y-m-d'))
            ->whereDate('end', '>=', $date->copy()->subDay()->format('Y-m-d'))
            ->where(function ($q) use ($knownTypeIds) {
                if (!empty($knownTypeIds)) {
                    $q->whereIn('event_type_id', $knownTypeIds)
                      ->orWhereHas('eventType', function ($sub) {
                          $sub->where('name', 'like', '%Vacacion%')
                              ->orWhere('name', 'like', '%Vacation%')
                              ->orWhere('name', 'like', '%Asuntos%')
                              ->orWhere('name', 'like', '%Propios%')
                              ->orWhere('name', 'like', '%Particular%')
                              ->orWhere('name', 'like', '%Libre disposic%');
                      });
                } else {
                    $q->whereHas('eventType', function ($sub) {
                        $sub->where('name', 'like', '%Vacacion%')
                            ->orWhere('name', 'like', '%Vacation%')
                            ->orWhere('name', 'like', '%Asuntos%')
                            ->orWhere('name', 'like', '%Propios%')
                            ->orWhere('name', 'like', '%Particular%')
                            ->orWhere('name', 'like', '%Libre disposic%');
                    });
                }
            })
            ->get();

        // Filter candidates accurately in team timezone
        $existingEvents = $candidateEvents->filter(function ($ev) use ($tz, $targetYmd) {
            $hasTime = (strpos((string) $ev->start, '00:00:00') === false);
            $s = $hasTime ? Carbon::parse($ev->start, 'UTC')->setTimezone($tz)->format('Y-m-d') : Carbon::parse($ev->start)->format('Y-m-d');
            $e = $hasTime ? Carbon::parse($ev->end, 'UTC')->setTimezone($tz)->format('Y-m-d') : Carbon::parse($ev->end)->format('Y-m-d');
            return $s <= $targetYmd && $e >= $targetYmd;
        })->values();

        if ($this->currentTool === 'clear') {
            if ($existingEvents->isNotEmpty()) {
                foreach ($existingEvents as $ev) {
                    $this->removeDayFromEvent($ev, $date);
                }
                $this->setFeedback("Día {$date->format('d/m/Y')} limpiado.", 'info');
            }
            return;
        }

        if ($this->currentTool === 'cycle') {
            $this->handleCycleDayClick($targetUser, $team, $date, $existingEvents, $vacationType, $personalType);
            return;
        }

        if ($this->currentTool === 'toggle_personal') {
            $typeToSet = $personalType;
            $carryover = false;
            $desc = $personalType?->name ?? 'Asuntos Propios';
        } elseif ($this->currentTool === 'toggle_vacation_previous') {
            $typeToSet = $vacationType;
            $carryover = true;
            $desc = ($vacationType?->name ?? 'Vacaciones') . ' (' . ($this->year - 1) . ')';
        } else { // toggle_vacation_current
            $typeToSet = $vacationType;
            $carryover = false;
            $desc = ($vacationType?->name ?? 'Vacaciones') . ' (' . $this->year . ')';
        }

        if (!$typeToSet) {
            $this->setFeedback('No se encontró el tipo de registro correspondiente configurado en el equipo.', 'error');
            return;
        }

        // If there's already an event of the same type on this exact day, toggle off (delete / split)
        $sameDayEvent = $existingEvents->first(function ($ev) use ($typeToSet, $carryover) {
            $evCarryover = str_contains($ev->observations ?? '', 'carryover:1') || str_contains($ev->description ?? '', (string)($this->year - 1));
            return (int)$ev->event_type_id === (int)$typeToSet->id && $evCarryover === $carryover;
        });

        if ($sameDayEvent) {
            $this->removeDayFromEvent($sameDayEvent, $date);
            $this->setFeedback("Eliminada asignación del {$date->format('d/m/Y')}.", 'info');
            return;
        }

        // Validación estricta de cupos antes de añadir un nuevo día:
        $stats = $this->computeStats();
        if ($this->currentTool === 'toggle_vacation_current') {
            if ($stats['vacation_current_remaining'] <= 0) {
                $this->setFeedback("Has alcanzado el límite máximo de vacaciones para este año ({$this->vacationQuotaCurrent} días). No puedes planificar más.", 'error');
                return;
            }
        } elseif ($this->currentTool === 'toggle_vacation_previous') {
            if ($stats['vacation_previous_remaining'] <= 0) {
                $this->setFeedback("Has consumido todo el remanente disponible del año anterior ({$this->vacationQuotaPrevious} días).", 'error');
                return;
            }
        } elseif ($this->currentTool === 'toggle_personal') {
            if ($stats['personal_remaining'] <= 0) {
                $this->setFeedback("Has alcanzado el cupo máximo de días de asuntos particulares ({$this->personalQuota} días).", 'error');
                return;
            }
        }

        // Delete any conflicting vacation/personal events on this exact date first
        foreach ($existingEvents as $ev) {
            $this->removeDayFromEvent($ev, $date);
        }

        // Add day with adjacent merging
        $this->addDayWithAdjacentMerge($targetUser, $team, $typeToSet, $date, $carryover, $desc);

        $this->setFeedback("{$desc} asignado el {$date->format('d/m/Y')}.", 'success');
    }

    /**
     * Rota automáticamente al siguiente estado válido del día:
     * Sin asignar -> Vacaciones (año actual) -> Remanente (solo enero con cupo) -> Asuntos Propios -> Sin asignar.
     * Salta automáticamente cualquier estado cuyo cupo esté agotado o no aplique a ese mes.
     */
    private function handleCycleDayClick(
        User $targetUser,
        \App\Models\Team $team,
        Carbon $date,
        $existingEvents,
        ?EventType $vacationType,
        ?EventType $personalType
    ): void {
        // Determinar estado actual del día
        $currentState = 'none';
        if ($existingEvents->isNotEmpty()) {
            $ev = $existingEvents->first();
            $typeName = $ev->eventType ? mb_strtolower($ev->eventType->name) : '';
            $isPersonal = ($personalType && (int) $ev->event_type_id === (int) $personalType->id)
                || str_contains($typeName, 'asuntos')
                || str_contains($typeName, 'propios')
                || str_contains($typeName, 'particular')
                || str_contains($typeName, 'libre disposic');

            if ($isPersonal) {
                $currentState = 'personal';
            } else {
                $evCarryover = str_contains($ev->observations ?? '', 'carryover:1')
                    || str_contains($ev->description ?? '', (string) ($this->year - 1))
                    || str_contains($ev->observations ?? '', (string) ($this->year - 1));
                $currentState = $evCarryover ? 'vacation_previous' : 'vacation_current';
            }
        }

        $stats = $this->computeStats();
        $allowsPersonal = $team->allowsPersonalDays();
        $sequence = $allowsPersonal
            ? ['none', 'vacation_current', 'vacation_previous', 'personal']
            : ['none', 'vacation_current', 'vacation_previous'];
        $currentIdx = array_search($currentState, $sequence, true);
        if ($currentIdx === false) {
            $currentIdx = 0;
        }

        $nextState = 'none';
        $count = count($sequence);
        for ($step = 1; $step <= $count; $step++) {
            $candidate = $sequence[($currentIdx + $step) % $count];

            if ($candidate === 'none') {
                $nextState = 'none';
                break;
            }

            if ($candidate === 'vacation_current') {
                if ($vacationType && $stats['vacation_current_remaining'] > 0) {
                    $nextState = 'vacation_current';
                    break;
                }
            } elseif ($candidate === 'vacation_previous') {
                if ($vacationType && (int) $date->month === 1 && $this->vacationQuotaPrevious > 0 && $stats['vacation_previous_remaining'] > 0) {
                    $nextState = 'vacation_previous';
                    break;
                }
            } elseif ($candidate === 'personal') {
                if ($personalType && $stats['personal_remaining'] > 0) {
                    $nextState = 'personal';
                    break;
                }
            }
        }

        if ($currentState === 'none' && $nextState === 'none') {
            $this->setFeedback("No quedan días disponibles en ninguno de tus cupos para asignar el {$date->format('d/m/Y')}.", 'error');
            return;
        }

        // Eliminar asignación previa de ese día antes de aplicar la siguiente
        foreach ($existingEvents as $ev) {
            $this->removeDayFromEvent($ev, $date);
        }

        if ($nextState === 'none') {
            $this->setFeedback("Día {$date->format('d/m/Y')} limpiado.", 'info');
            return;
        }

        if ($nextState === 'personal') {
            $typeToSet = $personalType;
            $carryover = false;
            $desc = $personalType?->name ?? 'Asuntos Propios';
        } elseif ($nextState === 'vacation_previous') {
            $typeToSet = $vacationType;
            $carryover = true;
            $desc = ($vacationType?->name ?? 'Vacaciones') . ' (' . ($this->year - 1) . ')';
        } else {
            $typeToSet = $vacationType;
            $carryover = false;
            $desc = ($vacationType?->name ?? 'Vacaciones') . ' (' . $this->year . ')';
        }

        $this->addDayWithAdjacentMerge($targetUser, $team, $typeToSet, $date, $carryover, $desc);
        $this->setFeedback("{$desc} asignado el {$date->format('d/m/Y')}.", 'success');
    }

    /**
     * Recorta fines de semana y festivos de los extremos de un rango de fechas.
     * Devuelve [Carbon $start, Carbon $end] o null si no queda ningún día hábil.
     */
    private function trimNonWorkingEdges(Carbon $start, Carbon $end, array $holidays): ?array
    {
        $s = $start->copy()->startOfDay();
        $e = $end->copy()->startOfDay();

        while ($s->lte($e) && ($s->isWeekend() || isset($holidays[$s->format('Y-m-d')]))) {
            $s->addDay();
        }

        while ($e->gte($s) && ($e->isWeekend() || isset($holidays[$e->format('Y-m-d')]))) {
            $e->subDay();
        }

        return $s->lte($e) ? [$s, $e] : null;
    }

    /**
     * Remove a single day from an event (splits or shrinks if multi-day, deletes if single day).
     * Para eventos de Asuntos Propios o de Vacaciones en modo días hábiles recorta además
     * fines de semana/festivos en los extremos para no dejar registros fantasma sin días hábiles.
     */
    private function removeDayFromEvent(Event $event, Carbon $date): void
    {
        $targetUser = $this->getTargetUser();
        $team = $this->getActiveTeam($targetUser);
        $tz = $team->timezone ?? config('app.timezone');

        $hasTime = (strpos((string) $event->start, '00:00:00') === false);
        if ($hasTime) {
            $evStart = Carbon::parse($event->start, 'UTC')->setTimezone($tz)->startOfDay();
            $evEnd = $event->end ? Carbon::parse($event->end, 'UTC')->setTimezone($tz)->startOfDay() : $evStart->copy();
        } else {
            $evStart = Carbon::parse($event->start)->startOfDay();
            $evEnd = $event->end ? Carbon::parse($event->end)->startOfDay() : $evStart->copy();
        }
        $targetDate = $date->copy()->startOfDay();

        $event->loadMissing('eventType');
        $typeName = $event->eventType ? mb_strtolower($event->eventType->name) : '';
        $isPersonal = str_contains($typeName, 'asuntos')
            || str_contains($typeName, 'propios')
            || str_contains($typeName, 'particular')
            || str_contains($typeName, 'libre disposic');
        $isNatural = ($targetUser && $targetUser->vacation_calculation_type === 'natural');
        $shouldTrimNonWorking = $isPersonal || !$isNatural;
        $holidays = $shouldTrimNonWorking ? $this->getHolidaysForYear((int) $targetDate->year) : [];

        if ($evStart->gt($evEnd) || $evStart->eq($evEnd) || ($evStart->eq($targetDate) && $evEnd->eq($targetDate))) {
            $event->delete();
            return;
        }

        if ($targetDate->eq($evStart)) {
            // Target is first day: shrink start
            $newStart = $evStart->copy()->addDay();
            $newEnd = $evEnd->copy();
            if ($shouldTrimNonWorking) {
                $trimmed = $this->trimNonWorkingEdges($newStart, $newEnd, $holidays);
                if (!$trimmed) {
                    $event->delete();
                    return;
                }
                [$newStart, $newEnd] = $trimmed;
            }
            $event->start = $newStart->format('Y-m-d 00:00:00');
            $event->end = $newEnd->format('Y-m-d 00:00:00');
            $event->save();
        } elseif ($targetDate->eq($evEnd)) {
            // Target is last day: shrink end
            $newStart = $evStart->copy();
            $newEnd = $evEnd->copy()->subDay();
            if ($shouldTrimNonWorking) {
                $trimmed = $this->trimNonWorkingEdges($newStart, $newEnd, $holidays);
                if (!$trimmed) {
                    $event->delete();
                    return;
                }
                [$newStart, $newEnd] = $trimmed;
            }
            $event->start = $newStart->format('Y-m-d 00:00:00');
            $event->end = $newEnd->format('Y-m-d 00:00:00');
            $event->save();
        } elseif ($targetDate->gt($evStart) && $targetDate->lt($evEnd)) {
            // Target is in the middle: split into two events
            $leftStart = $evStart->copy();
            $leftEnd = $targetDate->copy()->subDay();
            $rightStart = $targetDate->copy()->addDay();
            $rightEnd = $evEnd->copy();

            $leftChunk = $shouldTrimNonWorking ? $this->trimNonWorkingEdges($leftStart, $leftEnd, $holidays) : [$leftStart, $leftEnd];
            $rightChunk = $shouldTrimNonWorking ? $this->trimNonWorkingEdges($rightStart, $rightEnd, $holidays) : [$rightStart, $rightEnd];

            if ($leftChunk && $rightChunk) {
                $event->start = $leftChunk[0]->format('Y-m-d 00:00:00');
                $event->end = $leftChunk[1]->format('Y-m-d 00:00:00');
                $event->save();

                Event::create([
                    'user_id' => $event->user_id,
                    'team_id' => $event->team_id,
                    'event_type_id' => $event->event_type_id,
                    'start' => $rightChunk[0]->format('Y-m-d 00:00:00'),
                    'end' => $rightChunk[1]->format('Y-m-d 00:00:00'),
                    'description' => $event->description,
                    'observations' => $event->observations,
                    'is_open' => false,
                    'is_authorized' => $event->is_authorized,
                    'is_exceptional' => $event->is_exceptional,
                ]);
            } elseif ($leftChunk) {
                $event->start = $leftChunk[0]->format('Y-m-d 00:00:00');
                $event->end = $leftChunk[1]->format('Y-m-d 00:00:00');
                $event->save();
            } elseif ($rightChunk) {
                $event->start = $rightChunk[0]->format('Y-m-d 00:00:00');
                $event->end = $rightChunk[1]->format('Y-m-d 00:00:00');
                $event->save();
            } else {
                $event->delete();
            }
        }
    }

    /**
     * Add a day, merging with any adjacent events of the exact same type and carryover status
     */
    private function addDayWithAdjacentMerge(User $user, $team, EventType $type, Carbon $date, bool $carryover, string $desc): void
    {
        $targetDate = $date->copy()->startOfDay();
        $prevDay = $targetDate->copy()->subDay()->format('Y-m-d');
        $nextDay = $targetDate->copy()->addDay()->format('Y-m-d');

        // Find event that ends on previous day with exact same type and carryover
        $leftCandidate = Event::where('user_id', $user->id)
            ->where('team_id', $team->id)
            ->where('event_type_id', $type->id)
            ->whereDate('end', $prevDay)
            ->get()
            ->first(function ($ev) use ($carryover) {
                $evCarry = str_contains($ev->observations ?? '', 'carryover:1') || str_contains($ev->description ?? '', (string)($this->year - 1));
                return $evCarry === $carryover;
            });

        // Find event that starts on next day with exact same type and carryover
        $rightCandidate = Event::where('user_id', $user->id)
            ->where('team_id', $team->id)
            ->where('event_type_id', $type->id)
            ->whereDate('start', $nextDay)
            ->get()
            ->first(function ($ev) use ($carryover) {
                $evCarry = str_contains($ev->observations ?? '', 'carryover:1') || str_contains($ev->description ?? '', (string)($this->year - 1));
                return $evCarry === $carryover;
            });

        if ($leftCandidate && $rightCandidate) {
            // Bridges both sides: extend left to right's end and delete right
            $leftCandidate->end = Carbon::parse($rightCandidate->end, 'UTC')->format('Y-m-d 00:00:00');
            $leftCandidate->save();
            $rightCandidate->delete();
        } elseif ($leftCandidate) {
            // Extends left event to targetDate
            $leftCandidate->end = $targetDate->format('Y-m-d 00:00:00');
            $leftCandidate->save();
        } elseif ($rightCandidate) {
            // Extends right event down to targetDate
            $rightCandidate->start = $targetDate->format('Y-m-d 00:00:00');
            $rightCandidate->save();
        } else {
            // Isolated single-day event
            Event::create([
                'user_id' => $user->id,
                'team_id' => $team->id,
                'event_type_id' => $type->id,
                'start' => $targetDate->format('Y-m-d 00:00:00'),
                'end' => $targetDate->format('Y-m-d 00:00:00'),
                'description' => $desc,
                'observations' => $carryover ? 'carryover:1' : '',
                'is_open' => false,
                'is_authorized' => false,
                'is_exceptional' => false,
            ]);
        }

        $this->feedbackMessage = "{$desc} asignado el {$date->format('d/m/Y')}.";
        $this->feedbackType = 'success';
    }

    public function applySuggestion(string $startDate, string $endDate, string $toolType = 'toggle_vacation_current')
    {
        $currentUser = Auth::user();
        $targetUser = $this->getTargetUser();
        if (!$targetUser || !$targetUser->currentTeam) return;

        $canEdit = $currentUser->id === $targetUser->id || $currentUser->is_admin || $currentUser->isTeamAdmin($targetUser->currentTeam);
        if (!$canEdit) {
            $this->feedbackMessage = 'No tienes permiso para asignar eventos a este usuario.';
            $this->feedbackType = 'error';
            return;
        }

        $team = $this->getActiveTeam($targetUser);
        if (!$team) {
            $this->setFeedback('No se pudo determinar el equipo activo.', 'error');
            return;
        }

        if ($toolType === 'toggle_personal' && !$team->allowsPersonalDays()) {
            $this->setFeedback('Este equipo no tiene habilitada la gestión de días de asuntos propios.', 'error');
            return;
        }

        $vacationType = $this->getVacationEventType($team);
        $personalType = $this->getPersonalEventType($team);

        $period = CarbonPeriod::create($startDate, $endDate);
        $holidays = $this->getHolidaysForYear();

        $typeToSet = $toolType === 'toggle_personal' ? $personalType : $vacationType;
        if (!$typeToSet) {
            $this->setFeedback('No se encontró el tipo de registro correspondiente configurado en el equipo.', 'error');
            return;
        }
        $carryover = $toolType === 'toggle_vacation_previous';
        $desc = $toolType === 'toggle_personal' ? ($personalType?->name ?? 'Asuntos Propios') : ($carryover ? ($vacationType?->name ?? 'Vacaciones') . ' (' . ($this->year - 1) . ')' : ($vacationType?->name ?? 'Vacaciones') . ' (' . $this->year . ')');

        $stats = $this->computeStats();
        $availableDays = $toolType === 'toggle_personal' 
            ? $stats['personal_remaining'] 
            : ($carryover ? $stats['vacation_previous_remaining'] : $stats['vacation_current_remaining']);

        if ($availableDays <= 0) {
            $this->setFeedback("No tienes días suficientes disponibles en tu cupo para aplicar esta sugerencia.", 'error');
            return;
        }

        $knownTypeIds = array_values(array_filter([$vacationType?->id, $personalType?->id]));
        $assignedCount = 0;
        foreach ($period as $dt) {
            $dtStr = $dt->format('Y-m-d');
            // Skip weekends (Saturday and Sunday)
            if ($dt->isWeekend()) continue;
            // Skip holidays
            if (isset($holidays[$dtStr])) continue;

            if ($assignedCount >= $availableDays) {
                break;
            }

            // Remove any existing event for this day (with splitting if multi-day)
            $existingDayEvents = Event::where('user_id', $targetUser->id)
                ->where('team_id', $team->id)
                ->whereDate('start', '<=', $dtStr)
                ->whereDate('end', '>=', $dtStr)
                ->where(function ($q) use ($knownTypeIds) {
                    if (!empty($knownTypeIds)) {
                        $q->whereIn('event_type_id', $knownTypeIds)
                          ->orWhereHas('eventType', function ($sub) {
                              $sub->where('name', 'like', '%Vacacion%')
                                  ->orWhere('name', 'like', '%Asuntos%')
                                  ->orWhere('name', 'like', '%Propios%')
                                  ->orWhere('name', 'like', '%Particular%');
                          });
                    } else {
                        $q->whereHas('eventType', function ($sub) {
                            $sub->where('name', 'like', '%Vacacion%')
                                ->orWhere('name', 'like', '%Asuntos%')
                                ->orWhere('name', 'like', '%Propios%')
                                ->orWhere('name', 'like', '%Particular%');
                        });
                    }
                })
                ->get();

            foreach ($existingDayEvents as $exEv) {
                $this->removeDayFromEvent($exEv, $dt);
            }

            $this->addDayWithAdjacentMerge($targetUser, $team, $typeToSet, $dt, $carryover, $desc);
            $assignedCount++;
        }

        $this->setFeedback("Se aplicó el puente/vacaciones: {$assignedCount} días laborables asignados.", 'success');
    }

    private function getTargetUser(): ?User
    {
        return User::with(['currentTeam', 'meta'])->find($this->selectedUserId);
    }

    private function getVacationEventType($team): ?EventType
    {
        return $team->eventTypes()
            ->where(function ($q) {
                $q->where('name', 'like', '%Vacacion%')
                  ->orWhere('name', 'like', '%Vacation%');
            })
            ->first()
            ?? EventType::where('name', 'like', '%Vacacion%')->first();
    }

    private function getPersonalEventType($team): ?EventType
    {
        return $team->eventTypes()
            ->where(function ($q) {
                $q->where('name', 'like', '%Asuntos%')
                  ->orWhere('name', 'like', '%Propios%')
                  ->orWhere('name', 'like', '%Particular%')
                  ->orWhere('name', 'like', '%Libre disposic%')
                  ->orWhere('name', 'like', '%Personal%');
            })
            ->first()
            ?? EventType::where('name', 'like', '%Asuntos%')
                ->orWhere('name', 'like', '%Propios%')
                ->first();
    }

    public function getHolidaysForYear(?int $year = null): array
    {
        $team = $this->getActiveTeam();
        if (!$team) return [];

        $targetYear = $year ?? $this->year;

        $rawHolidays = Holiday::where('team_id', $team->id)
            ->whereYear('date', $targetYear)
            ->get();

        $holidays = [];

        foreach ($rawHolidays as $h) {
            $c = Carbon::parse($h->date);
            $dateKey = $c->format('Y-m-d');

            $holidays[$dateKey] = [
                'id' => $h->id,
                'name' => $h->name,
                'date' => $dateKey,
                'is_transferred' => false,
            ];

            // Si el festivo cae en domingo (dayOfWeekIso = 7), se traslada automáticamente al lunes siguiente
            if ($c->dayOfWeekIso === 7) {
                $nextMonday = $c->copy()->addDay();
                $mondayKey = $nextMonday->format('Y-m-d');

                // Solo si el lunes no tiene ya otro festivo asignado expresamente
                if (!isset($holidays[$mondayKey])) {
                    $holidays[$mondayKey] = [
                        'id' => $h->id,
                        'name' => $h->name . ' (trasladado del domingo)',
                        'date' => $mondayKey,
                        'is_transferred' => true,
                    ];
                }
            }
        }

        return $holidays;
    }

    public function getDayMap(): array
    {
        $targetUser = $this->getTargetUser();
        $team = $this->getActiveTeam($targetUser);
        if (!$targetUser || !$team) return [];

        return $this->buildDayMapForYear($targetUser, $team, $this->year);
    }

    /**
     * Construye el mapa de días asignados (Y-m-d => metadata) para un usuario, equipo y año concretos.
     * Usado tanto por el renderizado del calendario como por el cálculo de remanentes entre años.
     */
    private function buildDayMapForYear(User $targetUser, \App\Models\Team $team, int $targetYear): array
    {
        $tz = $team->timezone ?? config('app.timezone');
        $holidays = $this->getHolidaysForYear($targetYear);
        $isNatural = ($targetUser->vacation_calculation_type === 'natural');
        $vacationType = $this->getVacationEventType($team);
        $personalType = $this->getPersonalEventType($team);
        $knownTypeIds = array_values(array_filter([$vacationType?->id, $personalType?->id]));

        $events = Event::with('eventType')
            ->where('user_id', $targetUser->id)
            ->where('team_id', $team->id)
            ->where(function ($q) use ($targetYear) {
                $q->whereYear('start', $targetYear)
                  ->orWhereYear('end', $targetYear);
            })
            ->where(function ($q) use ($knownTypeIds) {
                if (!empty($knownTypeIds)) {
                    $q->whereIn('event_type_id', $knownTypeIds)
                      ->orWhereHas('eventType', function ($sub) {
                          $sub->where('name', 'like', '%Vacacion%')
                              ->orWhere('name', 'like', '%Vacation%')
                              ->orWhere('name', 'like', '%Asuntos%')
                              ->orWhere('name', 'like', '%Propios%')
                              ->orWhere('name', 'like', '%Particular%')
                              ->orWhere('name', 'like', '%Libre disposic%');
                      });
                } else {
                    $q->whereHas('eventType', function ($sub) {
                        $sub->where('name', 'like', '%Vacacion%')
                            ->orWhere('name', 'like', '%Vacation%')
                            ->orWhere('name', 'like', '%Asuntos%')
                            ->orWhere('name', 'like', '%Propios%')
                            ->orWhere('name', 'like', '%Particular%')
                            ->orWhere('name', 'like', '%Libre disposic%');
                    });
                }
            })
            ->get();

        $map = [];

        foreach ($events as $event) {
            $typeName = $event->eventType ? mb_strtolower($event->eventType->name) : '';
            $isPersonal = ($personalType && (int) $event->event_type_id === (int) $personalType->id)
                || str_contains($typeName, 'asuntos')
                || str_contains($typeName, 'propios')
                || str_contains($typeName, 'particular')
                || str_contains($typeName, 'libre disposic');
            $isVacation = !$isPersonal && (
                ($vacationType && (int) $event->event_type_id === (int) $vacationType->id)
                || str_contains($typeName, 'vacacion')
                || str_contains($typeName, 'vacation')
            );
            $isCarryover = str_contains($event->observations ?? '', 'carryover:1') 
                || str_contains($event->description ?? '', (string)($targetYear - 1))
                || str_contains($event->observations ?? '', (string)($targetYear - 1));

            $hasTime = (strpos((string) $event->start, '00:00:00') === false);
            if ($hasTime) {
                $start = Carbon::parse($event->start, 'UTC')->setTimezone($tz);
                $end = $event->end ? Carbon::parse($event->end, 'UTC')->setTimezone($tz) : $start->copy();
            } else {
                $start = Carbon::parse($event->start);
                $end = $event->end ? Carbon::parse($event->end) : $start->copy();
            }

            if ($start->copy()->startOfDay()->gt($end->copy()->startOfDay())) {
                continue;
            }

            $period = CarbonPeriod::create(
                $start->format('Y-m-d'),
                $end->format('Y-m-d')
            );

            foreach ($period as $dt) {
                if ((int)$dt->year !== $targetYear) continue;

                $key = $dt->format('Y-m-d');

                // Asuntos propios siempre son días hábiles; las vacaciones también salvo que el trabajador
                // tenga configurado el modo de 30 días naturales.
                $excludeNonWorking = $isPersonal || ($isVacation && !$isNatural);
                if ($excludeNonWorking && ($dt->isWeekend() || isset($holidays[$key]))) {
                    continue;
                }

                $type = 'other';
                if ($isPersonal) {
                    $type = 'personal';
                } elseif ($isVacation) {
                    $type = $isCarryover ? 'vacation_previous' : 'vacation_current';
                }

                $map[$key] = [
                    'event_id' => $event->id,
                    'type' => $type,
                    'description' => $event->description,
                    'is_authorized' => (bool)$event->is_authorized,
                    'is_past' => $dt->isPast(),
                    'color' => $event->eventType?->color,
                ];
            }
        }

        return $map;
    }

    /**
     * Expand vacation days to include bridged weekends for workers with 30 natural days
     */
    private function expandNaturalVacationDays(array $vacationDates, int $year): array
    {
        $dates = array_keys($vacationDates);
        if (count($dates) <= 1) {
            return $vacationDates;
        }

        sort($dates);
        $first = Carbon::parse($dates[0]);
        $last = Carbon::parse(end($dates));

        if ($first->gt($last)) {
            return $vacationDates;
        }

        $span = CarbonPeriod::create($first, $last);
        $expanded = $vacationDates;

        foreach ($span as $dt) {
            if ((int)$dt->year !== $year) continue;
            $k = $dt->format('Y-m-d');
            if (isset($expanded[$k])) continue;

            // If it is a weekend, check if it's bridged by vacation on Friday and Monday
            if ($dt->isWeekend()) {
                $prevFriday = $dt->copy()->previous(Carbon::FRIDAY)->format('Y-m-d');
                $nextMonday = $dt->copy()->next(Carbon::MONDAY)->format('Y-m-d');

                if (isset($vacationDates[$prevFriday]) && isset($vacationDates[$nextMonday])) {
                    $expanded[$k] = true;
                }
            }
        }

        return $expanded;
    }

    public function computeStats(): array
    {
        $dayMap = $this->getDayMap();
        $holidays = $this->getHolidaysForYear();
        $targetUser = $this->getTargetUser();

        $isNatural = ($targetUser && $targetUser->vacation_calculation_type === 'natural');

        $vacationCurrentUsed = 0;
        $vacationCurrentPlanned = 0;
        $vacationPreviousUsed = 0;
        $vacationPreviousPlanned = 0;
        $personalUsed = 0;
        $personalPlanned = 0;

        $now = now()->startOfDay();

        // Separate vacation dates by category for accurate natural / working day counting
        $currentVacationDates = [];
        $previousVacationDates = [];

        foreach ($dayMap as $dateStr => $data) {
            $dt = Carbon::parse($dateStr);
            if ($data['type'] === 'vacation_current') {
                $currentVacationDates[$dateStr] = $dt->lt($now); // true if past/used
            } elseif ($data['type'] === 'vacation_previous') {
                $previousVacationDates[$dateStr] = $dt->lt($now);
            } elseif ($data['type'] === 'personal') {
                // Personal days (asuntos particulares) are ALWAYS working days (hábiles)
                if ($dt->isWeekend()) continue;
                if (isset($holidays[$dateStr])) continue;

                if ($dt->lt($now)) {
                    $personalUsed++;
                } else {
                    $personalPlanned++;
                }
            }
        }

        if ($isNatural) {
            // Expand current vacation with bridged weekends
            $expandedCurrent = $this->expandNaturalVacationDays($currentVacationDates, $this->year);
            foreach ($expandedCurrent as $dateStr => $val) {
                $dt = Carbon::parse($dateStr);
                $isPast = $dt->lt($now);
                if ($isPast) {
                    $vacationCurrentUsed++;
                } else {
                    $vacationCurrentPlanned++;
                }
            }

            // Expand previous year carryover vacation with bridged weekends
            $expandedPrevious = $this->expandNaturalVacationDays($previousVacationDates, $this->year);
            foreach ($expandedPrevious as $dateStr => $val) {
                $dt = Carbon::parse($dateStr);
                $isPast = $dt->lt($now);
                if ($isPast) {
                    $vacationPreviousUsed++;
                } else {
                    $vacationPreviousPlanned++;
                }
            }
        } else {
            // Working days quota: ignore weekends and official holidays
            foreach ($currentVacationDates as $dateStr => $isPast) {
                $dt = Carbon::parse($dateStr);
                if ($dt->isWeekend()) continue;
                if (isset($holidays[$dateStr])) continue;

                if ($isPast) {
                    $vacationCurrentUsed++;
                } else {
                    $vacationCurrentPlanned++;
                }
            }

            foreach ($previousVacationDates as $dateStr => $isPast) {
                $dt = Carbon::parse($dateStr);
                if ($dt->isWeekend()) continue;
                if (isset($holidays[$dateStr])) continue;

                if ($isPast) {
                    $vacationPreviousUsed++;
                } else {
                    $vacationPreviousPlanned++;
                }
            }
        }

        // Regla: Días disfrutados o planificados en enero del año siguiente (year + 1)
        // a cuenta del remanente del año actual ($this->year)
        $vacationTakenInNextYear = 0;
        $activeTeam = $this->getActiveTeam($targetUser);
        if ($targetUser && $activeTeam) {
            $nextYear = $this->year + 1;
            $tz = $activeTeam->timezone ?? config('app.timezone');
            $vacationType = $this->getVacationEventType($activeTeam);
            $nextYearEvents = Event::where('user_id', $targetUser->id)
                ->where('team_id', $activeTeam->id)
                ->whereYear('start', $nextYear)
                ->whereMonth('start', 1) // Solo en enero
                ->where(function ($q) use ($vacationType) {
                    if ($vacationType) {
                        $q->where('event_type_id', $vacationType->id)
                          ->orWhereHas('eventType', fn($sub) => $sub->where('name', 'like', '%Vacacion%')->orWhere('name', 'like', '%Vacation%'));
                    } else {
                        $q->whereHas('eventType', fn($sub) => $sub->where('name', 'like', '%Vacacion%')->orWhere('name', 'like', '%Vacation%'));
                    }
                })
                ->where(function ($q) {
                    $q->where('observations', 'like', '%carryover:1%')
                      ->orWhere('description', 'like', '%(' . $this->year . ')%')
                      ->orWhere('observations', 'like', '%(' . $this->year . ')%');
                })
                ->get();

            $nextYearHolidays = $this->getHolidaysForYear($nextYear);

            $countedNextYearDates = [];
            foreach ($nextYearEvents as $ev) {
                $hasTime = (strpos((string) $ev->start, '00:00:00') === false);
                if ($hasTime) {
                    $startNext = Carbon::parse($ev->start, 'UTC')->setTimezone($tz);
                    $endNext = $ev->end ? Carbon::parse($ev->end, 'UTC')->setTimezone($tz) : $startNext->copy();
                } else {
                    $startNext = Carbon::parse($ev->start);
                    $endNext = $ev->end ? Carbon::parse($ev->end) : $startNext->copy();
                }

                if ($startNext->copy()->startOfDay()->gt($endNext->copy()->startOfDay())) {
                    continue;
                }

                $period = CarbonPeriod::create($startNext->format('Y-m-d'), $endNext->format('Y-m-d'));
                foreach ($period as $dtNext) {
                    if ((int)$dtNext->year !== $nextYear || (int)$dtNext->month !== 1) continue;
                    $k = $dtNext->format('Y-m-d');
                    $countedNextYearDates[$k] = true;
                }
            }

            if ($isNatural) {
                $countedNextYearDates = $this->expandNaturalVacationDays($countedNextYearDates, $nextYear);
                $vacationTakenInNextYear = count($countedNextYearDates);
            } else {
                foreach (array_keys($countedNextYearDates) as $k) {
                    $dtNext = Carbon::parse($k);
                    if ($dtNext->isWeekend()) continue;
                    if (isset($nextYearHolidays[$k])) continue;
                    $vacationTakenInNextYear++;
                }
            }
        }

        // Sumar al total consumido/planificado del año en curso los días imputados en enero de N+1
        $totalVacationCurrentAccounted = $vacationCurrentUsed + $vacationCurrentPlanned + $vacationTakenInNextYear;

        return [
            'vacation_current_used' => $vacationCurrentUsed,
            'vacation_current_planned' => $vacationCurrentPlanned,
            'vacation_current_next_year_carryover' => $vacationTakenInNextYear,
            'vacation_current_total' => $totalVacationCurrentAccounted,
            'vacation_current_remaining' => max(0, $this->vacationQuotaCurrent - $totalVacationCurrentAccounted),

            'vacation_previous_used' => $vacationPreviousUsed,
            'vacation_previous_planned' => $vacationPreviousPlanned,
            'vacation_previous_total' => $vacationPreviousUsed + $vacationPreviousPlanned,
            'vacation_previous_remaining' => max(0, $this->vacationQuotaPrevious - ($vacationPreviousUsed + $vacationPreviousPlanned)),

            'personal_used' => $personalUsed,
            'personal_planned' => $personalPlanned,
            'personal_total' => $personalUsed + $personalPlanned,
            'personal_remaining' => max(0, $this->personalQuota - ($personalUsed + $personalPlanned)),
        ];
    }

    /**
     * Smart vacation optimization assistant
     * Detects long weekends, bridge opportunities (puentes), and low-cost consecutive breaks
     */
    public function getOptimizationSuggestions(): array
    {
        $holidays = $this->getHolidaysForYear();
        $suggestions = [];

        // Check each holiday and see if it can form a bridge with 1 or 2 days of vacation/personal leave
        foreach ($holidays as $dateStr => $holiday) {
            $hDate = Carbon::parse($dateStr);
            $dayOfWeek = $hDate->dayOfWeek; // 1 = Monday, 5 = Friday

            // Opportunity: Holiday on Tuesday (2) -> Monday bridge (1 day spent for 4 off)
            if ($dayOfWeek === 2) {
                $bridgeDate = $hDate->copy()->subDay();
                $suggestions[] = [
                    'title' => "Puente de {$holiday['name']}",
                    'description' => "Pidiendo el lunes {$bridgeDate->format('d/m')}, consigues 4 días seguidos (del sábado {$bridgeDate->copy()->subDays(2)->format('d/m')} al martes {$hDate->format('d/m')}).",
                    'days_needed' => 1,
                    'days_off' => 4,
                    'start' => $bridgeDate->format('Y-m-d'),
                    'end' => $bridgeDate->format('Y-m-d'),
                    'multiplier' => '4x rendimiento',
                ];
            }

            // Opportunity: Holiday on Thursday (4) -> Friday bridge (1 day spent for 4 off)
            if ($dayOfWeek === 4) {
                $bridgeDate = $hDate->copy()->addDay();
                $suggestions[] = [
                    'title' => "Puente de {$holiday['name']}",
                    'description' => "Pidiendo el viernes {$bridgeDate->format('d/m')}, consigues 4 días seguidos (del jueves {$hDate->format('d/m')} al domingo {$bridgeDate->copy()->addDays(2)->format('d/m')}).",
                    'days_needed' => 1,
                    'days_off' => 4,
                    'start' => $bridgeDate->format('Y-m-d'),
                    'end' => $bridgeDate->format('Y-m-d'),
                    'multiplier' => '4x rendimiento',
                ];
            }

            // Opportunity: Holiday on Wednesday (3) -> 2 days needed for 5 days off
            if ($dayOfWeek === 3) {
                $mon = $hDate->copy()->subDays(2);
                $tue = $hDate->copy()->subDay();
                $suggestions[] = [
                    'title' => "Superpuente de {$holiday['name']} (Opción A)",
                    'description' => "Pidiendo lunes {$mon->format('d/m')} y martes {$tue->format('d/m')}, disfrutas de 5 días seguidos.",
                    'days_needed' => 2,
                    'days_off' => 5,
                    'start' => $mon->format('Y-m-d'),
                    'end' => $tue->format('Y-m-d'),
                    'multiplier' => '2.5x rendimiento',
                ];
            }
        }

        // Easter / Semana Santa suggestion (assume March or April)
        // Christmas & New Year break suggestion
        $xmas = Carbon::create($this->year, 12, 25);
        if ($xmas->isWeekday()) {
            $suggestions[] = [
                'title' => 'Campaña Navideña / Fin de Año',
                'description' => "Pidiendo los días laborables entre Navidad y Año Nuevo puedes disfrutar de hasta 10 días consecutivos de descanso.",
                'days_needed' => 3,
                'days_off' => 10,
                'start' => Carbon::create($this->year, 12, 26)->format('Y-m-d'),
                'end' => Carbon::create($this->year, 12, 31)->format('Y-m-d'),
                'multiplier' => '3.3x rendimiento',
            ];
        }

        return $suggestions;
    }

    public function render()
    {
        $currentUser = Auth::user();
        $canManageUsers = $currentUser->is_admin || $currentUser->isTeamAdmin() || $currentUser->isInspector();
        
        $teamWorkers = [];
        if ($canManageUsers && $currentUser->currentTeam) {
            $teamWorkers = $currentUser->currentTeam->allUsers()->sortBy(function ($u) {
                return mb_strtolower(trim(($u->family_name1 ?? '') . ' ' . $u->name));
            });
        }

        $targetUser = $this->getTargetUser();
        $activeTeam = $this->getActiveTeam($targetUser);
        $allowsPersonalDays = $activeTeam ? $activeTeam->allowsPersonalDays() : false;
        $personalBalance = null;
        if ($targetUser && $allowsPersonalDays) {
            $service = app(PersonalDaysService::class);
            $personalBalance = $service->syncBalanceForYear($targetUser, $this->year, $activeTeam?->id);
        }

        return view('livewire.annual-vacation-calendar', [
            'canManageUsers' => $canManageUsers,
            'teamWorkers' => $teamWorkers,
            'holidays' => $this->getHolidaysForYear(),
            'dayMap' => $this->getDayMap(),
            'stats' => $this->computeStats(),
            'suggestions' => $this->getOptimizationSuggestions(),
            'targetUser' => $targetUser,
            'personalBalance' => $personalBalance,
            'teamColors' => $this->resolveTeamColors($activeTeam),
            'allowsPersonalDays' => $allowsPersonalDays,
        ]);
    }
}
