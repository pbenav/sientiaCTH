<x-form-section submit="updateAnnualLeaveConfig">
    <x-slot name="title">
        {{ __('Días de Asuntos Particulares y Permisos del Equipo') }}
    </x-slot>

    <x-slot name="description">
        {{ __('Configure los días base de asuntos particulares (Art. 48.k TREBEP), días adicionales aprobados por mesa de negociación y fecha límite de disfrute de remanentes para el ejercicio.') }}
    </x-slot>

    <x-slot name="form">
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
    </x-slot>

    <x-slot name="actions">
        <x-action-message class="mr-3" on="saved">
            {{ __('Configuración anual guardada correctamente.') }}
        </x-action-message>

        <x-button>
            {{ __('Guardar Configuración del Año') }}
        </x-button>
    </x-slot>
</x-form-section>
