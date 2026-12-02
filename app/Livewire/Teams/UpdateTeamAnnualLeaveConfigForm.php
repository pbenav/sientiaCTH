<?php

namespace App\Livewire\Teams;

use App\Models\Team;
use App\Models\TeamAnnualLeaveConfig;
use App\Services\PersonalDaysService;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class UpdateTeamAnnualLeaveConfigForm extends Component
{
    public Team $team;
    public int $year;

    public bool $allow_personal_days = true;
    public int $base_personal_days = 6;
    public int $extra_calendar_days = 0;
    public int $carryover_deadline_month = 1;
    public int $carryover_deadline_day = 31;
    public ?string $notes = null;

    public function mount(Team $team)
    {
        $this->team = $team;
        $this->year = (int) now()->year;
        $this->allow_personal_days = $team->allowsPersonalDays();
        $this->loadConfig();
    }

    public function updatedYear()
    {
        $this->loadConfig();
    }

    public function loadConfig()
    {
        $config = TeamAnnualLeaveConfig::firstOrNew([
            'team_id' => $this->team->id,
            'year' => $this->year,
        ], [
            'base_personal_days' => 6,
            'extra_calendar_days' => 0,
            'carryover_deadline_month' => 1,
            'carryover_deadline_day' => 31,
        ]);

        $this->base_personal_days = $config->base_personal_days ?? 6;
        $this->extra_calendar_days = $config->extra_calendar_days ?? 0;
        $this->carryover_deadline_month = $config->carryover_deadline_month ?? 1;
        $this->carryover_deadline_day = $config->carryover_deadline_day ?? 31;
        $this->notes = $config->notes;
    }

    public function updateAnnualLeaveConfig()
    {
        Gate::authorize('update', $this->team);

        $this->validate([
            'allow_personal_days' => 'boolean',
            'year' => 'required|integer|min:2020|max:2050',
            'base_personal_days' => 'required|integer|min:0|max:30',
            'extra_calendar_days' => 'required|integer|min:0|max:15',
            'carryover_deadline_month' => 'required|integer|min:1|max:12',
            'carryover_deadline_day' => 'required|integer|min:1|max:31',
            'notes' => 'nullable|string|max:500',
        ]);

        $this->team->forceFill([
            'allow_personal_days' => (bool) $this->allow_personal_days,
        ])->save();

        if ($this->allow_personal_days) {
            TeamAnnualLeaveConfig::updateOrCreate(
                ['team_id' => $this->team->id, 'year' => $this->year],
                [
                    'base_personal_days' => $this->base_personal_days,
                    'extra_calendar_days' => $this->extra_calendar_days,
                    'carryover_deadline_month' => $this->carryover_deadline_month,
                    'carryover_deadline_day' => $this->carryover_deadline_day,
                    'notes' => $this->notes,
                ]
            );

            // Resincronizar balances de los miembros del equipo para este año
            $service = app(PersonalDaysService::class);
            foreach ($this->team->allUsers() as $member) {
                $service->syncBalanceForYear($member, $this->year, $this->team->id);
            }
        }

        $this->dispatch('saved');
        session()->flash('status', 'team-annual-leave-config-updated');
    }

    public function render()
    {
        return view('livewire.teams.update-team-annual-leave-config-form');
    }
}
