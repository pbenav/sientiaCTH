<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Event;
use App\Models\Message;
use App\Models\Team;
use App\Traits\HasNotificationPreferences;
use App\Traits\HasPermissions;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;
use Laravel\Jetstream\HasTeams;
use Laravel\Sanctum\HasApiTokens;

/**
 * User Model
 * 
 * Represents a user of the sientiaCTH application with authentication,
 * team membership, time tracking, and permission management.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $email_verified_at
 * @property string $password
 * @property string|null $user_code Auto-generated user code
 * @property int|null $current_team_id
 * @property string|null $profile_photo_path
 * @property bool $is_admin Global administrator flag
 * @property bool $geolocation_tracking Enable GPS tracking
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property string|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * 
 * @property-read Team|null $currentTeam
 * @property-read \Illuminate\Database\Eloquent\Collection<Team> $teams
 * @property-read \Illuminate\Database\Eloquent\Collection<Team> $ownedTeams
 * @property-read \Illuminate\Database\Eloquent\Collection<Event> $events
 * @property-read \Illuminate\Database\Eloquent\Collection<Message> $messages
 * @property-read \Illuminate\Database\Eloquent\Collection<UserMeta> $meta
 * @property-read \Illuminate\Database\Eloquent\Collection<Permission> $permissions
 * 
 * @version 1.0.0
 * @since 2025-01-10
 */
class User extends Authenticatable
{
    // Traits
    use HasApiTokens;
    use HasFactory;
    use HasNotificationPreferences;
    use HasPermissions;
    use HasProfilePhoto;
    use HasTeams;
    use Notifiable;
    use TwoFactorAuthenticatable;

    /**
     * Eager load relationships automatically.
     *
     * @var array
     */
    protected $with = ['currentTeam', 'meta', 'teams'];

    /**
     * The "booted" method of the model.
     *
     * @return void
     */
    protected static function booted()
    {
        parent::boot();

        static::creating(function ($user) {
            // Auto-generate user_code if not provided, safely preventing collisions
            if (empty($user->user_code)) {
                $maxId = (int) \Illuminate\Support\Facades\DB::table('users')->max('id');
                $candidateId = $maxId + 1;
                $code = 'USR' . str_pad((string) $candidateId, 6, '0', STR_PAD_LEFT);
                while (\Illuminate\Support\Facades\DB::table('users')->where('user_code', $code)->exists()) {
                    $candidateId++;
                    $code = 'USR' . str_pad((string) $candidateId, 6, '0', STR_PAD_LEFT);
                }
                $user->user_code = $code;
            }
        });

        static::created(function ($user) {
            $user->meta()->create([
                'meta_key' => 'schedule',
                'meta_value' => '[{"start":"09:00","end":"14:00","days":["L","X","V"]},{"start":"16:00","end":"19:00","days":["L","M","X","J","V"]}]'
            ]);
        });
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var string[]
     */
    protected $fillable = [
        'user_code',
        'dni',
        'name',
        'family_name1',
        'family_name2',
        'email',
        'password',
        'week_starts_on',
        'vacation_calculation_type',
        'vacation_working_days',
        'seniority_date',
        'contract_start_date',
        'contract_end_date',
        'geolocation_enabled',
        'is_admin',
        'locale',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_admin' => 'boolean',
        'vacation_calculation_type' => 'string',
        'vacation_working_days' => 'integer',
        'seniority_date' => 'date',
        'contract_start_date' => 'date',
        'contract_end_date' => 'date',
        'geolocation_enabled' => 'boolean',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array
     */
    protected $appends = [
        'profile_photo_url',
        'full_name',
        'full_name_with_dni',
    ];

    /**
     * Get the events for the user.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function events()
    {
        return $this->hasMany(Event::class);
    }

    /**
     * Interact with the user's name.
     *
     * @return \Illuminate\Database\Eloquent\Casts\Attribute
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? ucwords($value) : null,
            set: fn ($value) => $value ? ucwords(strtolower($value)) : null,
        );
    }

    /**
     *
     * Interact with the user's first family name.
     *
     * @return \Illuminate\Database\Eloquent\Casts\Attribute
     */
    protected function familyName1(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? ucwords($value) : null,
            set: fn ($value) => $value ? ucwords(strtolower($value)) : null,
        );
    }

    /**
     * Interact with the user's second family name.
     *
     * @return \Illuminate\Database\Eloquent\Casts\Attribute
     */
    protected function familyName2(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? ucwords($value) : null,
            set: fn ($value) => $value ? ucwords(strtolower($value)) : null,
        );
    }

    /**
     * Get the user's full name formatted as "FamilyName1 FamilyName2, Name"
     *
     * @return \Illuminate\Database\Eloquent\Casts\Attribute
     */
    protected function fullName(): Attribute
    {
        return Attribute::make(
            get: function () {
                $familyNames = trim($this->family_name1 . ' ' . $this->family_name2);
                if (empty($familyNames)) {
                    return $this->name;
                }
                return $familyNames . ', ' . $this->name;
            }
        );
    }

    /**
     * Get the user's full name formatted as "DNI - FamilyName1 FamilyName2, Name"
     *
     * @return \Illuminate\Database\Eloquent\Casts\Attribute
     */
    protected function fullNameWithDni(): Attribute
    {
        return Attribute::make(
            get: function () {
                $fullName = $this->full_name;
                if (!empty($this->dni)) {
                    return $this->dni . ' - ' . $fullName;
                }
                return $fullName;
            }
        );
    }

    /**
     * Get all of the teams the user owns or belongs to.
     * Global administrators can see all teams.
     *
     * @return \Illuminate\Support\Collection
     */
    public function allTeams()
    {
        // If the user is a global administrator, return all teams
        if ($this->is_admin) {
            return Team::all();
        }

        // Otherwise, use the default behavior from HasTeams trait
        return $this->ownedTeams->merge($this->teams)->sortBy('name');
    }

    /**
     * Switch the user's context to the given team.
     * Global administrators can switch to any team.
     *
     * @param  mixed  $team
     * @return bool
     */
    public function switchTeam($team)
    {
        // Handle null team gracefully
        if (!$team) {
            return false;
        }

        // Allow global administrators to switch to any team
        if ($this->is_admin) {
            $this->forceFill([
                'current_team_id' => $team->id,
            ])->save();

            $this->setRelation('currentTeam', $team);

            return true;
        }

        // Otherwise, use the default behavior from HasTeams trait
        if (! $this->belongsToTeam($team)) {
            return false;
        }

        $this->forceFill([
            'current_team_id' => $team->id,
        ])->save();

        $this->setRelation('currentTeam', $team);

        return true;
    }

    /**
     * Check if the user is an administrator of a given team.
     *
     * @param \App\Models\Team|null $team
     * @return boolean
     */
    public function isTeamAdmin(?\App\Models\Team $team = null): bool
    {
        if ($this->is_admin) {
            return true;
        }

        $team = $team ?: $this->currentTeam;
        if (!$team) {
            return false;
        }
        return $this->hasTeamRole($team, 'admin');
    }

    /**
     * Check if the user is a global admin or an administrator in at least one team.
     *
     * @return bool
     */
    public function isAnyTeamAdmin(): bool
    {
        if ($this->is_admin) {
            return true;
        }

        if ($this->ownedTeams()->exists()) {
            return true;
        }

        return $this->teams()->where('team_user.role', 'admin')->exists();
    }

    /**
     * Get the list of team IDs that this user can administer.
     *
     * @return array
     */
    public function administeredTeamIds(): array
    {
        if ($this->is_admin) {
            return \App\Models\Team::pluck('id')->toArray();
        }

        $ownedTeamIds = $this->ownedTeams()->pluck('id')->toArray();
        $memberAdminTeamIds = $this->teams()->where('team_user.role', 'admin')->pluck('teams.id')->toArray();

        return array_values(array_unique(array_merge($ownedTeamIds, $memberAdminTeamIds)));
    }

    /**
     * Get query builder of teams that this user can administer.
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function administeredTeams()
    {
        if ($this->is_admin) {
            return \App\Models\Team::query();
        }

        $teamIds = $this->administeredTeamIds();
        return \App\Models\Team::whereIn('id', $teamIds);
    }

    /**
     * Determine if the user can administer a specific team.
     *
     * @param \App\Models\Team|int $team
     * @return bool
     */
    public function canAdministerTeam($team): bool
    {
        if ($this->is_admin) {
            return true;
        }

        $teamId = $team instanceof \App\Models\Team ? $team->id : (int) $team;
        return in_array($teamId, $this->administeredTeamIds(), true);
    }

    /**
     * Determine if the user has the given role on the given team.
     * Overrides Jetstream's HasTeams trait to prevent null TypeError in PHP 8.4.
     *
     * @param  mixed  $team
     * @param  string  $role
     * @return bool
     */
    public function hasTeamRole($team, string $role): bool
    {
        if ($this->ownsTeam($team)) {
            return true;
        }

        if (!$this->belongsToTeam($team)) {
            return false;
        }

        $teamRole = $this->teamRole($team);
        if (!$teamRole || empty($teamRole->key)) {
            return false;
        }

        return $teamRole->key === $role;
    }

    /**
     * Check if the user has the inspector role in the current team.
     *
     * @return boolean
     */
    public function isInspector(): bool
    {
        if (!$this->currentTeam) {
            return false;
        }
        return $this->hasTeamRole($this->currentTeam, 'inspect');
    }

    /**
     * Get the metadata associated with the user.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function meta()
    {
        return $this->hasMany(UserMeta::class);
    }

    /**
     * Get the messages sent by the user.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function messages()
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    /**
     * Get the messages received by the user.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function receivedMessages()
    {
        return $this->belongsToMany(Message::class, 'message_user')
            ->withPivot('read_at', 'deleted_at')
            ->withTimestamps();
    }

    /**
     * Check if the user can create more teams.
     *
     * @return boolean
     */
    public function canCreateTeam(): bool
    {
        // Global admins can create unlimited teams
        if ($this->is_admin) {
            return true;
        }

        // Check if user has the permission to create teams
        if (!$this->hasPermission('teams.create')) {
            return false;
        }

        // Get the maximum limit from all teams the user belongs to
        $maxLimit = $this->allTeams()->max('max_member_teams') ?? 0;

        // Check current owned teams count
        return $this->ownedTeams()->count() < $maxLimit;
    }

    /**
     * Get the number of remaining team slots available.
     *
     * @return int|null Returns null if unlimited
     */
    public function getRemainingTeamSlots(): ?int
    {
        // Global admins have unlimited slots
        if ($this->is_admin) {
            return null;
        }

        if (!$this->hasPermission('teams.create')) {
            return 0;
        }

        $maxLimit = $this->teams()->max('max_member_teams') ?? 0;
        $currentCount = $this->ownedTeams()->count();

        return max(0, $maxLimit - $currentCount);
    }

    /**
     * Transfer this user to another team.
     * Removes from current team memberships and adds to target team.
     * Migrates user's events to the target team.
     *
     * @param \App\Models\Team $targetTeam
     * @param string|null $role
     * @return void
     */
    public function transferToTeam(Team $targetTeam, ?string $role = null): void
    {
        // Cannot transfer if user owns the target team
        if ($targetTeam->user_id === $this->id) {
            throw new \InvalidArgumentException('Cannot transfer user to a team they own.');
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($targetTeam, $role) {
            // Remove from all current team memberships (not owned teams)
            $this->teams()->detach();

            // Add to target team
            $targetTeam->users()->attach($this->id, ['role' => $role]);

            // Update current team
            $this->forceFill([
                'current_team_id' => $targetTeam->id,
            ])->save();

            // Migrate user's events to the target team
            $this->events()->update(['team_id' => $targetTeam->id]);
        });
    }

    /**
     * Get the dashboard widget order and visibility for this user.
     * Returns the saved preferences or the default if not set.
     *
     * @return array
     */
    public function getDashboardWidgetOrder(): array
    {
        $defaultPreferences = [
            'order' => [
                'announcements',
                'inbox-summary',
                'sent-messages-summary',
                'stats-cards',
                'latest-clock-ins',
            ],
            'hidden' => [], // No widgets hidden by default
        ];

        $meta = $this->meta()->where('meta_key', 'dashboard_widget_order')->first();

        if (!$meta) {
            return $defaultPreferences;
        }

        $preferences = json_decode($meta->meta_value, true);

        // Ensure the structure is valid
        if (!is_array($preferences) || !isset($preferences['order'])) {
            return $defaultPreferences;
        }

        // Ensure hidden array exists
        if (!isset($preferences['hidden'])) {
            $preferences['hidden'] = [];
        }

        // Merge missing default widgets into user preferences
        // This ensures new widgets appear for existing users
        $missingWidgets = array_diff($defaultPreferences['order'], $preferences['order']);
        if (!empty($missingWidgets)) {
            $preferences['order'] = array_merge($preferences['order'], $missingWidgets);
        }

        return $preferences;
    }

    /**
     * Set the dashboard widget order and visibility for this user.
     *
     * @param array $preferences
     * @return void
     */
    public function setDashboardWidgetOrder(array $preferences): void
    {
        $this->meta()->updateOrCreate(
            ['meta_key' => 'dashboard_widget_order'],
            ['meta_value' => json_encode($preferences)]
        );
    }

    /**
     * Get the vacation days limit based on user's preference.
     *
     * @return int
     */
    public function getVacationDaysLimit(): int
    {
        if ($this->vacation_calculation_type === 'working') {
            return $this->vacation_working_days ?? 22;
        }
        
        return 30; // Natural days default
    }

    /**
     * Relación con balances de asuntos propios
     */
    public function personalDayBalances(): HasMany
    {
        return $this->hasMany(PersonalDayBalance::class);
    }

    /**
     * Relación con periodos no computables para antigüedad
     */
    public function nonComputablePeriods(): HasMany
    {
        return $this->hasMany(UserNonComputablePeriod::class);
    }

    /**
     * Comprueba autorización granular de 2 niveles para Dietas y Desplazamientos:
     * 1) El administrador global habilitó el módulo para el equipo (teams.allowances_enabled)
     * 2) El coordinador/owner habilitó el módulo para el usuario (team_user.allow_allowances)
     */
    public function hasAllowancesEnabledForTeam(?Team $team): bool
    {
        if (!$team || !(bool) ($team->allowances_enabled ?? false)) {
            return false;
        }

        // En Jetstream el propietario del equipo puede no estar en team_user; si el equipo está habilitado, el propietario tiene acceso
        if ((int) $team->user_id === (int) $this->id) {
            return true;
        }

        return (bool) \Illuminate\Support\Facades\DB::table('team_user')
            ->where('team_id', $team->id)
            ->where('user_id', $this->id)
            ->value('allow_allowances');
    }

    public function hasAllowancesEnabledForCurrentTeam(): bool
    {
        return $this->hasAllowancesEnabledForTeam($this->currentTeam);
    }
}
