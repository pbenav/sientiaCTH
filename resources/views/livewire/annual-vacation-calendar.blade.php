<div class="space-y-6">
    {{-- Top bar: feedback alert, controls (Worker selector, Year navigator, Tool palette, Actions) --}}
    
    {{-- Flash Feedback --}}
    @if ($feedbackMessage)
        <div wire:key="feedback-{{ $feedbackNonce }}"
             x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4500)" 
             class="no-print p-4 rounded-xl shadow-sm border transition-all duration-300 {{ $feedbackType === 'error' ? 'bg-red-50 border-red-200 text-red-800' : ($feedbackType === 'info' ? 'bg-blue-50 border-blue-200 text-blue-800' : 'bg-emerald-50 border-emerald-200 text-emerald-800') }}">
            <div class="flex items-center justify-between">
                <div class="flex items-center space-x-2">
                    @if ($feedbackType === 'error')
                        <svg class="w-5 h-5 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    @elseif ($feedbackType === 'info')
                        <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    @else
                        <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    @endif
                    <span class="text-sm font-medium">{{ $feedbackMessage }}</span>
                </div>
                <button type="button" @click="show = false" class="text-gray-400 hover:text-gray-600">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>
    @endif

    {{-- Main Header & Controls card (Hidden on print) --}}
    <div class="no-print bg-white p-5 rounded-2xl shadow-sm border border-gray-100 space-y-5">
        {{-- Row 1: Worker selection (if admin), Year navigation, Mode toggle & Print --}}
        <div class="flex flex-col lg:flex-row items-center justify-between gap-4">
            {{-- Left: Year & Worker --}}
            <div class="flex flex-wrap items-center gap-3 w-full lg:w-auto">
                {{-- Year navigation buttons --}}
                <div class="inline-flex items-center bg-gray-50 border border-gray-200 rounded-xl p-1 shadow-inner">
                    <button wire:click="setYear({{ $year - 1 }})" 
                            title="Año anterior"
                            class="p-2 text-gray-600 hover:text-indigo-600 hover:bg-white rounded-lg transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                    </button>
                    <span class="px-4 text-xl font-bold tracking-tight text-gray-900 select-none">
                        {{ $year }}
                    </span>
                    <button wire:click="setYear({{ $year + 1 }})" 
                            title="Año siguiente"
                            class="p-2 text-gray-600 hover:text-indigo-600 hover:bg-white rounded-lg transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </button>
                </div>

                {{-- Worker Selector for Admins/Inspectors --}}
                @if ($canManageUsers && count($teamWorkers) > 0)
                    <div class="flex items-center space-x-2">
                        <label for="userSelect" class="text-xs font-semibold text-gray-500 uppercase tracking-wider hidden sm:inline">
                            Trabajador:
                        </label>
                        <select id="userSelect" wire:model.live="selectedUserId" 
                                class="bg-gray-50 border border-gray-200 text-gray-800 text-sm rounded-xl focus:ring-indigo-500 focus:border-indigo-500 py-2 px-3 pr-8 shadow-sm font-medium">
                            @foreach ($teamWorkers as $worker)
                                @php
                                    $displayName = $worker->family_name1 ? trim($worker->family_name1 . ', ' . $worker->name) : $worker->name;
                                @endphp
                                <option value="{{ $worker->id }}">
                                    {{ $displayName }} {{ $worker->id === Auth::id() ? '(Tú)' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <div class="text-sm font-medium text-gray-700 bg-gray-50 py-1.5 px-3 rounded-lg border border-gray-200">
                        👤 {{ $targetUser?->family_name1 ? trim($targetUser->family_name1 . ', ' . $targetUser->name) : $targetUser?->name }}
                    </div>
                @endif
            </div>

            {{-- Right: View mode tabs & Print button --}}
            <div class="flex items-center space-x-3 w-full lg:w-auto justify-end">
                {{-- Tabs: Calendar / Optimization Assistant --}}
                <div class="inline-flex bg-gray-100 p-1 rounded-xl text-xs font-semibold">
                    <button wire:click="$set('viewMode', 'calendar')" 
                            class="px-3.5 py-2 rounded-lg transition-all flex items-center space-x-1.5 {{ $viewMode === 'calendar' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-900' }}">
                        <svg class="w-4 h-4 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        <span>Calendario Anual</span>
                    </button>
                    <button wire:click="$set('viewMode', 'optimizer')" 
                            class="px-3.5 py-2 rounded-lg transition-all flex items-center space-x-1.5 {{ $viewMode === 'optimizer' ? 'bg-white text-amber-700 shadow-sm' : 'text-gray-600 hover:text-gray-900' }}">
                        <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        <span>Asistente Maximizar Días</span>
                    </button>
                </div>

                {{-- Documento para Instancia (rango de fechas) --}}
                <div class="inline-block"
                     x-data="{
                        openModal: false,
                        from: '{{ $year }}-01-01',
                        to: '{{ $year }}-12-31',
                        types: 'all',
                        observations: '',
                        copying: false,
                        copied: false,
                        copyError: '',
                        buildQuery(inlineVal) {
                            const p = new URLSearchParams({
                                from: this.from,
                                to: this.to,
                                user_id: '{{ $targetUser?->id ?? Auth::id() }}',
                                types: this.types,
                                observations: this.observations,
                                inline: inlineVal
                            });
                            return p.toString();
                        },
                        openPdf(inlineVal) {
                            if (!this.from || !this.to || this.from > this.to) {
                                alert('Revisa el rango de fechas: la fecha de inicio debe ser anterior o igual a la de fin.');
                                return;
                            }
                            const url = '{{ route('calendar.annual.leave-request.pdf') }}?' + this.buildQuery(inlineVal);
                            if (inlineVal === '1') {
                                window.open(url, '_blank');
                            } else {
                                window.location.href = url;
                            }
                        },
                        async copyText() {
                            if (!this.from || !this.to || this.from > this.to) {
                                alert('Revisa el rango de fechas.');
                                return;
                            }
                            this.copying = true;
                            this.copied = false;
                            this.copyError = '';
                            try {
                                const res = await fetch('{{ route('calendar.annual.leave-request.text') }}?' + this.buildQuery('1'), {
                                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                                });
                                const data = await res.json().catch(() => ({}));
                                if (!res.ok || !data.ok) throw new Error('No se pudo generar el texto.');
                                await navigator.clipboard.writeText(data.text);
                                this.copied = true;
                                setTimeout(() => this.copied = false, 3000);
                            } catch (e) {
                                this.copyError = 'No se pudo copiar al portapapeles.';
                            } finally {
                                this.copying = false;
                            }
                        }
                     }">
                    <button type="button" @click="openModal = true"
                            class="inline-flex items-center space-x-1.5 px-3.5 py-2 bg-teal-600 hover:bg-teal-700 text-white rounded-xl text-xs font-semibold shadow-sm transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <span>Documento Instancia</span>
                    </button>

                    {{-- Modal rango de fechas --}}
                    <div x-show="openModal" x-cloak x-transition.opacity
                         class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 backdrop-blur-sm p-4">
                        <div @click.outside="openModal = false"
                             class="bg-white rounded-2xl shadow-2xl border border-gray-200 max-w-lg w-full p-6 space-y-4 text-left">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <h3 class="text-base font-bold text-gray-900">
                                        📄 Generar documento para instancia
                                    </h3>
                                    <p class="text-xs text-gray-500 mt-0.5">
                                        Trabajador: <strong>{{ $targetUser?->family_name1 ? trim($targetUser->family_name1 . ', ' . $targetUser->name) : $targetUser?->name }}</strong>
                                    </p>
                                </div>
                                <button type="button" @click="openModal = false" class="text-gray-400 hover:text-gray-600">✕</button>
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Fecha desde</label>
                                    <input type="date" x-model="from" class="w-full rounded-xl border-gray-300 text-sm">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Fecha hasta</label>
                                    <input type="date" x-model="to" class="w-full rounded-xl border-gray-300 text-sm">
                                </div>
                            </div>

                            <div class="flex flex-wrap gap-1.5">
                                <button type="button"
                                        @click="from = '{{ $year }}-01-01'; to = '{{ $year }}-12-31'"
                                        class="px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-gray-200 text-[11px] font-semibold text-gray-700">
                                    Todo {{ $year }}
                                </button>
                                <button type="button"
                                        @click="from = '{{ now()->startOfMonth()->format('Y-m-d') }}'; to = '{{ now()->endOfMonth()->format('Y-m-d') }}'"
                                        class="px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-gray-200 text-[11px] font-semibold text-gray-700">
                                    Mes actual
                                </button>
                                <button type="button"
                                        @click="from = '{{ now()->addMonthNoOverflow()->startOfMonth()->format('Y-m-d') }}'; to = '{{ now()->addMonthNoOverflow()->endOfMonth()->format('Y-m-d') }}'"
                                        class="px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-gray-200 text-[11px] font-semibold text-gray-700">
                                    Próximo mes
                                </button>
                            </div>

                            @if($allowsPersonalDays)
                                <div>
                                    <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Incluir días de</label>
                                    <select x-model="types" class="w-full rounded-xl border-gray-300 text-sm">
                                        <option value="all">Vacaciones y Asuntos Propios</option>
                                        <option value="vacation">Solo Vacaciones</option>
                                        <option value="personal">Solo Asuntos Propios</option>
                                    </select>
                                </div>
                            @endif

                            <div>
                                <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Observaciones / Motivo (opcional)</label>
                                <textarea x-model="observations" rows="2" placeholder="Ej. Solicitud de disfrute conforme al cuadrante anual..."
                                          class="w-full rounded-xl border-gray-300 text-sm"></textarea>
                            </div>

                            <div x-show="copied" class="p-2.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">
                                ✅ Texto copiado al portapapeles, listo para pegar en la instancia.
                            </div>
                            <div x-show="copyError" class="p-2.5 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs font-semibold" x-text="copyError"></div>

                            <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-gray-100">
                                <button type="button" @click="copyText()" :disabled="copying"
                                        class="px-3 py-2 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-800 text-xs font-bold transition-colors disabled:opacity-50">
                                    📋 <span x-text="copying ? 'Copiando...' : 'Copiar texto'"></span>
                                </button>
                                <button type="button" @click="openPdf('1')"
                                        class="px-3 py-2 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-xs font-bold transition-colors">
                                    👁️ Ver PDF
                                </button>
                                <button type="button" @click="openPdf('0')"
                                        class="px-4 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold shadow-sm transition-colors">
                                    📥 Descargar PDF
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Print Button --}}
                <button type="button" onclick="window.print()" 
                        class="inline-flex items-center space-x-1.5 px-3.5 py-2 bg-white border border-gray-200 text-gray-700 rounded-xl hover:bg-gray-50 text-xs font-semibold shadow-sm transition-colors">
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    <span>Imprimir</span>
                </button>
            </div>
        </div>

        {{-- Row 2: Interactive Tool Selector (Pen tool for clicking days) --}}
        @if ($viewMode === 'calendar')
            <div class="pt-3 border-t border-gray-100 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center space-x-2">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">
                        Herramienta activa al hacer clic:
                    </span>
                </div>
                @php
                    $vacColor = $teamColors['vacation_current']['bg'] ?? '#22c55e';
                    $vacText = $teamColors['vacation_current']['text'] ?? '#ffffff';
                    $vacLabel = $teamColors['vacation_current']['label'] ?? 'Vacaciones';

                    $carryColor = $teamColors['vacation_previous']['bg'] ?? '#06b6d4';
                    $carryText = $teamColors['vacation_previous']['text'] ?? '#ffffff';

                    $persColor = $teamColors['personal']['bg'] ?? '#f97316';
                    $persText = $teamColors['personal']['text'] ?? '#ffffff';
                    $persLabel = $teamColors['personal']['label'] ?? 'Asuntos Propios';
                @endphp
                <div class="flex flex-wrap items-center gap-2">
                    {{-- Tool 0: Modo Ciclo (rota automáticamente entre los estados disponibles en cada clic) --}}
                    <button type="button" wire:click="setTool('cycle')"
                            title="{{ $allowsPersonalDays ? 'Cada clic sobre un día rota al siguiente estado disponible (Vacaciones → Remanente en enero → Asuntos Propios → Vacío)' : 'Cada clic sobre un día rota al siguiente estado disponible (Vacaciones → Remanente en enero → Vacío)' }}"
                            class="px-3 py-1.5 rounded-xl text-xs font-semibold transition-all border flex items-center space-x-1.5 {{ $currentTool === 'cycle' ? 'bg-indigo-600 text-white border-indigo-600 ring-2 ring-indigo-300 ring-offset-1 shadow' : 'bg-indigo-50 text-indigo-800 border-indigo-200 hover:bg-indigo-100' }}">
                        <svg class="w-3.5 h-3.5 {{ $currentTool === 'cycle' ? 'text-white' : 'text-indigo-600' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        <span>Modo Ciclo</span>
                    </button>

                    {{-- Tool 1: Vacaciones año en curso (color del equipo) --}}
                    <button type="button" wire:click="setTool('toggle_vacation_current')"
                            style="{{ $currentTool === 'toggle_vacation_current' ? "background-color: {$vacColor}; color: {$vacText}; border-color: {$vacColor};" : "border-color: {$vacColor}; color: #1f2937;" }}"
                            class="px-3 py-1.5 rounded-xl text-xs font-semibold transition-all border flex items-center space-x-1.5 {{ $currentTool === 'toggle_vacation_current' ? 'ring-2 ring-offset-1 ring-gray-400 shadow' : 'bg-white hover:bg-gray-50' }}">
                        <span class="w-3 h-3 rounded-md inline-block border border-black/20" style="background-color: {{ $vacColor }};"></span>
                        <span>{{ $vacLabel }} {{ $year }}</span>
                    </button>

                    {{-- Tool 2: Vacaciones año anterior (Remanente) --}}
                    <button type="button" wire:click="setTool('toggle_vacation_previous')"
                            style="{{ $currentTool === 'toggle_vacation_previous' ? "background-color: {$carryColor}; color: {$carryText}; border-color: {$carryColor};" : "border-color: {$carryColor}; color: #1f2937;" }}"
                            class="px-3 py-1.5 rounded-xl text-xs font-semibold transition-all border flex items-center space-x-1.5 {{ $currentTool === 'toggle_vacation_previous' ? 'ring-2 ring-offset-1 ring-gray-400 shadow' : 'bg-white hover:bg-gray-50' }}">
                        <span class="w-3 h-3 rounded-md inline-block border border-black/20" style="background-color: {{ $carryColor }};"></span>
                        <span>{{ $vacLabel }} {{ $year - 1 }} (Remanente)</span>
                    </button>

                    {{-- Tool 3: Asuntos propios (solo si el equipo los tiene habilitados) --}}
                    @if ($allowsPersonalDays)
                        <button type="button" wire:click="setTool('toggle_personal')"
                                style="{{ $currentTool === 'toggle_personal' ? "background-color: {$persColor}; color: {$persText}; border-color: {$persColor};" : "border-color: {$persColor}; color: #1f2937;" }}"
                                class="px-3 py-1.5 rounded-xl text-xs font-semibold transition-all border flex items-center space-x-1.5 {{ $currentTool === 'toggle_personal' ? 'ring-2 ring-offset-1 ring-gray-400 shadow' : 'bg-white hover:bg-gray-50' }}">
                            <span class="w-3 h-3 rounded-full inline-block border border-black/20" style="background-color: {{ $persColor }};"></span>
                            <span>{{ $persLabel }}</span>
                        </button>
                    @endif

                    {{-- Tool 4: Limpiar / Borrar día --}}
                    <button type="button" wire:click="setTool('clear')"
                            class="px-3 py-1.5 rounded-xl text-xs font-semibold transition-all border flex items-center space-x-1.5 {{ $currentTool === 'clear' ? 'bg-gray-800 text-white border-gray-800 ring-2 ring-gray-400 ring-offset-1 shadow' : 'bg-gray-100 text-gray-700 border-gray-200 hover:bg-gray-200' }}">
                        <svg class="w-3.5 h-3.5 text-gray-500 {{ $currentTool === 'clear' ? 'text-white' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        <span>Borrar día</span>
                    </button>
                </div>
            </div>
        @endif
    </div>

    {{-- Printable Document Header (Only visible on print) --}}
    <div class="print-only hidden mb-2 pb-1 border-b border-gray-400">
        <div class="flex justify-between items-center text-xs">
            <div>
                <span class="text-base font-bold tracking-tight text-gray-900 uppercase">
                    CALENDARIO LABORAL {{ $year }}
                </span>
                <span class="ml-3 text-gray-700">
                    Trabajador: <strong class="text-gray-900">{{ $targetUser?->family_name1 ? trim($targetUser->family_name1 . ', ' . $targetUser->name) : $targetUser?->name }}</strong>
                    @if ($targetUser?->currentTeam)
                        | Equipo: <strong class="text-gray-900">{{ $targetUser->currentTeam->name }}</strong>
                    @endif
                </span>
            </div>
            <div class="text-right text-[10px] text-gray-500">
                <span>Fecha: {{ now()->format('d/m/Y') }}</span>
            </div>
        </div>
    </div>

    {{-- Quota & Metrics Summary Cards --}}
    @php
        $vacColor = $teamColors['vacation_current']['bg'] ?? '#22c55e';
        $vacText = $teamColors['vacation_current']['text'] ?? '#ffffff';
        $vacLabel = $teamColors['vacation_current']['label'] ?? 'Vacaciones';
        $carryColor = $teamColors['vacation_previous']['bg'] ?? '#06b6d4';
        $carryText = $teamColors['vacation_previous']['text'] ?? '#ffffff';
        $persColor = $teamColors['personal']['bg'] ?? '#f97316';
        $persText = $teamColors['personal']['text'] ?? '#ffffff';
        $persLabel = $teamColors['personal']['label'] ?? 'Asuntos Propios';
    @endphp
    <div class="summary-cards-grid grid grid-cols-1 {{ $allowsPersonalDays ? 'md:grid-cols-3' : 'md:grid-cols-2' }} gap-4">
        {{-- Card 1: Vacaciones Año en Curso --}}
        <div class="summary-card bg-white rounded-2xl p-4 shadow-sm border border-gray-200 border-l-4" style="border-left-color: {{ $vacColor }};">
            <div class="summary-card-header flex items-center justify-between mb-2">
                <div class="flex items-center space-x-2">
                    <span class="w-3 h-3 rounded-full inline-block" style="background-color: {{ $vacColor }};"></span>
                    <h3 class="text-sm font-bold text-gray-900">{{ $vacLabel }} {{ $year }}</h3>
                </div>
                <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                    Cupo: {{ $vacationQuotaCurrent }} {{ ($targetUser && $targetUser->vacation_calculation_type === 'natural') ? 'días naturales' : 'días laborables' }}
                </span>
            </div>
            <div class="summary-card-body grid grid-cols-3 gap-2 text-center pt-2 border-t border-gray-100">
                <div class="bg-gray-50 rounded-xl p-2">
                    <div class="text-xs text-gray-500 font-medium">Disfrutadas</div>
                    <div class="text-base font-bold text-gray-800">{{ $stats['vacation_current_used'] }}</div>
                </div>
                <div class="bg-gray-50 rounded-xl p-2">
                    <div class="text-xs text-gray-500 font-medium">Planificadas</div>
                    <div class="text-base font-bold text-emerald-700">{{ $stats['vacation_current_planned'] }}</div>
                </div>
                <div class="bg-emerald-50 rounded-xl p-2 border border-emerald-200">
                    <div class="text-xs text-emerald-800 font-semibold">Restantes</div>
                    <div class="text-base font-extrabold text-emerald-700">{{ $stats['vacation_current_remaining'] }}</div>
                </div>
            </div>
            @if (!empty($stats['vacation_current_next_year_carryover']) && $stats['vacation_current_next_year_carryover'] > 0)
                <div class="no-print mt-2 text-[11px] text-emerald-700 font-medium text-right bg-emerald-50/50 p-1 rounded">
                    ↳ {{ $stats['vacation_current_next_year_carryover'] }} día(s) disfrutado(s) en enero de {{ $year + 1 }} a cuenta de este cupo
                </div>
            @endif
        </div>

        {{-- Card 2: Vacaciones Año Anterior (Remanente) --}}
        <div class="summary-card bg-white rounded-2xl p-4 shadow-sm border border-gray-200 border-l-4" style="border-left-color: {{ $carryColor }};">
            <div class="summary-card-header flex items-center justify-between mb-2">
                <div class="flex items-center space-x-2">
                    <span class="w-3 h-3 rounded-full inline-block" style="background-color: {{ $carryColor }};"></span>
                    <h3 class="text-sm font-bold text-gray-900">{{ $vacLabel }} {{ $year - 1 }} (Remanente)</h3>
                </div>
                <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-cyan-50 text-cyan-700 border border-cyan-200">
                    Cupo: {{ $vacationQuotaPrevious }} {{ ($targetUser && $targetUser->vacation_calculation_type === 'natural') ? 'días naturales' : 'días laborables' }}
                </span>
            </div>
            <div class="summary-card-body grid grid-cols-3 gap-2 text-center pt-2 border-t border-gray-100">
                <div class="bg-gray-50 rounded-xl p-2">
                    <div class="text-xs text-gray-500 font-medium">Disfrutadas</div>
                    <div class="text-base font-bold text-gray-800">{{ $stats['vacation_previous_used'] }}</div>
                </div>
                <div class="bg-gray-50 rounded-xl p-2">
                    <div class="text-xs text-gray-500 font-medium">Planificadas</div>
                    <div class="text-base font-bold text-cyan-700">{{ $stats['vacation_previous_planned'] }}</div>
                </div>
                <div class="bg-cyan-50 rounded-xl p-2 border border-cyan-200">
                    <div class="text-xs text-cyan-800 font-semibold">Restantes</div>
                    <div class="text-base font-extrabold text-cyan-700">{{ $stats['vacation_previous_remaining'] }}</div>
                </div>
            </div>
            @php
                $prevDatesFormatted = collect($prevYearVacationDates ?? [])->map(fn($d) => \Carbon\Carbon::parse($d)->format('d/m'))->implode(', ');
            @endphp
            <div class="no-print mt-2 text-[11px] text-cyan-700/80 flex items-center justify-between gap-2"
                 title="{{ $prevDatesFormatted ? 'Días computados en ' . ($year - 1) . ': ' . $prevDatesFormatted : 'Sin días de vacaciones computados en ' . ($year - 1) }}">
                <span class="truncate cursor-help">
                    @if ($hasManualCarryoverOverride)
                        Ajustado manualmente (auto: {{ $autoCalculatedCarryover }})
                    @else
                        Cálculo {{ $year - 1 }}: {{ $vacationQuotaCurrent }} − {{ $prevYearVacationUsed }} usados
                    @endif
                </span>
                @if ($hasManualCarryoverOverride)
                    <button type="button" wire:click="resetCarryoverOverride" class="underline font-semibold text-cyan-800 hover:text-cyan-950 shrink-0">
                        Usar auto ({{ $autoCalculatedCarryover }})
                    </button>
                @endif
            </div>
        </div>

        {{-- Card 3: Asuntos Propios (TREBEP) - Solo si el equipo los tiene habilitados --}}
        @if ($allowsPersonalDays)
        <div class="summary-card bg-white rounded-2xl p-4 shadow-sm border border-gray-200 border-l-4" style="border-left-color: {{ $persColor }};">
            <div class="summary-card-header flex items-center justify-between mb-2">
                <div class="flex items-center space-x-2">
                    <span class="w-3 h-3 rounded-full inline-block" style="background-color: {{ $persColor }};"></span>
                    <h3 class="text-sm font-bold text-gray-900">{{ $persLabel }}</h3>
                </div>
                <div class="flex items-center space-x-1.5">
                    @if ($personalBalance && ($personalBalance->seniority_days > 0 || $personalBalance->global_extra_days > 0))
                        <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-orange-100 text-orange-800" title="{{ $personalBalance->base_days }} base + {{ $personalBalance->seniority_days }} antigüedad + {{ $personalBalance->global_extra_days }} adicionales">
                            {{ $personalBalance->base_days }}+{{ $personalBalance->seniority_days + $personalBalance->global_extra_days }}
                        </span>
                    @endif
                    <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-orange-50 text-orange-700 border border-orange-200">
                        Cupo: {{ $personalQuota }} días hábiles
                    </span>
                </div>
            </div>
            <div class="summary-card-body grid grid-cols-3 gap-2 text-center pt-2 border-t border-gray-100">
                <div class="bg-gray-50 rounded-xl p-2">
                    <div class="text-xs text-gray-500 font-medium">Disfrutados</div>
                    <div class="text-base font-bold text-gray-800">{{ $stats['personal_used'] }}</div>
                </div>
                <div class="bg-gray-50 rounded-xl p-2">
                    <div class="text-xs text-gray-500 font-medium">Planificados</div>
                    <div class="text-base font-bold text-orange-700">{{ $stats['personal_planned'] }}</div>
                </div>
                <div class="bg-orange-50 rounded-xl p-2 border border-orange-200">
                    <div class="text-xs text-orange-800 font-semibold">Restantes</div>
                    <div class="text-base font-extrabold text-orange-700">{{ $stats['personal_remaining'] }}</div>
                </div>
            </div>
            @if ($targetUser?->seniority_date)
                <div class="no-print mt-2 text-[11px] text-gray-400 text-right">
                    Antigüedad: {{ \Carbon\Carbon::parse($targetUser->seniority_date)->format('d/m/Y') }} 
                    @if ($personalBalance)
                        ({{ $personalBalance->seniority_days }} días extra TREBEP)
                    @endif
                </div>
            @endif
        </div>
        @endif
    </div>

    {{-- Main Content Area: Calendar vs Optimizer --}}
    @if ($viewMode === 'calendar')
        {{-- 12-Month Calendar Grid (3 columns on desktop, 1 on mobile, 4 columns on large print) --}}
        <div class="bg-white rounded-2xl p-5 shadow-sm border border-gray-100 print:shadow-none print:border-none print:p-0">
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-6 print:grid-cols-3 print:gap-3">
                @php
                    $months = [
                        1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
                        5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
                        9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
                    ];
                    $dayLabels = ['L', 'M', 'X', 'J', 'V', 'S', 'D'];
                @endphp

                @foreach ($months as $mNum => $mName)
                    @php
                        $firstDayOfMonth = \Carbon\Carbon::create($year, $mNum, 1);
                        $daysInMonth = $firstDayOfMonth->daysInMonth;
                        // ISO-8601 day of week: 1 (Monday) to 7 (Sunday)
                        $startDayOfWeek = $firstDayOfMonth->dayOfWeekIso;
                    @endphp

                    <div class="border border-gray-200 rounded-xl p-3 bg-white shadow-sm flex flex-col justify-between print:break-inside-avoid print:shadow-none print:border-gray-300">
                        {{-- Month Header --}}
                        <div class="text-center font-bold text-gray-800 text-sm pb-2 border-b border-gray-100 flex items-center justify-between px-1">
                            <span class="tracking-wide">{{ $mName }}</span>
                            <span class="text-[11px] font-normal text-gray-400">{{ $year }}</span>
                        </div>

                        {{-- Weekday Header --}}
                        <div class="grid grid-cols-7 gap-1 text-center font-semibold text-[11px] text-gray-400 py-1.5 border-b border-gray-50">
                            @foreach ($dayLabels as $idx => $label)
                                <div class="{{ $idx >= 5 ? 'text-red-400 font-bold' : '' }}">
                                    {{ $label }}
                                </div>
                            @endforeach
                        </div>

                        {{-- Days Grid --}}
                        <div class="grid grid-cols-7 gap-1 pt-1.5 text-center text-xs">
                            {{-- Empty leading cells --}}
                            @for ($i = 1; $i < $startDayOfWeek; $i++)
                                <div class="h-8"></div>
                            @endfor

                            {{-- Days of the month --}}
                            @for ($day = 1; $day <= $daysInMonth; $day++)
                                @php
                                    $currentDate = \Carbon\Carbon::create($year, $mNum, $day);
                                    $dateStr = $currentDate->format('Y-m-d');
                                    $dayOfWeekIso = $currentDate->dayOfWeekIso;
                                    $isWeekend = $dayOfWeekIso >= 6;
                                    $holiday = $holidays[$dateStr] ?? null;
                                    $assignment = $dayMap[$dateStr] ?? null;

                                    // Styling classes & inline team colors depending on status
                                    $dayClass = 'relative h-8 w-8 mx-auto flex items-center justify-center rounded-lg font-medium text-xs transition-all cursor-pointer select-none';
                                    $dayStyle = '';

                                    if ($holiday) {
                                        // Bank holiday: Red background with clear contrast
                                        $dayClass .= ' bg-red-600 text-white font-extrabold shadow-sm ring-2 ring-red-300 hover:bg-red-700';
                                    } elseif ($assignment && in_array($assignment['type'], ['vacation_current', 'vacation_previous', 'personal'], true)) {
                                        if ($assignment['type'] === 'vacation_current') {
                                            $dayClass .= ' font-bold shadow-sm hover:opacity-90 ring-1 ring-black/10';
                                            $dayStyle = "background-color: {$vacColor}; color: {$vacText};";
                                        } elseif ($assignment['type'] === 'vacation_previous') {
                                            $dayClass .= ' font-bold shadow-sm hover:opacity-90 ring-1 ring-black/10';
                                            $dayStyle = "background-color: {$carryColor}; color: {$carryText};";
                                        } elseif ($assignment['type'] === 'personal') {
                                            $dayClass .= ' font-bold shadow-sm hover:opacity-90 ring-1 ring-black/10';
                                            $dayStyle = "background-color: {$persColor}; color: {$persText};";
                                        }
                                    } elseif ($isWeekend) {
                                        // Weekend (Saturday & Sunday in red styling)
                                        $dayClass .= ' bg-red-50 text-red-600 font-bold hover:bg-red-100 border border-red-100';
                                    } else {
                                        // Normal weekday
                                        $dayClass .= ' text-gray-700 hover:bg-indigo-50 hover:text-indigo-600';
                                    }
                                @endphp

                                <div wire:key="day-{{ $dateStr }}-{{ $assignment ? $assignment['type'] : 'none' }}"
                                     wire:click="handleDayClick('{{ $dateStr }}')"
                                     title="{{ $holiday ? 'Festivo: ' . $holiday['name'] : ($assignment ? $assignment['description'] : ($isWeekend ? 'Fin de semana' : ($currentTool === 'cycle' ? 'Día laborable - Haz clic para rotar estado (Modo Ciclo)' : 'Día laborable - Haz clic para asignar'))) }}"
                                     style="{{ $dayStyle }}"
                                     class="{{ $dayClass }}">
                                    <span>{{ $day }}</span>
                                </div>
                            @endfor
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Legend Footer (matching user PDF notation) --}}
            <div class="mt-8 pt-4 border-t border-gray-200 flex flex-wrap items-center justify-between gap-4 text-xs text-gray-600">
                <div class="flex flex-wrap items-center gap-4">
                    <span class="font-bold text-gray-700">Leyenda:</span>
                    <div class="flex items-center space-x-1.5">
                        <span class="w-3.5 h-3.5 rounded border border-black/15 inline-block" style="background-color: {{ $vacColor }};"></span>
                        <span>{{ $vacLabel }} {{ $year }} ({{ $stats['vacation_current_total'] }}/{{ $vacationQuotaCurrent }} días)</span>
                    </div>
                    <div class="flex items-center space-x-1.5">
                        <span class="w-3.5 h-3.5 rounded border border-black/15 inline-block" style="background-color: {{ $carryColor }};"></span>
                        <span>{{ $vacLabel }} {{ $year - 1 }} Remanente ({{ $stats['vacation_previous_total'] }}/{{ $vacationQuotaPrevious }} días)</span>
                    </div>
                    @if ($allowsPersonalDays)
                        <div class="flex items-center space-x-1.5">
                            <span class="w-3.5 h-3.5 rounded-full border border-black/15 inline-block" style="background-color: {{ $persColor }};"></span>
                            <span>{{ $persLabel }} ({{ $stats['personal_total'] }}/{{ $personalQuota }} días)</span>
                        </div>
                    @endif
                    <div class="flex items-center space-x-1.5">
                        <span class="w-3.5 h-3.5 rounded bg-red-600 border border-red-700 text-white flex items-center justify-center font-bold text-[9px]"></span>
                        <span>Festivo Oficial / Trasladado</span>
                    </div>
                    <div class="flex items-center space-x-1.5">
                        <span class="w-3.5 h-3.5 rounded bg-red-50 border border-red-200 text-red-600 flex items-center justify-center font-bold text-[9px]">S/D</span>
                        <span>Sábado / Domingo</span>
                    </div>
                </div>
                <div class="text-gray-400 text-[11px]">
                    * Haz clic sobre cualquier día para activar/desactivar según la herramienta seleccionada.
                </div>
            </div>
        </div>
    @else
        {{-- Optimization Assistant View ("Asistente de maximización de vacaciones y puentes") --}}
        <div class="bg-white rounded-2xl p-6 shadow-sm border border-gray-100 space-y-6">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-4 border-b border-gray-100">
                <div>
                    <h2 class="text-lg font-bold text-gray-900 flex items-center space-x-2">
                        <svg class="w-5 h-5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        <span>Asistente Inteligente de Maximización de Vacaciones ({{ $year }})</span>
                    </h2>
                    <p class="text-sm text-gray-500 mt-1">
                        Detectamos automáticamente los festivos y fines de semana del equipo para proponerte los puentes y descansos con el máximo rendimiento (más días libres gastando menos cupo).
                    </p>
                </div>
                <button wire:click="$set('viewMode', 'calendar')" 
                        class="px-4 py-2 bg-gray-100 text-gray-700 hover:bg-gray-200 rounded-xl text-xs font-semibold transition-colors">
                    ← Volver al Calendario
                </button>
            </div>

            @if (empty($suggestions))
                <div class="p-8 text-center bg-gray-50 rounded-2xl border border-dashed border-gray-200">
                    <p class="text-sm text-gray-500">No se han detectado puentes inmediatos configurados en el calendario de festivos para este año.</p>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach ($suggestions as $sug)
                        <div class="border border-gray-200 hover:border-amber-300 rounded-2xl p-5 bg-gradient-to-br from-white to-amber-50/20 shadow-sm hover:shadow transition-all flex flex-col justify-between">
                            <div>
                                <div class="flex items-center justify-between mb-2">
                                    <h3 class="font-bold text-gray-900 text-base flex items-center space-x-2">
                                        <span>🌴</span>
                                        <span>{{ $sug['title'] }}</span>
                                    </h3>
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                        {{ $sug['multiplier'] }}
                                    </span>
                                </div>
                                <p class="text-sm text-gray-600 mb-4 leading-relaxed">
                                    {{ $sug['description'] }}
                                </p>
                                
                                <div class="flex items-center space-x-4 text-xs font-semibold text-gray-500 mb-4 bg-white p-2.5 rounded-xl border border-gray-100">
                                    <div class="flex items-center space-x-1">
                                        <span class="text-gray-400">Días a pedir:</span>
                                        <span class="text-amber-600 font-bold">{{ $sug['days_needed'] }} día(s)</span>
                                    </div>
                                    <div class="text-gray-300">|</div>
                                    <div class="flex items-center space-x-1">
                                        <span class="text-gray-400">Descanso total:</span>
                                        <span class="text-emerald-600 font-bold">{{ $sug['days_off'] }} días seguidos</span>
                                    </div>
                                </div>
                            </div>

                            <div class="pt-3 border-t border-gray-100 flex items-center justify-between gap-2">
                                <span class="text-xs text-gray-400">
                                    Período: {{ \Carbon\Carbon::parse($sug['start'])->format('d/m/Y') }} @if($sug['start'] !== $sug['end']) al {{ \Carbon\Carbon::parse($sug['end'])->format('d/m/Y') }} @endif
                                </span>
                                <div class="flex items-center space-x-2">
                                    <button type="button" wire:click="applySuggestion('{{ $sug['start'] }}', '{{ $sug['end'] }}', 'toggle_vacation_current')" 
                                            style="background-color: {{ $vacColor }}; color: {{ $vacText }};"
                                            class="px-3 py-1.5 hover:opacity-90 rounded-xl text-xs font-semibold shadow-sm transition-all">
                                        Pedir como {{ $vacLabel }}
                                    </button>
                                    @if ($allowsPersonalDays)
                                        <button type="button" wire:click="applySuggestion('{{ $sug['start'] }}', '{{ $sug['end'] }}', 'toggle_personal')" 
                                                style="background-color: {{ $persColor }}; color: {{ $persText }};"
                                                class="px-3 py-1.5 hover:opacity-90 rounded-xl text-xs font-semibold shadow-sm transition-all">
                                            {{ $persLabel }}
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    {{-- Admin Quotas Configuration Modal / Drawer --}}
    @if ($canManageUsers)
        <div x-data="{ openQuotaModal: false }" class="no-print">
            <div class="flex justify-end">
                <button type="button" @click="openQuotaModal = true" 
                        class="text-xs font-semibold text-indigo-600 hover:text-indigo-800 flex items-center space-x-1">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span>Configurar cupos anuales de {{ $targetUser?->name }}</span>
                </button>
            </div>

            {{-- Modal Backdrop & Panel --}}
            <div x-show="openQuotaModal" style="display: none;" 
                 class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4 bg-gray-900/60 backdrop-blur-sm"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0">
                <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-gray-100" 
                     @click.away="openQuotaModal = false">
                    <h3 class="text-lg font-bold text-gray-900 mb-2">
                        Configurar Cupos de {{ $targetUser?->name }} (Año {{ $year }})
                    </h3>
                    <p class="text-xs text-gray-500 mb-5">
                        {{ $allowsPersonalDays
                            ? 'Ajusta los días asignados de vacaciones del año, remanente del año anterior y días de asuntos propios.'
                            : 'Ajusta los días asignados de vacaciones del año y el remanente del año anterior.' }}
                    </p>

                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">
                                Cupo Vacaciones {{ $year }} (Días laborables):
                            </label>
                            <input type="number" wire:model.defer="vacationQuotaCurrent" min="0" max="60" 
                                   class="w-full text-sm rounded-xl border-gray-300 focus:border-emerald-500 focus:ring-emerald-500 shadow-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">
                                Remanente Vacaciones {{ $year - 1 }} no disfrutadas:
                            </label>
                            <input type="number" wire:model.defer="vacationQuotaPrevious" min="0" max="60" 
                                   class="w-full text-sm rounded-xl border-gray-300 focus:border-cyan-500 focus:ring-cyan-500 shadow-sm" />
                        </div>
                        @if ($allowsPersonalDays)
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">
                                    Días de Asuntos Propios:
                                </label>
                                <input type="number" wire:model.defer="personalQuota" min="0" max="30" 
                                       class="w-full text-sm rounded-xl border-gray-300 focus:border-orange-500 focus:ring-orange-500 shadow-sm" />
                            </div>
                        @endif
                    </div>

                    <div class="mt-6 flex justify-end space-x-3">
                        <button type="button" @click="openQuotaModal = false" 
                                class="px-4 py-2 bg-gray-100 text-gray-700 text-xs font-semibold rounded-xl hover:bg-gray-200 transition-colors">
                            Cancelar
                        </button>
                        <button type="button" wire:click="saveQuotas($wire.vacationQuotaCurrent, $wire.vacationQuotaPrevious, $wire.personalQuota); openQuotaModal = false" 
                                class="px-4 py-2 bg-indigo-600 text-white text-xs font-semibold rounded-xl hover:bg-indigo-700 shadow-sm transition-colors">
                            Guardar Cupos
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
    {{-- Print Stylesheet --}}
    <style>
    @media print {
        @page {
            size: A4 portrait;
            margin: 0.6cm 0.7cm 0.6cm 0.7cm;
        }
        .no-print, header, nav, aside, footer, #navigation-menu {
            display: none !important;
        }
        .print-only {
            display: block !important;
        }
        body, html {
            background: white !important;
            color: #111827 !important;
            font-size: 8pt !important;
            line-height: 1.15 !important;
            margin: 0 !important;
            padding: 0 !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        /* Contenedor principal compacto */
        .space-y-6 {
            margin: 0 !important;
            padding: 0 !important;
        }
        .space-y-6 > * + * {
            margin-top: 0.25rem !important;
        }

        /* Cuadros de resumen ultra compactos */
        .summary-cards-grid {
            display: grid !important;
            grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
            gap: 0.35rem !important;
            margin-bottom: 0.35rem !important;
        }
        .summary-card {
            padding: 0.25rem 0.4rem !important;
            border-radius: 0.35rem !important;
            border: 1px solid #d1d5db !important;
            box-shadow: none !important;
            background: #fafafa !important;
        }
        .summary-card-header {
            margin-bottom: 0.15rem !important;
        }
        .summary-card-header h3 {
            font-size: 8.5pt !important;
            font-weight: 700 !important;
        }
        .summary-card-header span {
            font-size: 7pt !important;
            padding: 0.05rem 0.25rem !important;
        }
        .summary-card-body {
            gap: 0.2rem !important;
            padding-top: 0.15rem !important;
            border-top: 1px solid #e5e7eb !important;
        }
        .summary-card-body > div {
            padding: 0.1rem 0.2rem !important;
            border-radius: 0.25rem !important;
        }
        .summary-card-body .text-xs {
            font-size: 6.5pt !important;
            line-height: 1 !important;
        }
        .summary-card-body .text-base {
            font-size: 8pt !important;
            font-weight: 800 !important;
            line-height: 1.1 !important;
        }

        /* Cuadrícula de meses compacta para 1 sola página (3 columnas x 4 filas) */
        .print\:grid-cols-3 {
            display: grid !important;
            grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
            gap: 0.3rem !important;
        }
        .print\:grid-cols-3 > div {
            padding: 0.2rem 0.3rem !important;
            border-radius: 0.35rem !important;
            border: 1px solid #d1d5db !important;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }

        /* Cabecera del mes */
        .print\:grid-cols-3 > div > div:first-child {
            font-size: 7.5pt !important;
            padding-bottom: 0.1rem !important;
        }

        /* Días de la semana */
        .print\:grid-cols-3 .grid-cols-7 {
            gap: 1px !important;
            font-size: 6.5pt !important;
            padding-top: 0.1rem !important;
            padding-bottom: 0.1rem !important;
        }

        /* Celdas de los días */
        .print\:grid-cols-3 .grid-cols-7 div {
            height: 1.15rem !important;
            width: 1.15rem !important;
            line-height: 1.15rem !important;
            font-size: 6.5pt !important;
            border-radius: 0.2rem !important;
            margin: 0 auto !important;
        }

        /* Leyenda inferior */
        .mt-8.pt-4.border-t {
            margin-top: 0.25rem !important;
            padding-top: 0.2rem !important;
            font-size: 6.5pt !important;
            border-top: 1px solid #9ca3af !important;
        }
        .mt-8.pt-4.border-t span {
            font-size: 6.5pt !important;
        }
        .mt-8.pt-4.border-t .w-3\.5 {
            width: 0.55rem !important;
            height: 0.55rem !important;
        }
    }
    </style>
</div>
