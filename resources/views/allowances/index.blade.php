<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight flex items-center gap-2">
                <span>💼</span> Dietas y Desplazamientos
            </h2>
            <a href="{{ route('allowances.create') }}"
               class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold shadow-sm transition">
                + Nueva Dieta
            </a>
        </div>
    </x-slot>

    @php
        $fmt = fn($v) => number_format((float) $v, 2, ',', '.') . ' €';
        $statusLabels = \App\Models\TravelAllowance::STATUS_LABELS;
        $selectableMap = $allowances->mapWithKeys(fn($a) => [$a->id => (float) $a->total_amount])->all();
        $canSyncMtx = !empty(config('services.mtx.url'))
            && (!empty(config('services.mtx.secret')) || auth()->user()->meta()->where('meta_key', 'mtx_s2s_secret')->exists());
    @endphp

    <div class="py-6 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6 pb-28"
         x-init="loadRecentExports()"
         x-data="{
            showSettings: window.location.hash === '#config-entidad',
            syncingMtx: false,
            exporting: false,
            clearingExports: false,
            exportJobs: [],
            exportError: '',
            downloadedUuids: {},
            previewWindows: {},
            pollTimer: null,
            selectedIds: [],
            amountsMap: @js($selectableMap),
            allIds: @js(array_keys($selectableMap)),
            includeSummary: true,
            includeTickets: true,
            includeAccreditations: true,
            includeAttachments: true,
            toggleAll(checked) { this.selectedIds = checked ? [...this.allIds] : []; },
            toggleOne(id) {
                const idx = this.selectedIds.indexOf(id);
                if (idx >= 0) this.selectedIds.splice(idx, 1);
                else this.selectedIds.push(id);
            },
            get allSelected() { return this.allIds.length > 0 && this.selectedIds.length === this.allIds.length; },
            get selectedTotal() {
                return this.selectedIds.reduce((acc, id) => acc + Number(this.amountsMap[id] || 0), 0);
            },
            fmtEur(n) { return Number(n || 0).toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'; },
            fmtBytes(b) {
                if (!b) return '';
                if (b >= 1048576) return (b / 1048576).toLocaleString('es-ES', { maximumFractionDigits: 1 }) + ' MB';
                return Math.max(1, Math.round(b / 1024)) + ' KB';
            },
            triggerDownload(job) {
                if (!job || !job.download_url || this.downloadedUuids[job.uuid]) return;
                this.downloadedUuids[job.uuid] = true;
                if (job.inline) {
                    const preWin = this.previewWindows[job.uuid];
                    if (preWin && !preWin.closed) {
                        preWin.location.href = job.download_url;
                        delete this.previewWindows[job.uuid];
                    } else {
                        const opened = window.open(job.download_url, '_blank');
                        if (!opened) {
                            this.exportError = 'El navegador bloqueó la ventana emergente de vista previa. Pulsa Abrir en la tarjeta de Cola de descargas recientes.';
                        }
                    }
                } else {
                    const a = document.createElement('a');
                    a.href = job.download_url;
                    a.download = job.file_name || '';
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                }
            },
            upsertExportJob(job) {
                const idx = this.exportJobs.findIndex(j => j.uuid === job.uuid);
                if (idx >= 0) this.exportJobs.splice(idx, 1, job);
                else this.exportJobs.unshift(job);
                if (this.exportJobs.length > 6) this.exportJobs = this.exportJobs.slice(0, 6);
            },
            async loadRecentExports() {
                try {
                    const res = await fetch('{{ route('exports.recent') }}', {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    const data = await res.json().catch(() => ({}));
                    if (res.ok && Array.isArray(data.jobs)) {
                        this.exportJobs = data.jobs;
                        data.jobs.forEach(j => { if (j.status === 'ready') this.downloadedUuids[j.uuid] = true; });
                        this.ensurePolling();
                    }
                } catch (_) {}
            },
            ensurePolling() {
                const hasActive = this.exportJobs.some(j => j.status === 'queued' || j.status === 'processing');
                if (hasActive && !this.pollTimer) {
                    this.pollTimer = setInterval(() => this.pollActiveExports(), 2500);
                } else if (!hasActive && this.pollTimer) {
                    clearInterval(this.pollTimer);
                    this.pollTimer = null;
                }
            },
            async pollActiveExports() {
                const active = this.exportJobs.filter(j => j.status === 'queued' || j.status === 'processing');
                if (active.length === 0) { this.ensurePolling(); return; }
                for (const j of active) {
                    try {
                        const res = await fetch(j.status_url, {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                        });
                        const data = await res.json().catch(() => ({}));
                        if (res.ok && data.job) {
                            this.upsertExportJob(data.job);
                            if (data.job.status === 'ready') {
                                this.triggerDownload(data.job);
                            } else if (data.job.status === 'failed' && this.previewWindows[data.job.uuid]) {
                                try { this.previewWindows[data.job.uuid].close(); } catch (_) {}
                                delete this.previewWindows[data.job.uuid];
                            }
                        }
                    } catch (_) {}
                }
                this.ensurePolling();
            },
            async deleteExportJob(job) {
                if (!job || !job.uuid) return;
                const url = job.delete_url || ('/exports/' + job.uuid);
                try {
                    const res = await fetch(url, {
                        method: 'DELETE',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    });
                    if (res.ok) {
                        this.exportJobs = this.exportJobs.filter(j => j.uuid !== job.uuid);
                        delete this.previewWindows[job.uuid];
                        this.ensurePolling();
                    }
                } catch (_) {}
            },
            async clearAllExports() {
                if (this.clearingExports || this.exportJobs.length === 0) return;
                if (!confirm('¿Eliminar todos los archivos generados en esta cola?')) return;
                this.clearingExports = true;
                try {
                    const res = await fetch('{{ route('exports.clear') }}', {
                        method: 'DELETE',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    });
                    if (res.ok) {
                        this.exportJobs = [];
                        this.previewWindows = {};
                        this.ensurePolling();
                    }
                } catch (_) {
                } finally {
                    this.clearingExports = false;
                }
            },
            async requestAsyncExport(url, method = 'POST', payload = null) {
                if (this.exporting) return;
                this.exporting = true;
                this.exportError = '';
                let preWin = null;
                if (payload && Number(payload.inline) === 1) {
                    preWin = window.open('about:blank', '_blank');
                    if (preWin && preWin.document && preWin.document.body) {
                        preWin.document.body.style.fontFamily = 'sans-serif';
                        preWin.document.body.style.padding = '24px';
                        preWin.document.body.style.color = '#334155';
                        preWin.document.body.textContent = '⏳ Generando vista previa PDF, espera un momento...';
                    }
                }
                try {
                    const opts = {
                        method,
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    };
                    if (method === 'POST' && payload) {
                        opts.headers['Content-Type'] = 'application/json';
                        opts.body = JSON.stringify(payload);
                    }
                    const res = await fetch(url, opts);
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.ok) {
                        throw new Error(data.message || 'No se pudo iniciar la exportación.');
                    }
                    if (data.job) {
                        this.downloadedUuids[data.job.uuid] = false;
                        if (preWin && !preWin.closed) {
                            this.previewWindows[data.job.uuid] = preWin;
                        }
                        this.upsertExportJob(data.job);
                        if (data.job.status === 'ready') {
                            this.triggerDownload(data.job);
                        } else if (data.job.status === 'failed') {
                            if (preWin && !preWin.closed) preWin.close();
                        } else {
                            this.ensurePolling();
                        }
                    } else if (preWin && !preWin.closed) {
                        preWin.close();
                    }
                } catch (e) {
                    if (preWin && !preWin.closed) preWin.close();
                    this.exportError = e.message || 'Error al solicitar la exportación.';
                } finally {
                    this.exporting = false;
                }
            },
            requestBatchExport(url, extra = {}) {
                if (this.selectedIds.length === 0) return;
                this.requestAsyncExport(url, 'POST', Object.assign({ ids: [...this.selectedIds] }, extra));
            },
            submitBatch(action, extra = {}, newTab = false) {
                if (this.selectedIds.length === 0) return;
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = action;
                if (newTab) form.target = '_blank';
                const csrf = document.createElement('input');
                csrf.type = 'hidden'; csrf.name = '_token'; csrf.value = '{{ csrf_token() }}';
                form.appendChild(csrf);
                this.selectedIds.forEach(id => {
                    const inp = document.createElement('input');
                    inp.type = 'hidden'; inp.name = 'ids[]'; inp.value = id;
                    form.appendChild(inp);
                });
                Object.entries(extra).forEach(([k, v]) => {
                    const inp = document.createElement('input');
                    inp.type = 'hidden'; inp.name = k; inp.value = v;
                    form.appendChild(inp);
                });
                document.body.appendChild(form);
                form.submit();
                form.remove();
            }
         }">
        @if(session('success'))
            <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-semibold">
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm font-semibold">
                {{ session('error') }}
            </div>
        @endif

        <!-- AVISOS Y COLA DE DESCARGAS EN SEGUNDO PLANO -->
        <div x-show="exportError !== ''" x-transition x-cloak
             class="p-4 rounded-xl bg-amber-50 border border-amber-300 text-amber-900 text-sm font-semibold flex items-center justify-between gap-3">
            <span x-text="exportError"></span>
            <button type="button" @click="exportError = ''" class="text-xs underline">Cerrar</button>
        </div>

        <div x-show="exportJobs.length > 0" x-transition x-cloak
             class="bg-white border border-sky-200 rounded-2xl p-4 shadow-sm">
            <div class="flex items-center justify-between gap-2 mb-2">
                <span class="text-xs font-bold uppercase tracking-wider text-sky-800">
                    📥 Cola de descargas recientes (disponibles 24h)
                </span>
                <div class="flex items-center gap-3">
                    <span class="hidden sm:inline text-xs text-gray-400">Generación protegida en segundo plano</span>
                    <button type="button"
                            @click="clearAllExports()"
                            :disabled="clearingExports"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 text-xs font-bold transition disabled:opacity-50">
                        🗑️ <span x-text="clearingExports ? 'Vaciando...' : 'Vaciar cola'"></span>
                    </button>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <template x-for="job in exportJobs" :key="job.uuid">
                    <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg border text-xs"
                         :class="{
                            'bg-amber-50 border-amber-200 text-amber-800': job.status === 'queued' || job.status === 'processing',
                            'bg-emerald-50 border-emerald-200 text-emerald-800': job.status === 'ready',
                            'bg-red-50 border-red-200 text-red-700': job.status === 'failed'
                         }">
                        <span x-show="job.status === 'queued'">⏳ En cola:</span>
                        <span x-show="job.status === 'processing'">⚙️ Generando:</span>
                        <span x-show="job.status === 'ready'" x-text="job.cached ? '⚡ Caché:' : '✅'"></span>
                        <span x-show="job.status === 'failed'">❌</span>
                        <span class="font-bold" x-text="job.label"></span>
                        <span x-show="job.file_size" class="text-[11px] opacity-75" x-text="'(' + fmtBytes(job.file_size) + ')'"></span>
                        <a x-show="job.status === 'ready' && job.download_url"
                           :href="job.download_url"
                           :target="job.inline ? '_blank' : '_self'"
                           class="px-2 py-0.5 rounded bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px]">
                            <span x-text="job.inline ? 'Abrir' : 'Descargar'"></span>
                        </a>
                        <span x-show="job.status === 'failed' && job.error_message" class="text-[11px]" x-text="job.error_message"></span>
                        <button type="button"
                                @click="deleteExportJob(job)"
                                title="Eliminar archivo de la cola"
                                class="ml-0.5 w-5 h-5 inline-flex items-center justify-center rounded hover:bg-black/10 text-current opacity-65 hover:opacity-100 transition">
                            ✕
                        </button>
                    </div>
                </template>
            </div>
        </div>

        <!-- FILTROS Y EXPORTACIÓN -->
        <div class="bg-white border border-gray-200 rounded-2xl p-5 shadow-sm space-y-4">
            <form method="GET" action="{{ route('allowances.index') }}" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Desde</label>
                    <input type="date" name="from" value="{{ $filters['from'] }}" class="w-full rounded-lg border-gray-300 text-sm">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Hasta</label>
                    <input type="date" name="to" value="{{ $filters['to'] }}" class="w-full rounded-lg border-gray-300 text-sm">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Estado</label>
                    <select name="status" class="w-full rounded-lg border-gray-300 text-sm">
                        <option value="">Todos</option>
                        @foreach($statusLabels as $k => $lbl)
                            <option value="{{ $k }}" {{ $filters['status'] === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                @if($isAdmin)
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Trabajador</label>
                    <select name="user_id" class="w-full rounded-lg border-gray-300 text-sm">
                        <option value="">Todos</option>
                        @foreach($members as $m)
                            <option value="{{ $m->id }}" {{ (string) $filters['user_id'] === (string) $m->id ? 'selected' : '' }}>{{ $m->name }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div class="{{ $isAdmin ? 'md:col-span-2' : 'md:col-span-4' }}">
                    <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Buscar</label>
                    <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Asunto, destino..." class="w-full rounded-lg border-gray-300 text-sm">
                </div>
                <div class="md:col-span-2 flex gap-2">
                    <button type="submit" class="flex-1 py-2 px-3 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold">Filtrar</button>
                    <a href="{{ route('allowances.index') }}" class="py-2 px-3 rounded-lg bg-gray-100 text-gray-700 text-xs font-semibold">Reset</a>
                </div>
            </form>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-gray-100">
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" @click="showSettings = !showSettings" id="config-entidad"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold bg-amber-50 text-amber-800 border border-amber-200 hover:bg-amber-100">
                        🏛️ Mi Entidad, Escudo y Tarifas <span x-text="showSettings ? '▲' : '▼'"></span>
                    </button>
                    @if($canSyncMtx)
                        <form method="POST" action="{{ route('allowances.sync.mtx') }}"
                              @submit="syncingMtx = true" class="inline">
                            @csrf
                            <button type="submit" :disabled="syncingMtx"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-xs font-bold bg-sky-50 text-sky-800 border border-sky-200 hover:bg-sky-100 transition disabled:opacity-50"
                                    title="Enviar todas tus dietas existentes de este equipo y tu configuración personal a sientiaMTX (sin duplicar)">
                                <span x-show="!syncingMtx">🔄 Sincronizar con MTX</span>
                                <span x-show="syncingMtx" x-cloak>⏳ Sincronizando con MTX...</span>
                            </button>
                        </form>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" :disabled="exporting"
                            @click="requestAsyncExport('{{ route('allowances.reports.pdf', $filters) }}', 'GET')"
                            class="px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-sm disabled:opacity-50">
                        📄 Exportar Informe PDF
                    </button>
                    <a href="{{ route('allowances.reports.csv', $filters) }}" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm">
                        📊 Exportar CSV / Excel
                    </a>
                </div>
            </div>
        </div>

        <!-- CONFIGURACIÓN PERSONAL DE ENTIDAD, ESCUDO Y TARIFAS -->
        <div x-show="showSettings" x-transition class="bg-white border-2 border-teal-200 rounded-2xl p-6 shadow-md">
            <h3 class="text-sm font-bold uppercase tracking-wider text-teal-800 mb-1">🏛️ Mi Configuración Personal de Entidad, Escudo y Tarifas</h3>
            <p class="text-xs text-gray-500 mb-4">Configurable de forma individual por usuario (ideal cuando el equipo agrupa personal de distintas administraciones). Se sincroniza también con sientiaMTX si tienes la integración activa.</p>

            <form action="{{ route('allowances.settings.update') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1">Entidad / Ayuntamiento</label>
                        <input type="text" name="entity_name" value="{{ old('entity_name', $userSettings->entity_name) }}" placeholder="Ayuntamiento de Zafarraya" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1">Municipio / Lugar</label>
                        <input type="text" name="municipality" value="{{ old('municipality', $userSettings->municipality) }}" placeholder="Zafarraya" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-bold text-gray-600 mb-1">📍 Dirección habitual de salida / radicación (para cálculo automático de km)</label>
                        <input type="text" name="default_origin_address" value="{{ old('default_origin_address', $userSettings->default_origin_address) }}" placeholder="Ej. Plaza de la Libertad 1, Zafarraya, Granada" class="w-full rounded-lg border-gray-300 text-sm">
                        <p class="text-[11px] text-gray-400 mt-0.5">Punto de partida por defecto para el asistente «Calcular km».</p>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1">Escudo / Logo</label>
                        <div class="flex items-center gap-3">
                            @if($userSettings->logo_url)
                                <img src="{{ $userSettings->logo_url }}" class="h-10 w-10 object-contain rounded border p-0.5" alt="Escudo">
                            @endif
                            <input type="file" name="logo" accept="image/*" class="text-xs">
                        </div>
                        @if($userSettings->logo_path)
                            <label class="inline-flex items-center gap-1 mt-1 text-xs text-red-600">
                                <input type="checkbox" name="remove_logo" value="1" class="rounded"> Eliminar escudo actual
                            </label>
                        @endif
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1">Tratamiento beneficiario</label>
                        <input type="text" name="beneficiary_treatment" value="{{ old('beneficiary_treatment', $userSettings->beneficiary_treatment ?: 'D.') }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1">Nombre completo en PDF</label>
                        <input type="text" name="beneficiary_name_default" value="{{ old('beneficiary_name_default', $userSettings->beneficiary_name_default) }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1">Categoría beneficiario</label>
                        <input type="text" name="beneficiary_role_default" value="{{ old('beneficiary_role_default', $userSettings->beneficiary_role_default) }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1">Tratamiento autorizante</label>
                        <input type="text" name="authorizer_treatment" value="{{ old('authorizer_treatment', $userSettings->authorizer_treatment) }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1">Nombre autorizante</label>
                        <input type="text" name="authorizer_name" value="{{ old('authorizer_name', $userSettings->authorizer_name) }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1">Cargo autorizante</label>
                        <input type="text" name="authorizer_role" value="{{ old('authorizer_role', $userSettings->authorizer_role) }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1">Pie firma izquierdo</label>
                        <input type="text" name="left_signature_label" value="{{ old('left_signature_label', $userSettings->left_signature_label) }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1">Pie firma derecho</label>
                        <input type="text" name="right_signature_label" value="{{ old('right_signature_label', $userSettings->right_signature_label) }}" class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1">Matrícula habitual</label>
                        <input type="text" name="default_vehicle_plate" value="{{ old('default_vehicle_plate', $userSettings->default_vehicle_plate) }}" class="w-full rounded-lg border-gray-300 text-sm uppercase">
                    </div>
                </div>

                <div class="grid grid-cols-2 md:grid-cols-4 gap-4 pt-3 border-t border-gray-100">
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1">€/km</label>
                        <input type="number" step="0.0001" name="km_rate" value="{{ old('km_rate', $userSettings->km_rate) }}" required class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1">Media Dieta (€)</label>
                        <input type="number" step="0.01" name="half_diet_rate" value="{{ old('half_diet_rate', $userSettings->half_diet_rate) }}" required class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1">Dieta Entera (€)</label>
                        <input type="number" step="0.01" name="full_diet_rate" value="{{ old('full_diet_rate', $userSettings->full_diet_rate) }}" required class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1">Pernoctar (€)</label>
                        <input type="number" step="0.01" name="overnight_rate" value="{{ old('overnight_rate', $userSettings->overnight_rate) }}" required class="w-full rounded-lg border-gray-300 text-sm">
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="px-5 py-2 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold">💾 Guardar mi configuración</button>
                </div>
            </form>
        </div>

        <!-- KPIS -->
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
            <div class="bg-white border border-gray-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs font-bold uppercase text-gray-400">Total ({{ $kpis['count'] }})</div>
                <div class="text-2xl font-extrabold text-teal-700 mt-1">{{ $fmt($kpis['total_amount']) }}</div>
            </div>
            <div class="bg-white border border-amber-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs font-bold uppercase text-amber-600">Pendientes ({{ $kpis['pending_count'] }})</div>
                <div class="text-2xl font-extrabold text-amber-700 mt-1">{{ $fmt($kpis['pending_amount']) }}</div>
            </div>
            <div class="bg-white border border-blue-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs font-bold uppercase text-blue-600">Presentadas ({{ $kpis['submitted_count'] }})</div>
                <div class="text-2xl font-extrabold text-blue-700 mt-1">{{ $fmt($kpis['submitted_amount']) }}</div>
            </div>
            <div class="bg-white border border-emerald-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs font-bold uppercase text-emerald-600">Cobradas ({{ $kpis['paid_count'] }})</div>
                <div class="text-2xl font-extrabold text-emerald-700 mt-1">{{ $fmt($kpis['paid_amount']) }}</div>
            </div>
            <div class="bg-white border border-gray-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs font-bold uppercase text-gray-400">Kilómetros</div>
                <div class="text-2xl font-extrabold text-gray-800 mt-1">{{ number_format((float) $kpis['total_km'], 1, ',', '.') }} km</div>
            </div>
        </div>

        <!-- TABLA -->
        <div class="bg-white border border-gray-200 rounded-2xl shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500 border-b">
                        <tr>
                            <th class="px-3 py-3 w-10 text-center">
                                <input type="checkbox" :checked="allSelected" @change="toggleAll($event.target.checked)"
                                       class="rounded border-gray-300 text-teal-600 focus:ring-teal-500 cursor-pointer"
                                       title="Seleccionar todas">
                            </th>
                            <th class="px-4 py-3">Fecha</th>
                            <th class="px-4 py-3">Asunto / Evento</th>
                            <th class="px-4 py-3">Destino</th>
                            <th class="px-4 py-3">Beneficiario</th>
                            <th class="px-4 py-3 text-right">Km</th>
                            <th class="px-4 py-3 text-right">Total A</th>
                            <th class="px-4 py-3 text-right">Total B</th>
                            <th class="px-4 py-3 text-right">Total A+B</th>
                            <th class="px-4 py-3 text-center">Docs</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($allowances as $a)
                            @php
                                $badgeClass = match($a->status) {
                                    'paid' => 'bg-emerald-100 text-emerald-800',
                                    'submitted' => 'bg-blue-100 text-blue-800',
                                    'cancelled' => 'bg-red-100 text-red-800',
                                    default => 'bg-amber-100 text-amber-800',
                                };
                            @endphp
                            <tr class="hover:bg-gray-50" :class="selectedIds.includes({{ $a->id }}) ? 'bg-teal-50/70' : ''">
                                <td class="px-3 py-3 text-center">
                                    <input type="checkbox" :checked="selectedIds.includes({{ $a->id }})" @change="toggleOne({{ $a->id }})"
                                           class="rounded border-gray-300 text-teal-600 focus:ring-teal-500 cursor-pointer">
                                </td>
                                <td class="px-4 py-3 font-mono text-xs whitespace-nowrap">{{ $a->travel_date?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3">
                                    <a href="{{ route('allowances.show', $a) }}" class="font-bold text-gray-900 hover:text-teal-700">{{ $a->title }}</a>
                                    @if($a->entity_name)<div class="text-xs text-gray-400">{{ $a->entity_name }}</div>@endif
                                </td>
                                <td class="px-4 py-3 text-gray-600">{{ $a->destination ?: '—' }}</td>
                                <td class="px-4 py-3 text-xs text-gray-600">{{ $a->beneficiary_name ?: ($a->user?->name ?? '—') }}</td>
                                <td class="px-4 py-3 text-right font-mono text-xs">{{ number_format((float) $a->distance_km, 1, ',', '.') }}</td>
                                <td class="px-4 py-3 text-right font-mono text-xs">{{ $fmt($a->total_a) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-xs">{{ $fmt($a->total_b) }}</td>
                                <td class="px-4 py-3 text-right font-bold text-teal-700 whitespace-nowrap">{{ $fmt($a->total_amount) }}</td>
                                <td class="px-4 py-3 text-center text-xs whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 font-bold" title="Tickets de gasto">🧾 {{ $a->receipts->count() }}</span>
                                    @if($a->accreditations->count() > 0)
                                        <span class="ml-1 px-2 py-0.5 rounded bg-sky-50 text-sky-800 font-bold" title="Documentos acreditativos">📜 {{ $a->accreditations->count() }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <form action="{{ route('allowances.status', $a) }}" method="POST">
                                        @csrf @method('PATCH')
                                        <select name="status" onchange="this.form.submit()" class="text-xs font-bold rounded-lg border-0 py-1 pl-2 pr-7 {{ $badgeClass }}">
                                            @foreach($statusLabels as $sk => $sl)
                                                <option value="{{ $sk }}" {{ $a->status === $sk ? 'selected' : '' }}>{{ $sl }}</option>
                                            @endforeach
                                        </select>
                                    </form>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <a href="{{ route('allowances.show', $a) }}" class="px-2 py-1 rounded bg-gray-100 hover:bg-teal-100 text-xs" title="Ver">👁️</a>
                                    <a href="{{ route('allowances.pdf', [$a, 'include_tickets' => 1, 'include_accreditations' => 1, 'include_attachments' => 1]) }}" class="px-2 py-1 rounded bg-teal-50 hover:bg-teal-100 text-xs" title="PDF Oficial con tickets, actas y adjuntos">📄</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="12" class="px-6 py-10 text-center text-gray-400">
                                    No hay dietas registradas en el rango seleccionado.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- BARRA FLOTANTE DE SELECCIÓN MÚLTIPLE E IMPRESIÓN AVANZADA -->
        <div x-show="selectedIds.length > 0"
             x-transition
             x-cloak
             class="fixed bottom-5 left-1/2 -translate-x-1/2 z-50 w-[96%] max-w-5xl bg-slate-900/95 text-white backdrop-blur-md border border-slate-700 rounded-2xl shadow-2xl px-4 py-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-teal-500/20 border border-teal-400/40 text-teal-200 text-xs font-bold">
                        <span x-text="selectedIds.length"></span> seleccionada(s) · <span x-text="fmtEur(selectedTotal)"></span>
                    </span>
                    <label class="inline-flex items-center gap-1.5 text-xs text-slate-200 cursor-pointer select-none">
                        <input type="checkbox" x-model="includeSummary" class="rounded border-slate-600 bg-slate-800 text-teal-500">
                        <span>Portada resumen</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 text-xs text-slate-200 cursor-pointer select-none">
                        <input type="checkbox" x-model="includeTickets" class="rounded border-slate-600 bg-slate-800 text-teal-500">
                        <span>🧾 + Tickets (img/PDF)</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 text-xs text-slate-200 cursor-pointer select-none">
                        <input type="checkbox" x-model="includeAccreditations" class="rounded border-slate-600 bg-slate-800 text-sky-400">
                        <span>📜 + Actas/Docs</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 text-xs text-slate-200 cursor-pointer select-none">
                        <input type="checkbox" x-model="includeAttachments" class="rounded border-slate-600 bg-slate-800 text-indigo-400">
                        <span>📎 + Adjuntos</span>
                    </label>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" :disabled="exporting"
                            @click="requestBatchExport('{{ route('allowances.batch.pdf') }}', { include_summary: includeSummary ? 1 : 0, include_tickets: includeTickets ? 1 : 0, include_accreditations: includeAccreditations ? 1 : 0, include_attachments: includeAttachments ? 1 : 0, inline: 1 })"
                            class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-600 text-xs font-bold disabled:opacity-50">
                        👁️ Vista previa
                    </button>
                    <button type="button" :disabled="exporting"
                            @click="requestBatchExport('{{ route('allowances.batch.pdf') }}', { include_summary: includeSummary ? 1 : 0, include_tickets: includeTickets ? 1 : 0, include_accreditations: includeAccreditations ? 1 : 0, include_attachments: includeAttachments ? 1 : 0, inline: 0 })"
                            class="px-3.5 py-1.5 rounded-lg bg-teal-500 hover:bg-teal-400 text-slate-950 text-xs font-black disabled:opacity-50">
                        🖨️ Imprimir / PDF Lote
                    </button>
                    <button type="button"
                            @click="submitBatch('{{ route('allowances.batch.csv') }}', {}, false)"
                            class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold">
                        📊 CSV
                    </button>
                    <button type="button" :disabled="exporting"
                            @click="requestBatchExport('{{ route('allowances.batch.json') }}', { include_tickets: includeTickets ? 1 : 0, include_accreditations: includeAccreditations ? 1 : 0 })"
                            class="px-3 py-1.5 rounded-lg bg-violet-600 hover:bg-violet-500 text-white text-xs font-bold disabled:opacity-50"
                            title="Exportar dietas seleccionadas en JSON (incluye adjuntos marcados, compatible con MTX)">
                        📦 JSON
                    </button>
                    @if($canSyncMtx)
                        <button type="button"
                                @click="syncingMtx = true; submitBatch('{{ route('allowances.sync.mtx') }}', {}, false)"
                                :disabled="syncingMtx"
                                class="px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-500 text-white text-xs font-bold disabled:opacity-50"
                                title="Sincronizar las dietas seleccionadas con sientiaMTX">
                            🔄 Sync MTX
                        </button>
                    @endif
                    <button type="button"
                            @click="if (confirm('¿Recalcular importes y datos de entidad de las ' + selectedIds.length + ' dietas seleccionadas con las tarifas actuales?')) submitBatch('{{ route('allowances.batch.recalculate') }}', {}, false)"
                            class="px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-black"
                            title="Recalcular importes, tarifas y datos de entidad de las dietas seleccionadas">
                        🧮 Recalcular
                    </button>
                    <button type="button"
                            @click="submitBatch('{{ route('allowances.batch.status') }}', { status: 'submitted' }, false)"
                            class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold">
                        Marcar Presentadas
                    </button>
                    <button type="button"
                            @click="submitBatch('{{ route('allowances.batch.status') }}', { status: 'paid' }, false)"
                            class="px-3 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-bold">
                        Marcar Cobradas
                    </button>
                    <button type="button" @click="selectedIds = []"
                            class="p-1.5 rounded-lg bg-slate-800 hover:bg-red-600 text-slate-300 hover:text-white text-xs" title="Limpiar selección">
                        ✕
                    </button>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
