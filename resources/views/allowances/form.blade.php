<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                💼 {{ $allowance->exists ? 'Editar Dieta y Desplazamiento' : 'Nueva Dieta y Desplazamiento' }}
            </h2>
            <a href="{{ route('allowances.index') }}" class="text-xs font-bold text-gray-500 hover:text-gray-800">← Volver al listado</a>
        </div>
    </x-slot>

    @php
        $isEdit = $allowance->exists;
        $v = fn(string $field, $default = '') => old($field, $isEdit ? ($allowance->{$field} ?? $default) : $default);
        $initDistanceKm      = (float) $v('distance_km', 0);
        $initKmRate          = (float) $v('km_rate', $userSettings->km_rate ?? 0.26);
        $initPublicTransport = (float) $v('public_transport_amount', 0);
        $initOtherTravel     = (float) $v('other_travel_amount', 0);
        $initHasRight        = (bool) $v('has_allowance_right', true);
        $initHalfDays        = (float) $v('half_diet_days', 0);
        $initHalfRate        = (float) $v('half_diet_rate', $userSettings->half_diet_rate ?? 20.42);
        $initFullDays        = (float) $v('full_diet_days', 0);
        $initFullRate        = (float) $v('full_diet_rate', $userSettings->full_diet_rate ?? 40.82);
        $initOvernightDays   = (float) $v('overnight_days', 0);
        $initOvernightRate   = (float) $v('overnight_rate', $userSettings->overnight_rate ?? 64.27);
        $initDestination     = (string) $v('destination', '');
        $defaultOrigin       = (string) ($userSettings->default_origin_address ?: $userSettings->municipality ?: $userSettings->entity_name ?: '');
        $savedRoutes         = \App\Models\AllowanceRoute::recentForUser(auth()->id(), 25);
    @endphp

    <div class="py-6 max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
        <form action="{{ $isEdit ? route('allowances.update', $allowance) : route('allowances.store') }}" method="POST" enctype="multipart/form-data"
              class="bg-white border border-gray-200 rounded-2xl p-6 shadow-sm space-y-6"
              x-data="{
                destination: @js($initDestination),
                distanceKm: {{ $initDistanceKm }},
                kmRate: {{ $initKmRate }},
                publicTransport: {{ $initPublicTransport }},
                otherTravel: {{ $initOtherTravel }},
                hasRight: {{ $initHasRight ? 'true' : 'false' }},
                halfDays: {{ $initHalfDays }},
                halfRate: {{ $initHalfRate }},
                fullDays: {{ $initFullDays }},
                fullRate: {{ $initFullRate }},
                overnightDays: {{ $initOvernightDays }},
                overnightRate: {{ $initOvernightRate }},
                showEntity: {{ empty($userSettings->entity_name) && !$isEdit ? 'true' : 'false' }},
                showRouteCalc: false,
                routeOrigin: @js($defaultOrigin),
                routeRoundTrip: true,
                routeTrips: 1,
                routeLoading: false,
                routeError: '',
                routeResult: null,
                savedRoutes: @js($savedRoutes),
                dismissedSuggestionId: null,
                norm(s) { return String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim(); },
                get matchedSavedRoute() {
                    const q = this.norm(this.destination);
                    if (!q || q.length < 2) return null;
                    const found = this.savedRoutes.find(r => {
                        const dk = this.norm(r.destination);
                        return dk === q || dk.includes(q) || q.includes(dk);
                    });
                    if (!found || found.id === this.dismissedSuggestionId) return null;
                    return found;
                },
                useSavedRoute(r, applyImmediately = false) {
                    this.destination = r.destination;
                    if (!this.routeOrigin.trim() && r.origin) this.routeOrigin = r.origin;
                    this.routeResult = { ...r };
                    this.routeError = '';
                    if (applyImmediately) {
                        this.distanceKm = this.suggestedTotalKm;
                        this.dismissedSuggestionId = r.id;
                    } else {
                        this.showRouteCalc = true;
                    }
                },
                get suggestedTotalKm() {
                    if (!this.routeResult) return 0;
                    const mult = (this.routeRoundTrip ? 2 : 1) * Math.max(1, Number(this.routeTrips || 1));
                    return +(Number(this.routeResult.one_way_km || 0) * mult).toFixed(2);
                },
                get ownVehicleTotal() { return +(Math.max(0, Number(this.distanceKm || 0)) * Math.max(0, Number(this.kmRate || 0))).toFixed(2); },
                get totalA() { return +(this.ownVehicleTotal + Math.max(0, Number(this.publicTransport || 0)) + Math.max(0, Number(this.otherTravel || 0))).toFixed(2); },
                get halfTotal() { return this.hasRight ? +(Math.max(0, Number(this.halfDays || 0)) * Math.max(0, Number(this.halfRate || 0))).toFixed(2) : 0; },
                get fullTotal() { return this.hasRight ? +(Math.max(0, Number(this.fullDays || 0)) * Math.max(0, Number(this.fullRate || 0))).toFixed(2) : 0; },
                get overnightTotal() { return this.hasRight ? +(Math.max(0, Number(this.overnightDays || 0)) * Math.max(0, Number(this.overnightRate || 0))).toFixed(2) : 0; },
                get totalB() { return +(this.halfTotal + this.fullTotal + this.overnightTotal).toFixed(2); },
                get totalAmount() { return +(this.totalA + this.totalB).toFixed(2); },
                fmt(n) { return Number(n || 0).toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'; },
                fmtKm(n) { return Number(n || 0).toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
                async calculateRoute(forceRefresh = false) {
                    this.routeError = '';
                    if (!this.routeOrigin.trim()) {
                        this.routeError = 'Indica una dirección de origen (o guárdala en tu configuración personal).';
                        return;
                    }
                    if (!this.destination.trim()) {
                        this.routeError = 'Indica el destino del desplazamiento para calcular la ruta.';
                        return;
                    }
                    this.routeLoading = true;
                    try {
                        const res = await fetch(@js(route('allowances.calculate-distance')), {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                            },
                            body: JSON.stringify({
                                origin: this.routeOrigin.trim(),
                                destination: this.destination.trim(),
                                round_trip: this.routeRoundTrip,
                                trips: Math.max(1, Number(this.routeTrips || 1)),
                                force_refresh: !!forceRefresh
                            })
                        });
                        const json = await res.json();
                        if (!res.ok || !json.success) {
                            this.routeError = json.message || 'No se pudo calcular la distancia.';
                            this.routeResult = null;
                        } else {
                            this.routeResult = json.route;
                        }
                    } catch (e) {
                        this.routeError = 'Error de conexión al calcular la ruta.';
                    } finally {
                        this.routeLoading = false;
                    }
                },
                applyCalculatedKm() {
                    if (!this.routeResult) return;
                    this.distanceKm = this.suggestedTotalKm;
                    this.showRouteCalc = false;
                }
              }">
            @csrf
            @if($isEdit) @method('PUT') @endif

            @if($errors->any())
                <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs">
                    <ul class="list-disc pl-4 space-y-1">
                        @foreach($errors->all() as $err) <li>{{ $err }}</li> @endforeach
                    </ul>
                </div>
            @endif

            <!-- Total resumen -->
            <div class="flex flex-wrap items-center justify-between gap-4 pb-4 border-b">
                <div>
                    <h3 class="text-sm font-bold uppercase text-teal-800">Datos del Desplazamiento / Evento</h3>
                    <p class="text-xs text-gray-500">Se sincronizará automáticamente con sientiaMTX si tienes el emparejamiento S2S activo.</p>
                </div>
                <div class="px-4 py-2 rounded-xl bg-teal-600 text-white text-right">
                    <div class="text-[10px] font-bold uppercase opacity-80">Total a indemnizar</div>
                    <div class="text-xl font-black" x-text="fmt(totalAmount)">0,00 €</div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-gray-600 mb-1">Asunto / Congreso / Motivo *</label>
                    <input type="text" name="title" value="{{ $v('title') }}" required placeholder="Ej. Feria de la Ciencia (Dos días)" class="w-full rounded-lg border-gray-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-600 mb-1">Destino / Localidad</label>
                    <input type="text" name="destination" x-model="destination" list="cth-saved-destinations" placeholder="Ej. Escúzar, Granada" class="w-full rounded-lg border-gray-300 text-sm">
                    <datalist id="cth-saved-destinations">
                        <template x-for="r in savedRoutes" :key="r.id">
                            <option :value="r.destination"></option>
                        </template>
                    </datalist>
                    <template x-if="matchedSavedRoute">
                        <div class="mt-2 p-2 rounded-lg bg-emerald-50 border border-emerald-200 text-xs space-y-1.5">
                            <div class="text-emerald-900">
                                💡 <strong>Ya usado:</strong> <span x-text="matchedSavedRoute.destination"></span>
                                (<strong x-text="fmtKm(matchedSavedRoute.one_way_km * 2) + ' km ida/vuelta'"></strong>)
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <button type="button" @click="useSavedRoute(matchedSavedRoute, true)" class="px-2 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px]">
                                    ✓ Usar <span x-text="fmtKm(matchedSavedRoute.one_way_km * 2)"></span> km
                                </button>
                                <button type="button" @click="useSavedRoute(matchedSavedRoute, false)" class="px-2 py-1 rounded bg-white border border-emerald-300 text-emerald-800 font-bold text-[11px]">
                                    ⚙️ Ajustar viajes
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 mb-1">Fecha del viaje *</label>
                    <input type="date" name="travel_date" value="{{ old('travel_date', $isEdit ? $allowance->travel_date?->format('Y-m-d') : now()->format('Y-m-d')) }}" required class="w-full rounded-lg border-gray-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-600 mb-1">Fecha fin (opcional)</label>
                    <input type="date" name="travel_end_date" value="{{ old('travel_end_date', $isEdit ? $allowance->travel_end_date?->format('Y-m-d') : '') }}" class="w-full rounded-lg border-gray-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-600 mb-1">Horario del viaje</label>
                    <input type="text" name="travel_schedule" value="{{ $v('travel_schedule') }}" placeholder="de 08:00 a 19:00 horas" class="w-full rounded-lg border-gray-300 text-sm">
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 mb-1">Fecha firma / justificante</label>
                    <input type="date" name="issue_date" value="{{ old('issue_date', $isEdit ? $allowance->issue_date?->format('Y-m-d') : now()->format('Y-m-d')) }}" class="w-full rounded-lg border-gray-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-600 mb-1">Estado</label>
                    <select name="status" class="w-full rounded-lg border-gray-300 text-sm font-bold">
                        @foreach(\App\Models\TravelAllowance::STATUS_LABELS as $sk => $sl)
                            <option value="{{ $sk }}" {{ $v('status', 'pending') === $sk ? 'selected' : '' }}>{{ $sl }}</option>
                        @endforeach
                    </select>
                </div>
                @if($isAdmin)
                <div>
                    <label class="block text-xs font-bold text-gray-600 mb-1">Trabajador</label>
                    <select name="user_id" class="w-full rounded-lg border-gray-300 text-sm">
                        @foreach($members as $m)
                            <option value="{{ $m->id }}" {{ (int) $v('user_id', auth()->id()) === (int) $m->id ? 'selected' : '' }}>{{ $m->name }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
            </div>

            <!-- BLOQUE A -->
            <div class="p-4 rounded-xl bg-gray-50 border border-gray-200 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <h4 class="text-xs font-bold uppercase text-gray-700">🚗 Bloque A — Gastos por Desplazamiento</h4>
                        <button type="button" @click="showRouteCalc = !showRouteCalc"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100">
                            🗺️ Calcular km automáticamente
                            <span class="text-[10px]" x-text="showRouteCalc ? '▲' : '▼'"></span>
                        </button>
                    </div>
                    <span class="text-xs font-black text-teal-700">TOTAL A): <span x-text="fmt(totalA)"></span></span>
                </div>

                <!-- ASISTENTE DE CÁLCULO DE KM -->
                <div x-show="showRouteCalc" x-transition class="p-3.5 rounded-xl bg-indigo-50/70 border border-indigo-200 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-xs font-bold text-indigo-800">🧭 Asistente de distancia por carretera (tú decides si aplicar o ajustar)</span>
                        <a href="{{ route('allowances.index') }}#config-entidad" target="_blank" class="text-[11px] font-bold text-indigo-600 hover:underline">📍 Configurar origen habitual</a>
                    </div>
                    <template x-if="savedRoutes.length > 0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="text-[11px] font-bold text-indigo-700">⭐ Tus destinos guardados:</span>
                            <template x-for="sr in savedRoutes.slice(0, 8)" :key="sr.id">
                                <button type="button" @click="useSavedRoute(sr, false)"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[11px] font-bold bg-white border border-indigo-200 text-indigo-800 hover:bg-indigo-100">
                                    📍 <span x-text="sr.destination"></span>
                                    <span class="opacity-65" x-text="'(' + fmtKm(sr.one_way_km) + ' km)'"></span>
                                </button>
                            </template>
                        </div>
                    </template>
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-end">
                        <div class="md:col-span-4">
                            <label class="block text-[11px] font-bold text-gray-600 mb-1">Origen</label>
                            <input type="text" x-model="routeOrigin" placeholder="Ej. Zafarraya, Granada" class="w-full rounded-lg border-indigo-200 text-xs">
                        </div>
                        <div class="md:col-span-4">
                            <label class="block text-[11px] font-bold text-gray-600 mb-1">Destino</label>
                            <input type="text" x-model="destination" placeholder="Ej. Escúzar, Granada" class="w-full rounded-lg border-indigo-200 text-xs">
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-[11px] font-bold text-gray-600 mb-1">Nº viajes / días</label>
                            <input type="number" min="1" max="60" step="1" x-model.number="routeTrips" class="w-full rounded-lg border-indigo-200 text-xs font-bold">
                        </div>
                        <div class="md:col-span-2">
                            <button type="button" @click="calculateRoute()" :disabled="routeLoading"
                                    class="w-full px-3 py-2 rounded-lg text-xs font-bold bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white">
                                <span x-show="!routeLoading">✨ Calcular</span>
                                <span x-show="routeLoading">⏳...</span>
                            </button>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[11px] font-bold text-gray-600">Trayecto:</span>
                        <button type="button" @click="routeRoundTrip = true"
                                :class="routeRoundTrip ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-700 border-gray-300'"
                                class="px-2.5 py-1 rounded-lg text-xs font-bold border">⇄ Ida y vuelta (×2)</button>
                        <button type="button" @click="routeRoundTrip = false"
                                :class="!routeRoundTrip ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-700 border-gray-300'"
                                class="px-2.5 py-1 rounded-lg text-xs font-bold border">→ Solo ida (×1)</button>
                    </div>
                    <template x-if="routeError">
                        <div class="p-2.5 rounded-lg bg-red-50 border border-red-200 text-xs text-red-700 font-semibold" x-text="routeError"></div>
                    </template>
                    <template x-if="routeResult">
                        <div class="p-3 rounded-lg bg-white border border-indigo-200 flex flex-wrap items-center justify-between gap-3">
                            <div class="text-xs space-y-0.5">
                                <div class="font-bold text-gray-800">
                                    <span x-text="routeResult.origin_resolved"></span> → <span x-text="routeResult.destination_resolved"></span>
                                </div>
                                <div class="text-[11px] text-gray-500">
                                    Solo ida: <strong x-text="fmtKm(routeResult.one_way_km) + ' km'"></strong>
                                    <template x-if="routeResult.duration_minutes">
                                        <span> · ~<span x-text="routeResult.duration_minutes"></span> min</span>
                                    </template>
                                    <span> · <span x-text="routeResult.provider"></span></span>
                                    <template x-if="routeResult.from_database">
                                        <button type="button" @click="calculateRoute(true)" class="ml-1.5 text-indigo-600 hover:underline font-bold">
                                            ↻ Recalcular online
                                        </button>
                                    </template>
                                </div>
                                <div class="font-black text-indigo-700">
                                    <span x-text="fmtKm(routeResult.one_way_km)"></span> km
                                    <span x-text="routeRoundTrip ? ' × 2 (ida y vuelta)' : ' × 1 (solo ida)'"></span>
                                    <template x-if="Number(routeTrips || 1) > 1">
                                        <span> × <span x-text="routeTrips"></span> viajes</span>
                                    </template>
                                    = <span class="underline" x-text="fmtKm(suggestedTotalKm) + ' km'"></span>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <a :href="routeResult.google_maps_url" target="_blank" rel="noopener" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-gray-100 text-gray-700 hover:bg-gray-200">🗺️ Google Maps ↗</a>
                                <button type="button" @click="applyCalculatedKm()" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white">
                                    ✓ Aplicar <span x-text="fmtKm(suggestedTotalKm)"></span> km
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
                <div class="grid grid-cols-2 md:grid-cols-5 gap-3 items-end">
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Distancia (km)</label>
                        <input type="number" step="0.01" min="0" name="distance_km" x-model.number="distanceKm" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">€/km</label>
                        <input type="number" step="0.0001" min="0" name="km_rate" x-model.number="kmRate" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Vehículo propio</label>
                        <div class="px-3 py-2 rounded-lg bg-teal-50 border border-teal-200 text-sm font-bold text-teal-700" x-text="fmt(ownVehicleTotal)"></div>
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Transporte público (€)</label>
                        <input type="number" step="0.01" min="0" name="public_transport_amount" x-model.number="publicTransport" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Peajes / Parking (€)</label>
                        <input type="number" step="0.01" min="0" name="other_travel_amount" x-model.number="otherTravel" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                </div>
                <div class="max-w-xs">
                    <label class="block text-xs text-gray-500 mb-1">Matrícula (opcional)</label>
                    <input type="text" name="vehicle_plate" value="{{ $v('vehicle_plate', $userSettings->default_vehicle_plate) }}" class="w-full rounded-lg border-gray-300 text-sm uppercase">
                </div>
            </div>

            <!-- BLOQUE B -->
            <div class="p-4 rounded-xl bg-gray-50 border border-gray-200 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-3">
                        <h4 class="text-xs font-bold uppercase text-gray-700">🍽️ Bloque B — Clase de Dieta</h4>
                        <label class="inline-flex items-center gap-2 text-xs font-bold text-teal-800 cursor-pointer">
                            <input type="hidden" name="has_allowance_right" :value="hasRight ? 1 : 0">
                            <input type="checkbox" x-model="hasRight" class="rounded text-teal-600"> Con derecho a dieta (SI)
                        </label>
                    </div>
                    <span class="text-xs font-black text-teal-700">TOTAL B): <span x-text="fmt(totalB)"></span></span>
                </div>
                <div class="space-y-2" x-show="hasRight" x-transition>
                    <div class="grid grid-cols-4 gap-3 items-center bg-white p-3 rounded-lg border">
                        <span class="text-xs font-bold">1. Media Dieta</span>
                        <input type="number" step="0.5" min="0" name="half_diet_days" x-model.number="halfDays" placeholder="Días" class="rounded-lg border-gray-300 text-sm">
                        <input type="number" step="0.01" min="0" name="half_diet_rate" x-model.number="halfRate" placeholder="€/día" class="rounded-lg border-gray-300 text-sm">
                        <div class="text-right font-bold text-teal-700 text-sm" x-text="fmt(halfTotal)"></div>
                    </div>
                    <div class="grid grid-cols-4 gap-3 items-center bg-white p-3 rounded-lg border">
                        <span class="text-xs font-bold">2. Dieta Entera</span>
                        <input type="number" step="0.5" min="0" name="full_diet_days" x-model.number="fullDays" placeholder="Días" class="rounded-lg border-gray-300 text-sm">
                        <input type="number" step="0.01" min="0" name="full_diet_rate" x-model.number="fullRate" placeholder="€/día" class="rounded-lg border-gray-300 text-sm">
                        <div class="text-right font-bold text-teal-700 text-sm" x-text="fmt(fullTotal)"></div>
                    </div>
                    <div class="grid grid-cols-4 gap-3 items-center bg-white p-3 rounded-lg border">
                        <span class="text-xs font-bold">3. Pernoctar</span>
                        <input type="number" step="0.5" min="0" name="overnight_days" x-model.number="overnightDays" placeholder="Noches" class="rounded-lg border-gray-300 text-sm">
                        <input type="number" step="0.01" min="0" name="overnight_rate" x-model.number="overnightRate" placeholder="€/noche" class="rounded-lg border-gray-300 text-sm">
                        <div class="text-right font-bold text-teal-700 text-sm" x-text="fmt(overnightTotal)"></div>
                    </div>
                </div>
            </div>

            <!-- ENTIDAD / AUTORIZANTE -->
            <div class="p-4 rounded-xl border border-gray-200">
                <button type="button" @click="showEntity = !showEntity" class="w-full flex justify-between text-xs font-bold uppercase text-gray-600">
                    <span>🏛️ Datos de Entidad, Autorizante y Firmas para el PDF</span>
                    <span class="text-teal-700" x-text="showEntity ? 'Ocultar ▲' : 'Mostrar / Editar ▼'"></span>
                </button>
                <div x-show="showEntity" class="mt-4 grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Entidad</label>
                        <input type="text" name="entity_name" value="{{ $v('entity_name', $userSettings->entity_name) }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Municipio</label>
                        <input type="text" name="municipality" value="{{ $v('municipality', $userSettings->municipality) }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Categoría beneficiario</label>
                        <input type="text" name="beneficiary_role" value="{{ $v('beneficiary_role', $userSettings->beneficiary_role_default) }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Tratamiento beneficiario</label>
                        <input type="text" name="beneficiary_treatment" value="{{ $v('beneficiary_treatment', $userSettings->beneficiary_treatment ?: 'D.') }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs text-gray-500 mb-1">Nombre beneficiario</label>
                        <input type="text" name="beneficiary_name" value="{{ $v('beneficiary_name', $userSettings->beneficiary_name_default ?: auth()->user()->name) }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Tratamiento autorizante</label>
                        <input type="text" name="authorizer_treatment" value="{{ $v('authorizer_treatment', $userSettings->authorizer_treatment) }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Nombre autorizante</label>
                        <input type="text" name="authorizer_name" value="{{ $v('authorizer_name', $userSettings->authorizer_name) }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Cargo autorizante</label>
                        <input type="text" name="authorizer_role" value="{{ $v('authorizer_role', $userSettings->authorizer_role) }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Pie firma izquierdo</label>
                        <input type="text" name="left_signature_label" value="{{ $v('left_signature_label', $userSettings->left_signature_label) }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs text-gray-500 mb-1">Pie firma derecho</label>
                        <input type="text" name="right_signature_label" value="{{ $v('right_signature_label', $userSettings->right_signature_label) }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-gray-600 mb-1">Observaciones</label>
                <textarea name="description" rows="3" class="w-full rounded-lg border-gray-300 text-sm">{{ $v('description') }}</textarea>
            </div>

            @if(!$isEdit)
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 space-y-2">
                    <div class="text-xs font-bold uppercase text-amber-800">🧾 Tickets de Gasto (opcional)</div>
                    <select name="receipt_type" class="w-full rounded-lg border-amber-200 text-xs">
                        @foreach(\App\Models\TravelAllowance::RECEIPT_TYPES as $rk => $rl)
                            <option value="{{ $rk }}">{{ $rl }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="receipt_label" placeholder="Concepto..." class="w-full rounded-lg border-amber-200 text-xs">
                    <input type="number" step="0.01" min="0" name="receipt_amount" placeholder="Importe (€)" class="w-full rounded-lg border-amber-200 text-xs">
                    <input type="file" name="receipt_files[]" multiple accept=".pdf,image/*" class="text-xs w-full">
                </div>
                <div class="p-4 rounded-xl bg-sky-50 border border-sky-200 space-y-2">
                    <div class="text-xs font-bold uppercase text-sky-800">📜 Documentos Acreditativos (opcional)</div>
                    <p class="text-[11px] text-sky-700">Acta de reunión, certificado, título/diploma de congreso…</p>
                    <select name="accreditation_type" class="w-full rounded-lg border-sky-200 text-xs">
                        @foreach(\App\Models\TravelAllowance::ACCREDITATION_TYPES as $ak => $al)
                            <option value="{{ $ak }}">{{ $al }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="accreditation_label" placeholder="Ej. Acta reunión, Diploma..." class="w-full rounded-lg border-sky-200 text-xs">
                    <input type="file" name="accreditation_files[]" multiple accept=".pdf,image/*,.doc,.docx,.odt" class="text-xs w-full">
                </div>
                <div class="p-4 rounded-xl bg-gray-50 border border-gray-200 space-y-2">
                    <div class="text-xs font-bold uppercase text-gray-700">📎 Adjuntos Generales (opcional)</div>
                    <p class="text-[11px] text-gray-500">Programa, presentaciones, notas u otros archivos.</p>
                    <input type="file" name="attachment_files[]" multiple class="text-xs w-full">
                </div>
            </div>
            @endif

            <div class="flex justify-end gap-3 pt-4 border-t">
                <a href="{{ route('allowances.index') }}" class="px-4 py-2 rounded-lg bg-gray-100 text-gray-700 text-xs font-bold">Cancelar</a>
                <button type="submit" class="px-6 py-2 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold shadow-sm">
                    {{ $isEdit ? '💾 Guardar cambios' : '✅ Crear dieta' }}
                </button>
            </div>
        </form>
    </div>
</x-app-layout>
