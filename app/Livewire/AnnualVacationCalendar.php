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
    // Options: 'toggle_vacation_current', 'toggle_vacation_previous', 'toggle_personal', 'clear'
    public string $currentTool = 'toggle_vacation_current';

    // Annual quotas
    public int $vacationQuotaCurrent = 22;
    public int $vacationQuotaPrevious = 0;
    public int $personalQuota = 6;

    // Toast / feedback message
    public ?string $feedbackMessage = null;
    public ?string $feedbackType = 'success'; // success, error, info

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
        // Priority 1: user_meta 'vacation_carryover_{year}' if explicitly set/saved
        // Priority 2: calculate actual remaining vacation days from the previous year
        $carryoverMeta = $user->meta->where('meta_key', 'vacation_carryover_' . $this->year)->first();
        if ($carryoverMeta !== null) {
            $this->vacationQuotaPrevious = (int) $carryoverMeta->meta_value;
        } else {
            $this->vacationQuotaPrevious = $this->calculatePreviousYearUnusedVacations($user, $this->year - 1);
        }

        // Personal days quota from TREBEP calculation engine & balance ledger
        $service = app(PersonalDaysService::class);
        $balance = $service->syncBalanceForYear($user, $this->year);
        $this->personalQuota = $balance->total_allocated;
    }

    /**
     * Calculates the unused vacation days from the previous year
     */
    public function calculatePreviousYearUnusedVacations(User $user, int $prevYear): int
    {
        $quota = $user->getVacationDaysLimit();

        if (!$user->currentTeam) {
            return 0;
        }

        $holidays = $this->getHolidaysForYear($prevYear);
        $tz = $user->currentTeam->timezone ?? config('app.timezone');
        $isNatural = ($user->vacation_calculation_type === 'natural');

        $events = Event::with('eventType')
            ->where('user_id', $user->id)
            ->where('team_id', $user->currentTeam->id)
            ->where(function ($q) use ($prevYear) {
                $q->whereYear('start', $prevYear)
                  ->orWhereYear('end', $prevYear);
            })
            ->whereHas('eventType', function ($q) {
                $q->where('name', 'like', '%Vacaciones%');
            })
            ->get();

        $countedDates = [];

        foreach ($events as $event) {
            // Only count current-year vacations for that previous year (not carryovers from 2 years ago)
            $isCarryover = str_contains($event->observations ?? '', 'carryover:1') 
                || str_contains($event->description ?? '', (string)($prevYear - 1))
                || str_contains($event->observations ?? '', (string)($prevYear - 1));
            if ($isCarryover) continue;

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
                if ((int)$dt->year !== $prevYear) continue;
                $dateKey = $dt->format('Y-m-d');
                $countedDates[$dateKey] = true;
            }
        }

        if ($isNatural) {
            $countedDates = $this->expandNaturalVacationDays($countedDates, $prevYear);
            $usedDays = count($countedDates);
        } else {
            $usedDays = 0;
            foreach (array_keys($countedDates) as $dateKey) {
                $dt = Carbon::parse($dateKey);
                if ($dt->isWeekend()) continue;
                if (isset($holidays[$dateKey])) continue;
                $usedDays++;
            }
        }

        return max(0, $quota - $usedDays);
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
        $this->currentTool = $tool;
    }

    public function saveQuotas(int $currentVacation, int $previousVacation, int $personal)
    {
        $currentUser = Auth::user();
        if (!($currentUser->is_admin || $currentUser->isTeamAdmin())) {
            $this->feedbackMessage = 'No tienes permisos para modificar los cupos anuales.';
            $this->feedbackType = 'error';
            return;
        }

        $user = $this->getTargetUser();
        if (!$user) return;

        $user->vacation_working_days = $currentVacation;
        $user->save();

        $user->meta()->updateOrCreate(
            ['meta_key' => 'vacation_carryover_' . $this->year],
            ['meta_value' => (string) $previousVacation]
        );

        $user->meta()->updateOrCreate(
            ['meta_key' => 'personal_days_quota_' . $this->year],
            ['meta_value' => (string) $personal]
        );

        $this->loadUserQuotas();
        $this->feedbackMessage = 'Cupos anuales actualizados correctamente.';
        $this->feedbackType = 'success';
    }

    /**
     * Handle single day click on the calendar
     */
    public function handleDayClick(string $dateString)
    {
        $currentUser = Auth::user();
        $targetUser = $this->getTargetUser();

        if (!$targetUser || !$targetUser->currentTeam) {
            return;
        }

        // Permission check: user themselves or team admin / global admin
        $canEdit = $currentUser->id === $targetUser->id || $currentUser->is_admin || $currentUser->isTeamAdmin($targetUser->currentTeam);
        if (!$canEdit) {
            $this->feedbackMessage = 'No tienes permiso para modificar eventos de este usuario.';
            $this->feedbackType = 'error';
            return;
        }

        $date = Carbon::parse($dateString);
        $team = $targetUser->currentTeam;
        $holidays = $this->getHolidaysForYear();

        // Si el usuario intenta asignar sobre un fin de semana o festivo oficial (a menos que use la herramienta clear)
        if ($this->currentTool !== 'clear') {
            if ($date->isWeekend()) {
                $this->feedbackMessage = 'No se pueden asignar vacaciones o asuntos propios en fines de semana (sábados y domingos).';
                $this->feedbackType = 'error';
                return;
            }

            if (isset($holidays[$date->format('Y-m-d')])) {
                $hInfo = $holidays[$date->format('Y-m-d')];
                $this->feedbackMessage = 'No se pueden asignar vacaciones o asuntos propios en días festivos (' . $hInfo['name'] . ').';
                $this->feedbackType = 'error';
                return;
            }
        }

        // Restriction: Previous year carryover vacation can ONLY be taken in January (Month 1)
        if ($this->currentTool === 'toggle_vacation_previous' && (int)$date->month !== 1) {
            $this->feedbackMessage = 'Los días de remanente de vacaciones del año anterior solo pueden disfrutarse durante el primer mes (enero).';
            $this->feedbackType = 'error';
            return;
        }

        // Restriction: Cannot take previous year carryover if there are no remaining days from that year
        if ($this->currentTool === 'toggle_vacation_previous' && $this->vacationQuotaPrevious <= 0) {
            $this->feedbackMessage = 'No dispones de días de remanente de vacaciones pendientes del año anterior (' . ($this->year - 1) . ').';
            $this->feedbackType = 'error';
            return;
        }

        // Retrieve existing vacation / personal day events overlapping this date
        $existingEvents = Event::where('user_id', $targetUser->id)
            ->where('team_id', $team->id)
            ->whereDate('start', '<=', $date->format('Y-m-d'))
            ->whereDate('end', '>=', $date->format('Y-m-d'))
            ->whereHas('eventType', function ($q) {
                $q->where('name', 'like', '%Vacaciones%')
                  ->orWhere('name', 'like', '%Asuntos%');
            })
            ->get();

        if ($this->currentTool === 'clear') {
            if ($existingEvents->isNotEmpty()) {
                foreach ($existingEvents as $ev) {
                    $ev->delete();
                }
                $this->feedbackMessage = "Día {$date->format('d/m/Y')} limpiado.";
                $this->feedbackType = 'info';
            }
            return;
        }

        // Determine destination event type & carryover metadata
        $vacationType = $this->getVacationEventType($team);
        $personalType = $this->getPersonalEventType($team);

        if ($this->currentTool === 'toggle_personal') {
            $typeToSet = $personalType;
            $carryover = false;
            $desc = 'Asuntos Propios';
        } elseif ($this->currentTool === 'toggle_vacation_previous') {
            $typeToSet = $vacationType;
            $carryover = true;
            $desc = 'Vacaciones (' . ($this->year - 1) . ')';
        } else { // toggle_vacation_current
            $typeToSet = $vacationType;
            $carryover = false;
            $desc = 'Vacaciones (' . $this->year . ')';
        }

        if (!$typeToSet) {
            $this->feedbackMessage = 'No se encontró el tipo de evento correspondiente en el equipo.';
            $this->feedbackType = 'error';
            return;
        }

        // If there's already an event of the same type on this exact day, toggle off (delete / split)
        $sameDayEvent = $existingEvents->first(function ($ev) use ($typeToSet, $carryover) {
            $evCarryover = str_contains($ev->observations ?? '', 'carryover:1') || str_contains($ev->description ?? '', (string)($this->year - 1));
            return $ev->event_type_id === $typeToSet->id && $evCarryover === $carryover;
        });

        if ($sameDayEvent) {
            $this->removeDayFromEvent($sameDayEvent, $date);
            $this->feedbackMessage = "Eliminada asignación del {$date->format('d/m/Y')}.";
            $this->feedbackType = 'info';
            return;
        }

        // Validación estricta de cupos antes de añadir un nuevo día:
        $stats = $this->stats;
        if ($this->currentTool === 'toggle_vacation_current') {
            if ($stats['vacation_current_remaining'] <= 0) {
                $this->feedbackMessage = "Has alcanzado el límite máximo de vacaciones para este año ({$this->vacationQuotaCurrent} días). No puedes planificar más.";
                $this->feedbackType = 'error';
                return;
            }
        } elseif ($this->currentTool === 'toggle_vacation_previous') {
            if ($stats['vacation_previous_remaining'] <= 0) {
                $this->feedbackMessage = "Has consumido todo el remanente disponible del año anterior ({$this->vacationQuotaPrevious} días).";
                $this->feedbackType = 'error';
                return;
            }
        } elseif ($this->currentTool === 'toggle_personal') {
            if ($stats['personal_remaining'] <= 0) {
                $this->feedbackMessage = "Has alcanzado el cupo máximo de días de asuntos particulares ({$this->personalQuota} días).";
                $this->feedbackType = 'error';
                return;
            }
        }

        // Delete any conflicting vacation/personal events on this exact date first
        foreach ($existingEvents as $ev) {
            $this->removeDayFromEvent($ev, $date);
        }

        // Add day with adjacent merging
        $this->addDayWithAdjacentMerge($targetUser, $team, $typeToSet, $date, $carryover, $desc);

        $this->feedbackMessage = "{$desc} asignado el {$date->format('d/m/Y')}.";
        $this->feedbackType = 'success';
    }

    /**
     * Remove a single day from an event (splits or shrinks if multi-day, deletes if single day)
     */
    private function removeDayFromEvent(Event $event, Carbon $date): void
    {
        $evStart = Carbon::parse($event->start, 'UTC')->startOfDay();
        $evEnd = Carbon::parse($event->end, 'UTC')->startOfDay();
        $targetDate = $date->copy()->startOfDay();

        if ($evStart->eq($evEnd) || ($evStart->eq($targetDate) && $evEnd->eq($targetDate))) {
            $event->delete();
            return;
        }

        if ($targetDate->eq($evStart)) {
            // Target is first day: shrink start
            $event->start = $evStart->addDay()->format('Y-m-d 00:00:00');
            $event->save();
        } elseif ($targetDate->eq($evEnd)) {
            // Target is last day: shrink end
            $event->end = $evEnd->subDay()->format('Y-m-d 00:00:00');
            $event->save();
        } elseif ($targetDate->gt($evStart) && $targetDate->lt($evEnd)) {
            // Target is in the middle: split into two events
            $origEnd = $evEnd->copy();
            
            // First chunk ends day before targetDate
            $event->end = $targetDate->copy()->subDay()->format('Y-m-d 00:00:00');
            $event->save();

            // Second chunk starts day after targetDate
            Event::create([
                'user_id' => $event->user_id,
                'team_id' => $event->team_id,
                'event_type_id' => $event->event_type_id,
                'start' => $targetDate->copy()->addDay()->format('Y-m-d 00:00:00'),
                'end' => $origEnd->format('Y-m-d 00:00:00'),
                'description' => $event->description,
                'observations' => $event->observations,
                'is_open' => false,
                'is_authorized' => $event->is_authorized,
                'is_exceptional' => $event->is_exceptional,
            ]);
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

        $team = $targetUser->currentTeam;
        $vacationType = $this->getVacationEventType($team);
        $personalType = $this->getPersonalEventType($team);

        $period = CarbonPeriod::create($startDate, $endDate);
        $holidays = $this->getHolidaysForYear();

        $typeToSet = $toolType === 'toggle_personal' ? $personalType : $vacationType;
        $carryover = $toolType === 'toggle_vacation_previous';
        $desc = $toolType === 'toggle_personal' ? 'Asuntos Propios' : ($carryover ? 'Vacaciones (' . ($this->year - 1) . ')' : 'Vacaciones (' . $this->year . ')');

        $stats = $this->stats;
        $availableDays = $toolType === 'toggle_personal' 
            ? $stats['personal_remaining'] 
            : ($carryover ? $stats['vacation_previous_remaining'] : $stats['vacation_current_remaining']);

        if ($availableDays <= 0) {
            $this->feedbackMessage = "No tienes días suficientes disponibles en tu cupo para aplicar esta sugerencia.";
            $this->feedbackType = 'error';
            return;
        }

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
                ->whereHas('eventType', function ($q) {
                    $q->where('name', 'like', '%Vacaciones%')
                      ->orWhere('name', 'like', '%Asuntos%');
                })
                ->get();

            foreach ($existingDayEvents as $exEv) {
                $this->removeDayFromEvent($exEv, $dt);
            }

            $this->addDayWithAdjacentMerge($targetUser, $team, $typeToSet, $dt, $carryover, $desc);
            $assignedCount++;
        }

        $this->feedbackMessage = "Se aplicó el puente/vacaciones: {$assignedCount} días laborables asignados.";
        $this->feedbackType = 'success';
    }

    private function getTargetUser(): ?User
    {
        return User::with(['currentTeam', 'meta'])->find($this->selectedUserId);
    }

    private function getVacationEventType($team): ?EventType
    {
        return $team->eventTypes()
            ->where('name', 'like', '%Vacaciones%')
            ->first() ?? EventType::where('name', 'like', '%Vacaciones%')->first();
    }

    private function getPersonalEventType($team): ?EventType
    {
        return $team->eventTypes()
            ->where(function ($q) {
                $q->where('name', 'like', '%Asuntos%')
                  ->orWhere('name', 'like', '%Propios%');
            })
            ->first() ?? EventType::where('name', 'like', '%Asuntos%')->first();
    }

    public function getHolidaysForYear(?int $year = null): array
    {
        $targetUser = $this->getTargetUser();
        if (!$targetUser || !$targetUser->currentTeam) return [];

        $targetYear = $year ?? $this->year;

        $rawHolidays = Holiday::where('team_id', $targetUser->currentTeam->id)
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
        if (!$targetUser || !$targetUser->currentTeam) return [];

        $tz = $targetUser->currentTeam->timezone ?? config('app.timezone');

        $events = Event::with('eventType')
            ->where('user_id', $targetUser->id)
            ->where('team_id', $targetUser->currentTeam->id)
            ->where(function ($q) {
                $q->whereYear('start', $this->year)
                  ->orWhereYear('end', $this->year);
            })
            ->whereHas('eventType', function ($q) {
                $q->where('name', 'like', '%Vacaciones%')
                  ->orWhere('name', 'like', '%Asuntos%');
            })
            ->get();

        $map = [];

        foreach ($events as $event) {
            $typeName = $event->eventType ? strtolower($event->eventType->name) : '';
            $isPersonal = str_contains($typeName, 'asuntos') || str_contains($typeName, 'propios');
            $isVacation = str_contains($typeName, 'vacaciones');
            $isCarryover = str_contains($event->observations ?? '', 'carryover:1') 
                || str_contains($event->description ?? '', (string)($this->year - 1))
                || str_contains($event->observations ?? '', (string)($this->year - 1));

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
                if ((int)$dt->year !== $this->year) continue;

                $key = $dt->format('Y-m-d');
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

    public function getStatsProperty(): array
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
        if ($targetUser && $targetUser->currentTeam) {
            $nextYear = $this->year + 1;
            $tz = $targetUser->currentTeam->timezone ?? config('app.timezone');
            $nextYearEvents = Event::where('user_id', $targetUser->id)
                ->where('team_id', $targetUser->currentTeam->id)
                ->whereYear('start', $nextYear)
                ->whereMonth('start', 1) // Solo en enero
                ->where(function ($q) {
                    $q->where('observations', 'like', '%carryover:1%')
                      ->orWhere('description', 'like', '%(' . $this->year . ')%')
                      ->orWhere('observations', 'like', '%(' . $this->year . ')%');
                })
                ->get();

            $nextYearHolidays = $this->getHolidaysForYear($nextYear);

            $countedNextYearDates = [];
            foreach ($nextYearEvents as $ev) {
                $hasTime = (strpos($ev->start, '00:00:00') === false);
                if ($hasTime) {
                    $startNext = Carbon::parse($ev->start, 'UTC')->setTimezone($tz);
                    $endNext = Carbon::parse($ev->end, 'UTC')->setTimezone($tz);
                } else {
                    $startNext = Carbon::parse($ev->start);
                    $endNext = Carbon::parse($ev->end);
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
    public function getOptimizationSuggestionsProperty(): array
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
        $personalBalance = null;
        if ($targetUser) {
            $service = app(PersonalDaysService::class);
            $personalBalance = $service->syncBalanceForYear($targetUser, $this->year);
        }

        return view('livewire.annual-vacation-calendar', [
            'canManageUsers' => $canManageUsers,
            'teamWorkers' => $teamWorkers,
            'holidays' => $this->getHolidaysForYear(),
            'dayMap' => $this->getDayMap(),
            'stats' => $this->stats,
            'suggestions' => $this->optimizationSuggestions,
            'targetUser' => $targetUser,
            'personalBalance' => $personalBalance,
        ]);
    }
}
