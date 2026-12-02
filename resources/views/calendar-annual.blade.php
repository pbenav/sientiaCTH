<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            @php
                $headerAllowsPersonalDays = auth()->user()?->currentTeam ? auth()->user()->currentTeam->allowsPersonalDays() : false;
            @endphp
            <h2 class="font-semibold text-xl text-gray-800 leading-tight flex items-center space-x-2">
                <span>📅</span>
                <span>{{ $headerAllowsPersonalDays ? __('Calendario Anual de Vacaciones y Asuntos Propios') : __('Calendario Anual de Vacaciones') }}</span>
            </h2>
            <div class="flex items-center space-x-2">
                <a href="{{ route('calendar') }}" class="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-gray-100 hover:bg-gray-200 text-gray-700 transition-colors">
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <span>Vista Mensual / Semanal</span>
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-[96rem] mx-auto sm:px-6 lg:px-8">
            @livewire('annual-vacation-calendar')
        </div>
    </div>
</x-app-layout>
