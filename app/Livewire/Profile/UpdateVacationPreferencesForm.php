<?php

namespace App\Livewire\Profile;

use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class UpdateVacationPreferencesForm extends Component
{
    public $state = [];

    protected $rules = [
        'state.vacation_calculation_type' => 'required|string|in:natural,working',
        'state.vacation_working_days' => 'required_if:state.vacation_calculation_type,working|nullable|integer|min:1|max:365',
        'state.seniority_date' => 'nullable|date|after:1950-01-01|before_or_equal:today',
        'state.contract_start_date' => 'nullable|date|after:1950-01-01',
        'state.contract_end_date' => 'nullable|date|after_or_equal:state.contract_start_date',
    ];

    protected $messages = [
        'state.vacation_calculation_type.required' => 'Debe seleccionar un tipo de cálculo.',
        'state.vacation_calculation_type.in' => 'El tipo de cálculo seleccionado no es válido.',
        'state.vacation_working_days.required_if' => 'Debe especificar el número de días hábiles.',
        'state.vacation_working_days.integer' => 'El número de días debe ser un número entero.',
        'state.vacation_working_days.min' => 'El número de días debe ser al menos 1.',
        'state.vacation_working_days.max' => 'El número de días no puede exceder 365.',
        'state.seniority_date.date' => 'La fecha de antigüedad no es válida.',
        'state.seniority_date.after' => 'La fecha de antigüedad debe ser posterior a 1950.',
        'state.seniority_date.before_or_equal' => 'La fecha de antigüedad no puede ser futura.',
        'state.contract_start_date.date' => 'La fecha de inicio de contrato no es válida.',
        'state.contract_end_date.date' => 'La fecha de fin de contrato no es válida.',
        'state.contract_end_date.after_or_equal' => 'La fecha de fin debe ser posterior o igual a la de inicio.',
    ];

    public function mount()
    {
        $user = Auth::user();
        $this->state = [
            'vacation_calculation_type' => $user->vacation_calculation_type ?? 'natural',
            'vacation_working_days' => $user->vacation_working_days ?? 22,
            'seniority_date' => $user->seniority_date ? $user->seniority_date->format('Y-m-d') : '',
            'contract_start_date' => $user->contract_start_date ? $user->contract_start_date->format('Y-m-d') : '',
            'contract_end_date' => $user->contract_end_date ? $user->contract_end_date->format('Y-m-d') : '',
        ];
    }

    public function updateVacationPreferences()
    {
        $this->validate();

        $user = Auth::user();
        $user->forceFill([
            'vacation_calculation_type' => $this->state['vacation_calculation_type'],
            'vacation_working_days' => $this->state['vacation_working_days'],
            'seniority_date' => !empty($this->state['seniority_date']) ? $this->state['seniority_date'] : null,
            'contract_start_date' => !empty($this->state['contract_start_date']) ? $this->state['contract_start_date'] : null,
            'contract_end_date' => !empty($this->state['contract_end_date']) ? $this->state['contract_end_date'] : null,
        ])->save();

        // Resincronizar balance TREBEP con los nuevos datos de antigüedad/contrato solo si el equipo permite asuntos propios
        if ($user->currentTeam && $user->currentTeam->allowsPersonalDays()) {
            app(\App\Services\PersonalDaysService::class)->syncBalanceForYear($user, (int) now()->year);
        }

        $this->dispatch('saved');

        session()->flash('status', 'vacation-preferences-updated');
    }

    public function getEstimatedTrebepDaysProperty(): array
    {
        $year = (int) now()->year;
        $user = Auth::user();

        // Crear una instancia efímera de User con los datos actuales del formulario
        $tempUser = clone $user;
        $tempUser->seniority_date = !empty($this->state['seniority_date']) ? $this->state['seniority_date'] : null;
        $tempUser->contract_start_date = !empty($this->state['contract_start_date']) ? $this->state['contract_start_date'] : null;
        $tempUser->contract_end_date = !empty($this->state['contract_end_date']) ? $this->state['contract_end_date'] : null;

        $service = app(\App\Services\PersonalDaysService::class);
        $team = $user->currentTeam;
        $config = $team ? \App\Models\TeamAnnualLeaveConfig::where('team_id', $team->id)->where('year', $year)->first() : null;
        $baseConfigDays = $config ? $config->base_personal_days : 6;
        $globalExtraDays = $config ? $config->extra_calendar_days : 0;

        $baseDays = $service->calculateBaseDays($tempUser, $year, $baseConfigDays);
        $trienniums = $service->calculateTrienniums($tempUser, now());
        $seniorityDays = $service->calculateExtraSeniorityDays($trienniums);
        $total = $baseDays + $seniorityDays + $globalExtraDays;

        $effectiveYears = 0;
        if ($tempUser->seniority_date) {
            $sDate = \Carbon\Carbon::parse($tempUser->seniority_date);
            if ($sDate->year >= 1950 && $sDate->lte(now())) {
                $effectiveYears = (int) $sDate->diffInYears(now());
            }
        }

        return [
            'base_days' => $baseDays,
            'trienniums' => $trienniums,
            'years' => $effectiveYears,
            'seniority_days' => $seniorityDays,
            'global_extra_days' => $globalExtraDays,
            'total' => $total,
        ];
    }

    public function render()
    {
        $team = Auth::user()->currentTeam;
        $allowsPersonalDays = $team ? $team->allowsPersonalDays() : false;

        return view('livewire.profile.update-vacation-preferences-form', [
            'allowsPersonalDays' => $allowsPersonalDays,
            'estimatedTrebep' => $allowsPersonalDays ? $this->estimatedTrebepDays : null,
        ]);
    }
}
