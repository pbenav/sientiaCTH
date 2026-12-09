<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Services;

use App\Models\Event;
use App\Models\EventType;
use App\Models\Holiday;
use App\Models\Team;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class AnnualLeaveRequestService
{
    public const TYPE_LABELS = [
        'vacation_current'  => 'Vacaciones',
        'vacation_previous' => 'Vacaciones (remanente año anterior)',
        'personal'          => 'Asuntos propios',
    ];

    /**
     * Recopila los días de vacaciones y asuntos propios de un usuario entre dos fechas (ambas inclusive),
     * respetando festivos locales/nacionales y el modo de cálculo (hábiles vs naturales).
     */
    public function collectLeaveDaysInRange(
        User $targetUser,
        Team $team,
        Carbon $from,
        Carbon $to,
        string $typesFilter = 'all'
    ): array {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        $tz = $team->timezone ?? config('app.timezone');
        $isNatural = ($targetUser->vacation_calculation_type === 'natural');

        $vacationType = $this->getVacationEventType($team);
        $personalType = $this->getPersonalEventType($team);
        $knownTypeIds = array_values(array_filter([$vacationType?->id, $personalType?->id]));

        $holidays = $this->getHolidaysBetween($team->id, $from, $to);

        $events = Event::with('eventType')
            ->where('user_id', $targetUser->id)
            ->where('team_id', $team->id)
            ->where('start', '<=', $to->copy()->endOfDay()->toDateTimeString())
            ->where(function ($q) use ($from) {
                $q->where('end', '>=', $from->copy()->startOfDay()->toDateTimeString())
                  ->orWhere(function ($q2) use ($from) {
                      $q2->whereNull('end')->where('start', '>=', $from->copy()->startOfDay()->toDateTimeString());
                  });
            })
            ->where(function ($q) use ($knownTypeIds) {
                if (!empty($knownTypeIds)) {
                    $q->whereIn('event_type_id', $knownTypeIds)
                      ->orWhereHas('eventType', function ($sub) {
                          $this->applyLeaveTypeNameFilter($sub);
                      });
                } else {
                    $q->whereHas('eventType', function ($sub) {
                        $this->applyLeaveTypeNameFilter($sub);
                    });
                }
            })
            ->orderBy('start')
            ->get();

        $daysByDate = [];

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

            if (!$isPersonal && !$isVacation) {
                continue;
            }
            if ($typesFilter === 'vacation' && !$isVacation) {
                continue;
            }
            if ($typesFilter === 'personal' && !$isPersonal) {
                continue;
            }

            $hasTime = (strpos((string) $event->start, '00:00:00') === false);
            if ($hasTime) {
                $start = Carbon::parse($event->start, 'UTC')->setTimezone($tz)->startOfDay();
                $end = $event->end ? Carbon::parse($event->end, 'UTC')->setTimezone($tz)->startOfDay() : $start->copy();
            } else {
                $start = Carbon::parse($event->start)->startOfDay();
                $end = $event->end ? Carbon::parse($event->end)->startOfDay() : $start->copy();
            }

            if ($start->gt($end)) {
                continue;
            }

            $clampedStart = $start->lt($from) ? $from->copy() : $start;
            $clampedEnd = $end->gt($to) ? $to->copy() : $end;
            if ($clampedStart->gt($clampedEnd)) {
                continue;
            }

            $prevYear = (string) ($clampedStart->year - 1);
            $isCarryover = $isVacation && (
                str_contains($event->observations ?? '', 'carryover:1')
                || str_contains($event->description ?? '', $prevYear)
                || str_contains($event->observations ?? '', $prevYear)
            );

            $type = $isPersonal ? 'personal' : ($isCarryover ? 'vacation_previous' : 'vacation_current');

            foreach (CarbonPeriod::create($clampedStart, $clampedEnd) as $dt) {
                $key = $dt->format('Y-m-d');
                $excludeNonWorking = $isPersonal || ($isVacation && !$isNatural);
                if ($excludeNonWorking && ($dt->isWeekend() || isset($holidays[$key]))) {
                    continue;
                }

                $daysByDate[$key] = [
                    'date'          => $key,
                    'formatted'     => $dt->format('d/m/Y'),
                    'weekday'       => ucfirst($dt->locale('es')->isoFormat('dddd')),
                    'type'          => $type,
                    'type_label'    => self::TYPE_LABELS[$type] ?? 'Permiso',
                    'is_authorized' => (bool) $event->is_authorized,
                    'description'   => $event->description,
                ];
            }
        }

        ksort($daysByDate);
        $allDays = array_values($daysByDate);

        $vacationCurrent = array_values(array_filter($allDays, fn ($d) => $d['type'] === 'vacation_current'));
        $vacationPrevious = array_values(array_filter($allDays, fn ($d) => $d['type'] === 'vacation_previous'));
        $personalDays = array_values(array_filter($allDays, fn ($d) => $d['type'] === 'personal'));

        $vacationAll = array_values(array_filter($allDays, fn ($d) => in_array($d['type'], ['vacation_current', 'vacation_previous'], true)));

        return [
            'from'                   => $from,
            'to'                     => $to,
            'all_days'               => $allDays,
            'vacation_current_days'  => $vacationCurrent,
            'vacation_previous_days' => $vacationPrevious,
            'personal_days'          => $personalDays,
            'vacation_ranges'        => $this->groupConsecutiveDays($vacationAll),
            'personal_ranges'        => $this->groupConsecutiveDays($personalDays),
            'counts'                 => [
                'vacation_current'  => count($vacationCurrent),
                'vacation_previous' => count($vacationPrevious),
                'vacation_total'    => count($vacationAll),
                'personal'          => count($personalDays),
                'total'             => count($allDays),
            ],
        ];
    }

    /**
     * Genera un texto plano estructurado listo para pegar en una instancia electrónica.
     */
    public function formatInstanceText(User $targetUser, Team $team, array $summary, ?string $observations = null): string
    {
        $fullName = trim(($targetUser->name ?? '') . ' ' . ($targetUser->family_name1 ?? '') . ' ' . ($targetUser->family_name2 ?? ''));
        $lines = [];
        $lines[] = 'SOLICITUD DE VACACIONES Y ASUNTOS PROPIOS';
        $lines[] = 'Solicitante: ' . $fullName . ($targetUser->dni ? ' (DNI/NIF: ' . $targetUser->dni . ')' : '');
        $lines[] = 'Departamento / Equipo: ' . $team->name;
        $lines[] = 'Periodo consultado: del ' . $summary['from']->format('d/m/Y') . ' al ' . $summary['to']->format('d/m/Y');
        $lines[] = '';

        if ($summary['counts']['vacation_total'] > 0) {
            $lines[] = 'VACACIONES (' . $summary['counts']['vacation_total'] . ' día(s)):';
            foreach ($summary['vacation_ranges'] as $r) {
                $rangeText = $r['start'] === $r['end']
                    ? '- ' . $r['start'] . ' (1 día)'
                    : '- Del ' . $r['start'] . ' al ' . $r['end'] . ' (' . $r['days'] . ' días)';
                if ($r['type'] === 'vacation_previous') {
                    $rangeText .= ' [Remanente año anterior]';
                }
                $lines[] = $rangeText;
            }
            $lines[] = 'Fechas exactas: ' . implode(', ', array_map(
                fn ($d) => $d['formatted'],
                array_merge($summary['vacation_previous_days'], $summary['vacation_current_days'])
            ));
            $lines[] = '';
        }

        if ($summary['counts']['personal'] > 0) {
            $lines[] = 'ASUNTOS PROPIOS (' . $summary['counts']['personal'] . ' día(s)):';
            foreach ($summary['personal_ranges'] as $r) {
                $lines[] = $r['start'] === $r['end']
                    ? '- ' . $r['start'] . ' (1 día)'
                    : '- Del ' . $r['start'] . ' al ' . $r['end'] . ' (' . $r['days'] . ' días)';
            }
            $lines[] = 'Fechas exactas: ' . implode(', ', array_map(fn ($d) => $d['formatted'], $summary['personal_days']));
            $lines[] = '';
        }

        if ($summary['counts']['total'] === 0) {
            $lines[] = 'No constan días de vacaciones ni de asuntos propios en el periodo indicado.';
            $lines[] = '';
        }

        $lines[] = 'Total días solicitados: ' . $summary['counts']['total'];
        if (!empty($observations)) {
            $lines[] = 'Observaciones: ' . trim($observations);
        }

        return implode("\n", $lines);
    }

    protected function groupConsecutiveDays(array $days): array
    {
        if (empty($days)) {
            return [];
        }

        $ranges = [];
        $current = null;

        foreach ($days as $day) {
            $dt = Carbon::createFromFormat('Y-m-d', $day['date']);
            if ($current === null) {
                $current = [
                    'start_dt' => $dt,
                    'end_dt'   => $dt,
                    'start'    => $day['formatted'],
                    'end'      => $day['formatted'],
                    'days'     => 1,
                    'type'     => $day['type'],
                ];
                continue;
            }

            $isNextDay = $current['end_dt']->copy()->addDay()->isSameDay($dt);
            $sameType = $current['type'] === $day['type'];

            if ($isNextDay && $sameType) {
                $current['end_dt'] = $dt;
                $current['end'] = $day['formatted'];
                $current['days']++;
            } else {
                unset($current['start_dt'], $current['end_dt']);
                $ranges[] = $current;
                $current = [
                    'start_dt' => $dt,
                    'end_dt'   => $dt,
                    'start'    => $day['formatted'],
                    'end'      => $day['formatted'],
                    'days'     => 1,
                    'type'     => $day['type'],
                ];
            }
        }

        if ($current !== null) {
            unset($current['start_dt'], $current['end_dt']);
            $ranges[] = $current;
        }

        return $ranges;
    }

    protected function getHolidaysBetween(int $teamId, Carbon $from, Carbon $to): array
    {
        $rows = Holiday::where('team_id', $teamId)
            ->whereBetween('date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->get();

        $holidays = [];
        foreach ($rows as $h) {
            $holidays[Carbon::parse($h->date)->format('Y-m-d')] = $h->name;
        }
        return $holidays;
    }

    protected function applyLeaveTypeNameFilter($query): void
    {
        $query->where('name', 'like', '%Vacacion%')
            ->orWhere('name', 'like', '%Vacation%')
            ->orWhere('name', 'like', '%Asuntos%')
            ->orWhere('name', 'like', '%Propios%')
            ->orWhere('name', 'like', '%Particular%')
            ->orWhere('name', 'like', '%Libre disposic%');
    }

    protected function getVacationEventType(Team $team): ?EventType
    {
        return $team->eventTypes()
            ->where(function ($q) {
                $q->where('name', 'like', '%Vacacion%')
                  ->orWhere('name', 'like', '%Vacation%');
            })
            ->first()
            ?? EventType::where('name', 'like', '%Vacacion%')->first();
    }

    protected function getPersonalEventType(Team $team): ?EventType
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
}
