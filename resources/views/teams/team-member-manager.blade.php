<div>
    @if (Gate::check('addTeamMember', $team))
        <x-section-border />

        <!-- Add Team Member -->
        <div class="mt-10 sm:mt-0">
            <x-form-section submit="addTeamMember">
                <x-slot name="title">
                    {{ __('Add Team Member') }}
                </x-slot>

                <x-slot name="description">
                    {{ __('Add a new team member to your team, allowing them to collaborate with you.') }}
                </x-slot>

                <x-slot name="form">
                    @php
                        $welcomeTeam = \App\Models\Team::where('name', 'Bienvenida')->first();
                        $availableUsers = $welcomeTeam
                            ? $welcomeTeam
                                ->users()
                                ->whereNotIn('users.id', $team->users->pluck('id'))
                                ->get()
                            : collect();
                    @endphp

                    @if ($availableUsers->isNotEmpty())
                        <div class="col-span-6">
                            <div class="max-w-xl text-sm text-gray-600">
                                {{ __('Select a user from the Welcome team to add to this team. Users will be automatically removed from the Welcome team and their email will be verified if needed.') }}
                            </div>
                        </div>

                        <!-- Member Selection -->
                        <div class="col-span-6 sm:col-span-4">
                            <x-label for="email" value="{{ __('User') }}" />
                            <select id="user-select"
                                class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm"
                                wire:model="addTeamMemberForm.email">
                                <option value="">{{ __('Select a user...') }}</option>
                                @foreach ($availableUsers as $availableUser)
                                    <option value="{{ $availableUser->email }}">
                                        {{ $availableUser->full_name }} ({{ $availableUser->email }})
                                        @if (!$availableUser->hasVerifiedEmail())
                                            - {{ __('Email not verified') }}
                                        @endif
                                    </option>
                                @endforeach
                            </select>
                            <x-input-error for="email" class="mt-2" />
                        </div>

                        <div class="col-span-6">
                            <div class="bg-blue-50 border-l-4 border-blue-400 p-4">
                                <div class="flex">
                                    <div class="flex-shrink-0">
                                        <svg class="h-5 w-5 text-blue-400" xmlns="http://www.w3.org/2000/svg"
                                            viewBox="0 0 20 20" fill="currentColor">
                                            <path fill-rule="evenodd"
                                                d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z"
                                                clip-rule="evenodd" />
                                        </svg>
                                    </div>
                                    <div class="ml-3">
                                        <p class="text-sm text-blue-700">
                                            {{ __('When you add a user to this team:') }}
                                        </p>
                                        <ul class="mt-2 text-sm text-blue-700 list-disc list-inside">
                                            <li>{{ __('They will be removed from the Welcome team') }}</li>
                                            <li>{{ __('Their email will be automatically verified') }}</li>
                                            <li>{{ __('This team will become their active team') }}</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="col-span-6">
                            <div class="bg-yellow-50 border-l-4 border-yellow-400 p-4">
                                <div class="flex">
                                    <div class="flex-shrink-0">
                                        <svg class="h-5 w-5 text-yellow-400" xmlns="http://www.w3.org/2000/svg"
                                            viewBox="0 0 20 20" fill="currentColor">
                                            <path fill-rule="evenodd"
                                                d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z"
                                                clip-rule="evenodd" />
                                        </svg>
                                    </div>
                                    <div class="ml-3">
                                        <p class="text-sm text-yellow-700">
                                            {{ __('No users available in the Welcome team to add.') }}
                                        </p>
                                        <p class="mt-2 text-sm text-yellow-700">
                                            {{ __('You can invite new users by email using the form below.') }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Manual Email Input (fallback) -->
                        <div class="col-span-6">
                            <div class="max-w-xl text-sm text-gray-600">
                                {{ __('Please provide the email address of the person you would like to add to this team.') }}
                            </div>
                        </div>

                        <div class="col-span-6 sm:col-span-4">
                            <x-label for="email" value="{{ __('Email') }}" />
                            <x-input id="email" type="email" class="mt-1 block w-full"
                                wire:model="addTeamMemberForm.email" />
                            <x-input-error for="email" class="mt-2" />
                        </div>
                    @endif

                    <!-- Role -->
                    @if (count($this->roles) > 0)
                        <div class="col-span-6 lg:col-span-4">
                            <x-label for="role" value="{{ __('Role') }}" />
                            <x-input-error for="role" class="mt-2" />

                            <div class="relative z-0 mt-1 border border-gray-200 rounded-lg cursor-pointer">
                                @foreach ($this->roles as $index => $role)
                                    <button type="button"
                                        class="relative px-4 py-3 inline-flex w-full rounded-lg focus:z-10 focus:outline-none focus:border-blue-300 focus:ring focus:ring-blue-200 {{ $index > 0 ? 'border-t border-gray-200 rounded-t-none' : '' }} {{ !$loop->last ? 'rounded-b-none' : '' }}"
                                        wire:click="$set('addTeamMemberForm.role', '{{ $role->key }}')">
                                        <div
                                            class="{{ isset($addTeamMemberForm['role']) && $addTeamMemberForm['role'] !== $role->key ? 'opacity-50' : '' }}">
                                            <!-- Role Name -->
                                            <div class="flex items-center">
                                                <div
                                                    class="text-sm text-gray-600 {{ $addTeamMemberForm['role'] == $role->key ? 'font-semibold' : '' }}">
                                                    {{ $role->name }}
                                                </div>

                                                @if ($addTeamMemberForm['role'] == $role->key)
                                                    <svg class="ml-2 h-5 w-5 text-green-400" fill="none"
                                                        stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                        <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                    </svg>
                                                @endif
                                            </div>

                                            <!-- Role Description -->
                                            <div class="mt-2 text-xs text-gray-600 text-left">
                                                {{ $role->description }}
                                            </div>
                                        </div>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </x-slot>

                <x-slot name="actions">
                    <x-action-message class="mr-3" on="saved">
                        {{ __('Added.') }}
                    </x-action-message>

                    <x-button class="bg-indigo-600 hover:bg-indigo-700">
                        {{ __('Add') }}
                    </x-button>
                </x-slot>
            </x-form-section>
        </div>
    @endif

    @if ($team->teamInvitations->isNotEmpty() && Gate::check('addTeamMember', $team))
        <x-section-border />

        <!-- Team Member Invitations -->
        <div class="mt-10 sm:mt-0">
            <x-action-section>
                <x-slot name="title">
                    {{ __('Pending Team Invitations') }}
                </x-slot>

                <x-slot name="description">
                    {{ __('These people have been invited to your team and have been sent an invitation email. They may join the team by accepting the email invitation.') }}
                </x-slot>

                <x-slot name="content">
                    <div class="space-y-6">
                        @foreach ($team->teamInvitations as $invitation)
                            <div class="flex items-center justify-between">
                                <div class="text-gray-600">{{ $invitation->email }}</div>

                                <div class="flex items-center space-x-4">
                                    @if (Gate::check('addTeamMember', $team))
                                        <!-- Accept Team Invitation -->
                                        <form method="POST"
                                            action="{{ route('teams.invitations.accept', [$team, $invitation]) }}"
                                            class="inline">
                                            @csrf
                                            <button type="submit"
                                                class="text-sm text-green-600 hover:text-green-900 focus:outline-none">
                                                {{ __('Accept Invitation') }}
                                            </button>
                                        </form>

                                        <!-- Cancel Team Invitation -->
                                        <button class="cursor-pointer text-sm text-red-500 focus:outline-none"
                                            wire:click="cancelTeamInvitation({{ $invitation->id }})">
                                            {{ __('Cancel') }}
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </x-slot>
            </x-action-section>
        </div>
    @endif

    @if ($team->users->isNotEmpty())
        <x-section-border />

        <!-- Manage Team Members -->
        <div class="mt-10 sm:mt-0">
            <x-action-section>
                <x-slot name="title">
                    {{ __('Team Members') }}
                </x-slot>

                <x-slot name="description">
                    {{ __('All of the people that are part of this team.') }}
                </x-slot>

                <!-- Team Member List -->
                <x-slot name="content">
                    @if(($team->allowances_enabled ?? false) && Gate::check('addTeamMember', $team))
                        <div class="mb-4 pb-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-teal-800">💼 Permisos granulares de Dietas y Desplazamientos</span>
                            <div class="flex items-center gap-2">
                                <form method="POST" action="{{ route('teams.members.allowances.bulk', $team) }}" class="inline">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="allow" value="1">
                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-teal-50 hover:bg-teal-100 text-teal-700 border border-teal-200 text-xs font-bold">+ Dietas a todos</button>
                                </form>
                                <form method="POST" action="{{ route('teams.members.allowances.bulk', $team) }}" class="inline">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="allow" value="0">
                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-gray-50 hover:bg-gray-100 text-gray-600 border border-gray-200 text-xs font-bold">Revocar a todos</button>
                                </form>
                            </div>
                        </div>
                    @endif
                    <div class="space-y-6">
                        @foreach ($team->users->sortBy(function ($u) {
        return strtolower($u->full_name);
    }) as $user)
                            <div class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <img class="w-8 h-8 rounded-full" src="{{ $user->profile_photo_url }}"
                                        alt="{{ $user->full_name }}">
                                    <div class="ml-4">{{ $user->full_name }}</div>
                                </div>

                                <div class="flex items-center">
                                    @if(($team->allowances_enabled ?? false) && Gate::check('addTeamMember', $team))
                                        @php
                                            $memberAllows = (bool) \Illuminate\Support\Facades\DB::table('team_user')
                                                ->where('team_id', $team->id)
                                                ->where('user_id', $user->id)
                                                ->value('allow_allowances');
                                        @endphp
                                        <form method="POST" action="{{ route('teams.members.allowances', [$team, $user]) }}" class="mr-3 inline-flex items-center">
                                            @csrf @method('PATCH')
                                            <label class="inline-flex items-center gap-1.5 cursor-pointer px-2 py-1 rounded-lg bg-teal-50 border border-teal-200 text-xs font-semibold text-teal-800" title="Permitir Dietas y Desplazamientos">
                                                <input type="hidden" name="allow_allowances" value="0">
                                                <input type="checkbox" name="allow_allowances" value="1" onchange="this.form.submit()" class="rounded text-teal-600 focus:ring-teal-500" {{ $memberAllows ? 'checked' : '' }}>
                                                <span>💼 Dietas</span>
                                            </label>
                                        </form>
                                    @endif
                                    <!-- Manage Team Member Role -->
                                    @php
                                        static $customRolesCache = [];
                                        $roleLabel = null;

                                        if ($user->membership?->custom_role_id) {
                                            $roleId = $user->membership->custom_role_id;
                                            $customRolesCache[$roleId] =
                                                $customRolesCache[$roleId] ?? \App\Models\Role::find($roleId);
                                            $roleLabel = $customRolesCache[$roleId]?->display_name;
                                        }

                                        if (!$roleLabel && $user->membership?->role) {
                                            $roleLabel = optional(
                                                Laravel\Jetstream\Jetstream::findRole($user->membership->role),
                                            )->name;
                                        }
                                    @endphp

                                    @if ($roleLabel)
                                        @if (Gate::check('addTeamMember', $team) && Laravel\Jetstream\Jetstream::hasRoles())
                                            <button class="ml-2 text-sm text-gray-400 underline"
                                                wire:click="manageRole('{{ $user->id }}')">
                                                {{ $roleLabel }}
                                            </button>
                                        @elseif (Laravel\Jetstream\Jetstream::hasRoles())
                                            <div class="ml-2 text-sm text-gray-400">
                                                {{ $roleLabel }}
                                            </div>
                                        @endif
                                    @endif

                                    <!-- Leave Team -->
                                    @if ($this->user->id === $user->id)
                                        <button class="cursor-pointer ml-6 text-sm text-red-500"
                                            wire:click="$toggle('confirmingLeavingTeam')">
                                            {{ __('Leave') }}
                                        </button>

                                        <!-- Remove Team Member -->
                                    @elseif (Gate::check('removeTeamMember', $team))
                                        <button class="cursor-pointer ml-6 text-sm text-red-500"
                                            wire:click="confirmTeamMemberRemoval('{{ $user->id }}')">
                                            {{ __('Remove') }}
                                        </button>
                                    @endif

                                    <!-- Move Team Member -->
                                    @if (Gate::check('removeTeamMember', $team) && auth()->user()->ownsTeam($team))
                                        <div class="ml-6">
                                            @livewire('teams.move-user-form', ['team' => $team, 'user' => $user], key('move-user-' . $user->id))
                                        </div>
                                    @endif

                                    <!-- Impersonate User (Con permiso users.impersonate) -->
                                    @if (userCan('users.impersonate') && $user->id !== auth()->id())
                                        <form method="POST" action="{{ route('impersonate', $user->id) }}"
                                            class="inline-block ml-6">
                                            @csrf
                                            <button type="submit"
                                                class="cursor-pointer text-sm text-purple-600 hover:text-purple-900 font-medium"
                                                onclick="return confirm('{{ __('Are you sure you want to view as this user?') }}')">
                                                <i class="fas fa-user-secret mr-1"></i>
                                                {{ __('View as') }}
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </x-slot>
            </x-action-section>
        </div>
    @endif

    <!-- Role Management Modal -->
    <x-dialog-modal wire:model.live="currentlyManagingRole">
        <x-slot name="title">
            {{ __('Manage Role') }}
        </x-slot>

        <x-slot name="content">
            <div class="relative z-0 mt-1 border border-gray-200 rounded-lg cursor-pointer">
                @foreach ($this->roles as $index => $role)
                    <button type="button"
                        class="relative px-4 py-3 inline-flex w-full rounded-lg focus:z-10 focus:outline-none focus:border-blue-300 focus:ring focus:ring-blue-200 {{ $index > 0 ? 'border-t border-gray-200 rounded-t-none' : '' }} {{ !$loop->last ? 'rounded-b-none' : '' }}"
                        wire:click="$set('currentRole', '{{ $role->key }}')">
                        <div class="{{ $currentRole !== $role->key ? 'opacity-50' : '' }}">
                            <!-- Role Name -->
                            <div class="flex items-center">
                                <div
                                    class="text-sm text-gray-600 {{ $currentRole == $role->key ? 'font-semibold' : '' }}">
                                    {{ $role->name }}
                                </div>

                                @if ($currentRole == $role->key)
                                    <svg class="ml-2 h-5 w-5 text-green-400" fill="none" stroke-linecap="round"
                                        stroke-linejoin="round" stroke-width="2" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                @endif
                            </div>

                            <!-- Role Description -->
                            <div class="mt-2 text-xs text-gray-600">
                                {{ $role->description }}
                            </div>
                        </div>
                    </button>
                @endforeach
            </div>
        </x-slot>

        <x-slot name="footer">
            <x-secondary-button wire:click="stopManagingRole" wire:loading.attr="disabled">
                {{ __('Cancel') }}
            </x-secondary-button>

            <x-button class="ml-3 bg-indigo-600 hover:bg-indigo-700" wire:click="updateRole"
                wire:loading.attr="disabled">
                {{ __('Save') }}
            </x-button>
        </x-slot>
    </x-dialog-modal>

    <!-- Leave Team Confirmation Modal -->
    <x-confirmation-modal wire:model.live="confirmingLeavingTeam">
        <x-slot name="title">
            {{ __('Leave Team') }}
        </x-slot>

        <x-slot name="content">
            {{ __('Are you sure you would like to leave this team?') }}
        </x-slot>

        <x-slot name="footer">
            <x-secondary-button wire:click="$toggle('confirmingLeavingTeam')" wire:loading.attr="disabled">
                {{ __('Cancel') }}
            </x-secondary-button>

            <x-danger-button class="ml-3" wire:click="leaveTeam" wire:loading.attr="disabled">
                {{ __('Leave') }}
            </x-danger-button>
        </x-slot>
    </x-confirmation-modal>

    <!-- Remove Team Member Confirmation Modal -->
    <x-confirmation-modal wire:model.live="confirmingTeamMemberRemoval">
        <x-slot name="title">
            {{ __('Remove Team Member') }}
        </x-slot>

        <x-slot name="content">
            {{ __('Are you sure you would like to remove this person from the team?') }}
        </x-slot>

        <x-slot name="footer">
            <x-secondary-button wire:click="$toggle('confirmingTeamMemberRemoval')" wire:loading.attr="disabled">
                {{ __('Cancel') }}
            </x-secondary-button>

            <x-danger-button class="ml-3" wire:click="removeTeamMember" wire:loading.attr="disabled">
                {{ __('Remove') }}
            </x-danger-button>
        </x-slot>
    </x-confirmation-modal>
</div>
