<x-form-section submit="updateAnnualLeaveConfig">
    <x-slot name="title">
        {{ __('Días de Asuntos Particulares y Permisos del Equipo') }}
    </x-slot>

    <x-slot name="description">
        {{ __('Habilite o deshabilite la gestión de días de asuntos propios para este equipo. Cuando está activa, puede configurar los días base (Art. 48.k TREBEP), días adicionales aprobados por mesa de negociación y fecha límite de remanentes.') }}
    </x-slot>

    <x-slot name="form">
        {{-- Switch Maestro: Habilitar gestión de Asuntos Propios para este equipo --}}
        <div class="col-span-6">
            <div class="flex items-start justify-between gap-4 p-4 rounded-xl border {{ $allow_personal_days ? 'bg-indigo-50/50 border-indigo-200' : 'bg-gray-50 border-gray-200' }} transition-colors">
                <div class="flex-1">
                    <label for="allow_personal_days" class="text-sm font-bold text-gray-900 cursor-pointer">
                        {{ __('Permitir gestión de días de asuntos propios en este equipo') }}
                    </label>
                    <p class="mt-1 text-xs text-gray-600 leading-relaxed">
                        {{ __('Activa esta opción si los trabajadores de este equipo disfrutan de días de asuntos propios/particulares. Si se desactiva, se ocultarán los contadores, herramientas y formularios de asuntos propios en el calendario anual y en el perfil de los miembros.') }}
                    </p>
                </div>
                <label class="relative inline-flex items-center cursor-pointer shrink-0 mt-0.5">
                    <input id="allow_personal_days" type="checkbox" wire:model.live="allow_personal_days" class="sr-only peer" @disabled(! Gate::check('update', $team))>
                    <div class="w-11 h-6 bg-gray-300 peer-focus:outline-none peer-focus:ring-2 peer-focus:ring-indigo-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600"></div>
                </label>
            </div>
            <x-input-error for="allow_personal_days" class="mt-2" />
        </div>

        @if ($allow_personal_days)
            {{-- Selector de Año --}}
            <div class="col-span-6 sm:col-span-2">
                <x-label for="year" value="{{ __('Ejercicio Fiscal / Año') }}" />
                <select id="year" wire:model.live="year" class="border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm mt-1 block w-full text-sm font-semibold">
                    @for ($y = now()->year - 1; $y <= now()->year + 2; $y++)
                        <option value="{{ $y }}">{{ $y }}</option>
                    @endfor
                </select>
                <x-input-error for="year" class="mt-2" />
            </div>

            <div class="col-span-6 sm:col-span-4"></div>

            {{-- Días Base del Equipo --}}
            <div class="col-span-6 sm:col-span-3">
                <x-label for="base_personal_days" value="{{ __('Días Base Estándar (TREBEP)') }}" />
                <x-input id="base_personal_days" type="number" min="0" max="30" class="mt-1 block w-full text-sm" wire:model="base_personal_days" />
                <x-input-error for="base_personal_days" class="mt-2" />
                <p class="mt-1 text-xs text-gray-500">
                    {{ __('Bolsa base legal por año completo (habitualmente 6 días laborables).') }}
                </p>
            </div>

            {{-- Días adicionales por acuerdo/calendario --}}
            <div class="col-span-6 sm:col-span-3">
                <x-label for="extra_calendar_days" value="{{ __('Días Adicionales de Calendario / Mesa') }}" />
                <x-input id="extra_calendar_days" type="number" min="0" max="15" class="mt-1 block w-full text-sm" wire:model="extra_calendar_days" />
                <x-input-error for="extra_calendar_days" class="mt-2" />
                <p class="mt-1 text-xs text-gray-500">
                    {{ __('Días concedidos por coincidencia de festivos en sábado, 24/31 dic, etc.') }}
                </p>
            </div>

            {{-- Fecha límite de caducidad de remanentes --}}
            <div class="col-span-6 sm:col-span-6 border-t border-gray-100 pt-4">
                <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">
                    {{ __('Plazo límite para disfrute de remanentes del año anterior') }}
                </h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-label for="carryover_deadline_day" value="{{ __('Día del mes') }}" />
                        <x-input id="carryover_deadline_day" type="number" min="1" max="31" class="mt-1 block w-full text-sm" wire:model="carryover_deadline_day" />
                        <x-input-error for="carryover_deadline_day" class="mt-2" />
                    </div>
                    <div>
                        <x-label for="carryover_deadline_month" value="{{ __('Mes límite') }}" />
                        <select id="carryover_deadline_month" wire:model="carryover_deadline_month" class="border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm mt-1 block w-full text-sm">
                            <option value="1">Enero (Estándar)</option>
                            <option value="2">Febrero</option>
                            <option value="3">Marzo</option>
                        </select>
                        <x-input-error for="carryover_deadline_month" class="mt-2" />
                    </div>
                </div>
                <p class="mt-2 text-xs text-gray-500">
                    {{ __('Los días no disfrutados del ejercicio N-1 caducarán automáticamente pasada esta fecha del ejercicio N.') }}
                </p>
            </div>

            {{-- Notas o acuerdo --}}
            <div class="col-span-6">
                <x-label for="notes" value="{{ __('Observaciones / Acuerdo de Mesa General') }}" />
                <textarea id="notes" wire:model="notes" rows="2" class="border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm mt-1 block w-full text-sm" placeholder="Ej. Aprobado en mesa de negociación el 15/12 para compensación del 24 de diciembre en sábado"></textarea>
                <x-input-error for="notes" class="mt-2" />
            </div>
        @else
            <div class="col-span-6">
                <div class="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200 text-xs text-amber-800 flex items-center gap-2">
                    <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span>{{ __('La gestión de días de asuntos propios está desactivada para este equipo. Los miembros únicamente gestionarán sus vacaciones anuales.') }}</span>
                </div>
            </div>
        @endif
    </x-slot>

    @if (Gate::check('update', $team))
        <x-slot name="actions">
            <x-action-message class="mr-3" on="saved">
                {{ __('Configuración guardada correctamente.') }}
            </x-action-message>

            <x-button>
                {{ __('Guardar Preferencias') }}
            </x-button>
        </x-slot>
    @endif
</x-form-section>
