<x-form-section submit="updateVacationPreferences">
    <x-slot name="title">
        {{ $allowsPersonalDays ? __('Vacaciones y Asuntos Particulares (TREBEP)') : __('Preferencias de Vacaciones') }}
    </x-slot>

    <x-slot name="description">
        {{ $allowsPersonalDays
            ? __('Configure sus preferencias de cálculo de vacaciones anuales, fecha de antigüedad reconocida y fechas de contratación para el cómputo automático de trienios y asuntos particulares.')
            : __('Configure sus preferencias de cálculo de vacaciones anuales (días naturales o días hábiles).') }}
    </x-slot>

    <x-slot name="form">
        <!-- Calculation Type -->
        <div class="col-span-6" x-data="{ calculationType: @entangle('state.vacation_calculation_type').live }">
            <x-label for="vacation_calculation_type" value="{{ __('Tipo de cálculo') }}" />
            
            <div class="mt-3 space-y-3">
                <!-- Natural Days Option -->
                <div class="flex items-start">
                    <div class="flex items-center h-5">
                        <input 
                            id="calculation_natural" 
                            type="radio" 
                            value="natural"
                            wire:model="state.vacation_calculation_type"
                            class="focus:ring-indigo-500 h-4 w-4 text-indigo-600 border-gray-300"
                        >
                    </div>
                    <div class="ml-3 text-sm">
                        <label for="calculation_natural" class="font-medium text-gray-700 cursor-pointer">
                            {{ __('Días naturales (30 días de calendario)') }}
                        </label>
                        <p class="text-gray-500">
                            {{ __('Se cuentan todos los días del calendario, incluyendo fines de semana y festivos.') }}
                        </p>
                    </div>
                </div>

                <!-- Working Days Option -->
                <div class="flex items-start">
                    <div class="flex items-center h-5">
                        <input 
                            id="calculation_working" 
                            type="radio" 
                            value="working"
                            wire:model="state.vacation_calculation_type"
                            class="focus:ring-indigo-500 h-4 w-4 text-indigo-600 border-gray-300"
                        >
                    </div>
                    <div class="ml-3 text-sm">
                        <label for="calculation_working" class="font-medium text-gray-700 cursor-pointer">
                            {{ __('Días hábiles (excluyendo fines de semana y festivos)') }}
                        </label>
                        <p class="text-gray-500">
                            {{ __('Se excluyen sábados, domingos y festivos del equipo.') }}
                        </p>
                    </div>
                </div>
            </div>

            <x-input-error for="state.vacation_calculation_type" class="mt-2" />
        </div>

        <!-- Working Days Count (shown only when working days is selected) -->
        <div class="col-span-6 sm:col-span-4" x-data="{ calculationType: @entangle('state.vacation_calculation_type').live }" x-show="calculationType === 'working'" x-transition>
            <x-label for="vacation_working_days" value="{{ __('Número de días hábiles') }}" />
            <input 
                id="vacation_working_days" 
                type="number" 
                min="1" 
                max="365"
                class="border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm mt-1 block w-full" 
                wire:model="state.vacation_working_days"
            >
            <x-input-error for="state.vacation_working_days" class="mt-2" />
            <p class="mt-2 text-sm text-gray-600">
                {{ __('Introduzca el número de días hábiles de vacaciones por año (por defecto 22).') }}
            </p>
        </div>

        <!-- Antigüedad y Contratación (TREBEP) - Solo si el equipo tiene habilitados los Asuntos Propios -->
        @if ($allowsPersonalDays && $estimatedTrebep)
        <div class="col-span-6 border-t border-gray-200 pt-5">
            <h4 class="text-sm font-semibold text-gray-900 mb-1">
                {{ __('Antigüedad y Contratación (Cómputo de Asuntos Particulares)') }}
            </h4>
            <p class="text-xs text-gray-500 mb-4">
                {{ __('Indique su fecha de antigüedad para que el sistema abone automáticamente los días adicionales correspondientes a trienios (DA 13ª TREBEP). Si es personal temporal o interino con alta en el año en curso, indique su fecha de inicio para el prorrateo legal.') }}
            </p>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <!-- Fecha Antigüedad Reconocida -->
                <div>
                    <x-label for="seniority_date" value="{{ __('Fecha de Antigüedad Reconocida') }}" />
                    <input 
                        id="seniority_date" 
                        type="date" 
                        class="border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm mt-1 block w-full text-sm" 
                        wire:model.live="state.seniority_date"
                    >
                    <x-input-error for="state.seniority_date" class="mt-2" />
                    <p class="mt-1 text-[11px] text-gray-500">
                        {{ __('Inicio de cómputo en AAPP para trienios.') }}
                    </p>
                </div>

                <!-- Alta en el Ejercicio -->
                <div>
                    <x-label for="contract_start_date" value="{{ __('Alta en el Ejercicio') }}" />
                    <input 
                        id="contract_start_date" 
                        type="date" 
                        class="border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm mt-1 block w-full text-sm" 
                        wire:model.live="state.contract_start_date"
                    >
                    <x-input-error for="state.contract_start_date" class="mt-2" />
                    <p class="mt-1 text-[11px] text-gray-500">
                        {{ __('Solo si empezó a trabajar durante el año.') }}
                    </p>
                </div>

                <!-- Fin de Contrato / Cese -->
                <div>
                    <x-label for="contract_end_date" value="{{ __('Fin de Contrato / Cese') }}" />
                    <input 
                        id="contract_end_date" 
                        type="date" 
                        class="border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm mt-1 block w-full text-sm" 
                        wire:model.live="state.contract_end_date"
                    >
                    <x-input-error for="state.contract_end_date" class="mt-2" />
                    <p class="mt-1 text-[11px] text-gray-500">
                        {{ __('Opcional si tiene cese previsto.') }}
                    </p>
                </div>
            </div>

            <!-- Panel de Cálculo Estimado en Tiempo Real (TREBEP) -->
            <div class="mt-5 p-4 rounded-xl border border-orange-200 bg-orange-50/60 flex flex-col sm:flex-row items-center justify-between gap-4">
                <div>
                    <div class="flex items-center space-x-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-orange-500"></span>
                        <h5 class="text-sm font-bold text-gray-900">
                            {{ __('Días de Asuntos Particulares Calculados') }} ({{ now()->year }})
                        </h5>
                    </div>
                    <p class="text-xs text-gray-600 mt-0.5">
                        {{ $estimatedTrebep['base_days'] }} base 
                        @if($estimatedTrebep['seniority_days'] > 0)
                            + {{ $estimatedTrebep['seniority_days'] }} por trienios ({{ $estimatedTrebep['years'] }} años de antigüedad, {{ $estimatedTrebep['trienniums'] }} trienios)
                        @else
                            (0 trienios computables para días extra)
                        @endif
                        @if($estimatedTrebep['global_extra_days'] > 0)
                            + {{ $estimatedTrebep['global_extra_days'] }} acuerdo de mesa
                        @endif
                    </p>
                </div>
                <div class="text-right flex items-center space-x-3">
                    <span class="text-xs text-gray-500 uppercase font-semibold">Total asignado:</span>
                    <span class="text-2xl font-black text-orange-600 bg-white px-3 py-1 rounded-lg border border-orange-200 shadow-sm">
                        {{ $estimatedTrebep['total'] }} {{ __('días') }}
                    </span>
                </div>
            </div>
        </div>
        @endif
    </x-slot>

    <x-slot name="actions">
        <x-action-message class="mr-3" on="saved">
            {{ __('Guardado.') }}
        </x-action-message>

        <x-button>
            {{ __('Guardar') }}
        </x-button>
    </x-slot>
</x-form-section>
