@props(['team', 'enabled' => false])

@if($enabled)
    @php
        $allMemberIds = $team->users->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $initialAllowedIds = \Illuminate\Support\Facades\DB::table('team_user')
            ->where('team_id', $team->id)
            ->where('allow_allowances', true)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    @endphp
    <div x-data="{
            allIds: @js($allMemberIds),
            allowedIds: @js($initialAllowedIds),
            initialIds: @js($initialAllowedIds),
            saving: false,
            feedback: '',
            feedbackType: 'success',
            feedbackTimer: null,
            endpoint: @js(route('teams.members.allowances.bulk', $team)),
            csrf: @js(csrf_token()),
            isAllowed(id) {
                return this.allowedIds.includes(Number(id));
            },
            isDirty(id) {
                const n = Number(id);
                return this.allowedIds.includes(n) !== this.initialIds.includes(n);
            },
            toggle(id) {
                const n = Number(id);
                const idx = this.allowedIds.indexOf(n);
                if (idx === -1) {
                    this.allowedIds.push(n);
                } else {
                    this.allowedIds.splice(idx, 1);
                }
            },
            selectAll() {
                this.allowedIds = [...this.allIds];
            },
            deselectAll() {
                this.allowedIds = [];
            },
            resetChanges() {
                this.allowedIds = [...this.initialIds];
            },
            get hasChanges() {
                if (this.allowedIds.length !== this.initialIds.length) return true;
                const set = new Set(this.initialIds);
                return this.allowedIds.some(id => !set.has(id));
            },
            get changedCount() {
                const cur = new Set(this.allowedIds);
                const init = new Set(this.initialIds);
                let diff = 0;
                for (const id of this.allIds) {
                    if (cur.has(id) !== init.has(id)) diff++;
                }
                return diff;
            },
            showFeedback(msg, type = 'success') {
                this.feedback = msg;
                this.feedbackType = type;
                if (this.feedbackTimer) clearTimeout(this.feedbackTimer);
                this.feedbackTimer = setTimeout(() => { this.feedback = ''; }, 5000);
            },
            async save() {
                if (this.saving) return;
                this.saving = true;
                try {
                    const token = document.querySelector('meta[name=csrf-token]')?.content || this.csrf;
                    const res = await fetch(this.endpoint, {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({
                            mode: 'sync',
                            allowed_user_ids: this.allowedIds,
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.ok) {
                        throw new Error(data.message || 'No se pudieron guardar los permisos de Dietas.');
                    }
                    const saved = Array.isArray(data.allowed_user_ids) ? data.allowed_user_ids.map(Number) : [...this.allowedIds];
                    this.allowedIds = [...saved];
                    this.initialIds = [...saved];
                    this.showFeedback(data.message || 'Permisos de Dietas actualizados.', 'success');
                } catch (e) {
                    this.showFeedback(e.message || 'Error al guardar los permisos.', 'error');
                } finally {
                    this.saving = false;
                }
            }
        }">
        <!-- Barra superior de selección múltiple de Dietas -->
        <div class="mb-4 pb-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-bold text-teal-800">💼 Permisos de Dietas y Desplazamientos</span>
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-teal-50 text-teal-700 border border-teal-200">
                    <span x-text="allowedIds.length"></span>&nbsp;/&nbsp;<span x-text="allIds.length"></span>&nbsp;activos
                </span>
                <span x-show="hasChanges" x-cloak class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                    <span x-text="changedCount"></span>&nbsp;cambio(s) sin guardar
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="selectAll()" :disabled="saving"
                        class="px-2.5 py-1 rounded-lg bg-teal-50 hover:bg-teal-100 text-teal-700 border border-teal-200 text-xs font-bold transition">
                    Marcar todos
                </button>
                <button type="button" @click="deselectAll()" :disabled="saving"
                        class="px-2.5 py-1 rounded-lg bg-gray-50 hover:bg-gray-100 text-gray-600 border border-gray-200 text-xs font-bold transition">
                    Desmarcar todos
                </button>
                <button type="button" x-show="hasChanges" x-cloak @click="resetChanges()" :disabled="saving"
                        class="px-2.5 py-1 rounded-lg bg-white hover:bg-gray-50 text-gray-600 border border-gray-200 text-xs font-semibold transition">
                    Descartar
                </button>
                <button type="button" @click="save()" :disabled="saving || !hasChanges"
                        :class="hasChanges ? 'bg-teal-600 hover:bg-teal-700 text-white shadow-sm' : 'bg-gray-100 text-gray-400 cursor-not-allowed'"
                        class="px-3 py-1 rounded-lg text-xs font-bold transition">
                    <span x-show="!saving">💾 Guardar permisos</span>
                    <span x-show="saving" x-cloak>Guardando...</span>
                </button>
            </div>
        </div>

        <!-- Feedback inline sin recarga -->
        <div x-show="feedback !== ''" x-transition x-cloak class="mb-4 px-3 py-2 rounded-lg text-xs font-semibold border"
             :class="feedbackType === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-700'">
            <span x-text="feedback"></span>
        </div>

        {{ $slot }}

        <!-- Barra flotante inferior cuando hay cambios pendientes (evita hacer scroll de vuelta) -->
        <div x-show="hasChanges" x-transition x-cloak
             class="fixed bottom-5 left-1/2 -translate-x-1/2 z-50 w-[96%] max-w-2xl bg-slate-900/95 text-white backdrop-blur-md border border-slate-700 rounded-2xl shadow-2xl px-4 py-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2 text-xs">
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-teal-500/20 border border-teal-400/40 text-teal-200 font-bold">
                        💼 <span x-text="allowedIds.length"></span>/<span x-text="allIds.length"></span> activos
                    </span>
                    <span class="text-slate-200">
                        <span class="font-bold text-amber-300" x-text="changedCount"></span> cambio(s) pendiente(s) en permisos de Dietas
                    </span>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" @click="resetChanges()" :disabled="saving"
                            class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-600 text-xs font-semibold text-slate-200">
                        Descartar
                    </button>
                    <button type="button" @click="save()" :disabled="saving"
                            class="px-3.5 py-1.5 rounded-lg bg-teal-500 hover:bg-teal-400 text-slate-950 text-xs font-bold shadow">
                        <span x-show="!saving">💾 Guardar permisos</span>
                        <span x-show="saving" x-cloak>Guardando...</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
@else
    {{ $slot }}
@endif
