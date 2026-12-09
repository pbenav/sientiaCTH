<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                💼 {{ $allowance->title }}
            </h2>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('allowances.index') }}" class="px-3 py-1.5 rounded-lg bg-gray-100 text-gray-700 text-xs font-bold">← Volver</a>
                <a href="{{ route('allowances.edit', $allowance) }}" class="px-3 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 text-xs font-bold">✏️ Editar</a>
                <form method="GET" action="{{ route('allowances.pdf', $allowance) }}" class="flex flex-wrap items-center gap-2">
                    @if($receipts->count() > 0 || $accreditations->count() > 0 || $generalAttachments->count() > 0)
                        <div class="flex flex-wrap items-center gap-2 px-2.5 py-1 rounded-lg bg-gray-50 border border-gray-200 text-xs font-bold">
                            <span class="text-[10px] uppercase text-gray-400">Anexar:</span>
                            @if($receipts->count() > 0)
                                <label class="inline-flex items-center gap-1 cursor-pointer text-amber-800">
                                    <input type="checkbox" name="include_tickets" value="1" checked class="rounded text-amber-600">
                                    <span>🧾 Tickets ({{ $receipts->count() }})</span>
                                </label>
                            @endif
                            @if($accreditations->count() > 0)
                                <label class="inline-flex items-center gap-1 cursor-pointer text-sky-800">
                                    <input type="checkbox" name="include_accreditations" value="1" checked class="rounded text-sky-600">
                                    <span>📜 Actas ({{ $accreditations->count() }})</span>
                                </label>
                            @endif
                            @if($generalAttachments->count() > 0)
                                <label class="inline-flex items-center gap-1 cursor-pointer text-indigo-800">
                                    <input type="checkbox" name="include_attachments" value="1" checked class="rounded text-indigo-600">
                                    <span>📎 Adjuntos ({{ $generalAttachments->count() }})</span>
                                </label>
                            @endif
                        </div>
                    @endif
                    <button type="submit" name="inline" value="1" formtarget="_blank" class="px-3 py-1.5 rounded-lg bg-white border text-gray-700 text-xs font-bold">👁️ Vista previa PDF</button>
                    <button type="submit" class="px-4 py-1.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold">📄 Descargar PDF Oficial</button>
                </form>
            </div>
        </div>
    </x-slot>

    @php
        $fmt = fn($v) => number_format((float) $v, 2, ',', '.') . ' €';
        $receiptTypes = \App\Models\TravelAllowance::RECEIPT_TYPES;
        $accreditationTypes = \App\Models\TravelAllowance::ACCREDITATION_TYPES;
        $receiptsSum = round((float) $receipts->sum('amount'), 2);
    @endphp

    <div class="py-6 max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        @if(session('success'))
            <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-semibold">{{ session('success') }}</div>
        @endif

        <!-- CAMBIO RÁPIDO DE ESTADO -->
        <div class="bg-white border border-teal-200 rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3 shadow-sm">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-bold uppercase text-gray-500">Estado:</span>
                @foreach(['pending' => ['Pendiente', 'bg-amber-100 text-amber-800 border-amber-300'], 'submitted' => ['Presentada', 'bg-blue-100 text-blue-800 border-blue-300'], 'paid' => ['Cobrada', 'bg-emerald-100 text-emerald-800 border-emerald-300']] as $stKey => $stMeta)
                    <form action="{{ route('allowances.status', $allowance) }}" method="POST" class="inline">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="{{ $stKey }}">
                        <button type="submit" class="px-3.5 py-1.5 rounded-lg text-xs font-bold border {{ $allowance->status === $stKey ? $stMeta[1] . ' ring-2 ring-teal-500' : 'bg-gray-50 text-gray-500 border-gray-200 hover:border-teal-400' }}">
                            {{ $allowance->status === $stKey ? '✓ ' : '' }}{{ $stMeta[0] }}
                        </button>
                    </form>
                @endforeach
                @if($allowance->submitted_at)<span class="text-xs text-blue-600 ml-2">Presentada: {{ $allowance->submitted_at->format('d/m/Y') }}</span>@endif
                @if($allowance->paid_at)<span class="text-xs text-emerald-600 ml-2">Cobrada: {{ $allowance->paid_at->format('d/m/Y') }}</span>@endif
            </div>
            <div class="flex items-center gap-3">
                @if($allowance->synced_at)
                    <span class="text-xs font-semibold text-teal-600">🔄 Sincronizado con MTX {{ $allowance->synced_at->diffForHumans() }}</span>
                @endif
                <form action="{{ route('allowances.destroy', $allowance) }}" method="POST" onsubmit="return confirm('¿Eliminar esta dieta?');">
                    @csrf @method('DELETE')
                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-red-50 text-red-600 hover:bg-red-600 hover:text-white text-xs font-bold">🗑️ Eliminar</button>
                </form>
            </div>
        </div>

        <!-- RESUMEN ECONÓMICO -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="bg-white border rounded-2xl p-4 shadow-sm">
                <div class="text-xs font-bold uppercase text-gray-400">Bloque A — Desplazamiento</div>
                <div class="text-2xl font-black text-gray-900 mt-1">{{ $fmt($allowance->total_a) }}</div>
                <div class="text-xs text-gray-500 mt-1 space-y-0.5">
                    @if((float) $allowance->distance_km > 0)
                        <div>🚗 {{ number_format((float) $allowance->distance_km, 1, ',', '.') }} km × {{ number_format((float) $allowance->km_rate, 2, ',', '.') }} €/km = <strong>{{ $fmt($allowance->own_vehicle_total) }}</strong></div>
                    @endif
                    @if((float) $allowance->public_transport_amount > 0)<div>🚆 Transporte público: <strong>{{ $fmt($allowance->public_transport_amount) }}</strong></div>@endif
                    @if((float) $allowance->other_travel_amount > 0)<div>🛣️ Otros gastos: <strong>{{ $fmt($allowance->other_travel_amount) }}</strong></div>@endif
                </div>
            </div>
            <div class="bg-white border rounded-2xl p-4 shadow-sm">
                <div class="text-xs font-bold uppercase text-gray-400">Bloque B — Dietas</div>
                <div class="text-2xl font-black text-gray-900 mt-1">{{ $fmt($allowance->total_b) }}</div>
                <div class="text-xs text-gray-500 mt-1 space-y-0.5">
                    @if(!$allowance->has_allowance_right)
                        <div>Sin derecho a dieta</div>
                    @else
                        @if((float) $allowance->half_diet_days > 0)<div>🍽️ Media dieta: {{ $allowance->half_diet_days }} × {{ $fmt($allowance->half_diet_rate) }} = <strong>{{ $fmt($allowance->half_diet_total) }}</strong></div>@endif
                        @if((float) $allowance->full_diet_days > 0)<div>🍽️ Dieta entera: {{ $allowance->full_diet_days }} × {{ $fmt($allowance->full_diet_rate) }} = <strong>{{ $fmt($allowance->full_diet_total) }}</strong></div>@endif
                        @if((float) $allowance->overnight_days > 0)<div>🏨 Pernoctar: {{ $allowance->overnight_days }} × {{ $fmt($allowance->overnight_rate) }} = <strong>{{ $fmt($allowance->overnight_total) }}</strong></div>@endif
                    @endif
                </div>
            </div>
            <div class="bg-teal-600 text-white rounded-2xl p-4 shadow-sm">
                <div class="text-xs font-bold uppercase opacity-80">Total a indemnizar A) + B)</div>
                <div class="text-3xl font-black mt-1">{{ $fmt($allowance->total_amount) }}</div>
                <div class="text-xs opacity-90 mt-1">🧾 {{ $receipts->count() }} ticket(s) @if($receiptsSum > 0) ({{ $fmt($receiptsSum) }}) @endif &nbsp;|&nbsp; 📜 {{ $accreditations->count() }} acreditativo(s) &nbsp;|&nbsp; 📎 {{ $generalAttachments->count() }} adjunto(s)</div>
            </div>
        </div>

        <!-- DETALLES -->
        <div class="bg-white border rounded-2xl p-5 grid grid-cols-1 md:grid-cols-3 gap-4 text-sm shadow-sm">
            <div><span class="text-xs font-bold uppercase text-gray-400 block">Entidad</span><strong>{{ $allowance->entity_name ?: '—' }}</strong> @if($allowance->municipality)({{ $allowance->municipality }})@endif</div>
            <div><span class="text-xs font-bold uppercase text-gray-400 block">Destino</span><strong>{{ $allowance->destination ?: '—' }}</strong></div>
            <div><span class="text-xs font-bold uppercase text-gray-400 block">Fecha viaje</span><strong>{{ $allowance->travel_date?->format('d/m/Y') }}</strong> @if($allowance->travel_schedule)({{ $allowance->travel_schedule }})@endif</div>
            <div><span class="text-xs font-bold uppercase text-gray-400 block">Beneficiario</span><strong>{{ trim(($allowance->beneficiary_treatment ?? '') . ' ' . ($allowance->beneficiary_name ?? '')) ?: ($allowance->user?->name ?? '—') }}</strong></div>
            <div><span class="text-xs font-bold uppercase text-gray-400 block">Autoriza</span><strong>{{ trim(($allowance->authorizer_treatment ?? '') . ' ' . ($allowance->authorizer_name ?? '')) ?: '—' }}</strong></div>
            <div><span class="text-xs font-bold uppercase text-gray-400 block">Fecha justificante</span><strong>{{ $allowance->issue_date?->format('d/m/Y') ?: '—' }}</strong></div>
            @if($allowance->description)
                <div class="md:col-span-3 pt-2 border-t"><span class="text-xs font-bold uppercase text-gray-400 block">Observaciones</span><p class="text-gray-700 whitespace-pre-line mt-1">{{ $allowance->description }}</p></div>
            @endif
        </div>

        <!-- TICKETS Y JUSTIFICANTES -->
        <div class="bg-amber-50/70 border border-amber-200 rounded-2xl p-5 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-bold uppercase text-amber-900">🧾 Tickets y Justificantes ({{ $receipts->count() }})</h3>
                @if($receiptsSum > 0)<span class="px-3 py-1 rounded-lg bg-amber-100 text-xs font-bold text-amber-900">Total tickets: {{ $fmt($receiptsSum) }}</span>@endif
            </div>

            <form action="{{ route('allowances.attachments.upload', $allowance) }}" method="POST" enctype="multipart/form-data"
                  class="bg-white border border-amber-200 rounded-xl p-3 grid grid-cols-1 md:grid-cols-12 gap-2 items-end">
                @csrf
                <input type="hidden" name="category" value="receipt">
                <div class="md:col-span-3">
                    <label class="block text-[10px] font-bold uppercase text-gray-500">Tipo</label>
                    <select name="receipt_type" class="w-full rounded-lg border-gray-300 text-xs">
                        @foreach($receiptTypes as $rk => $rl) <option value="{{ $rk }}">{{ $rl }}</option> @endforeach
                    </select>
                </div>
                <div class="md:col-span-3">
                    <label class="block text-[10px] font-bold uppercase text-gray-500">Concepto</label>
                    <input type="text" name="label" placeholder="Ej. Peaje, Parking..." class="w-full rounded-lg border-gray-300 text-xs">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-[10px] font-bold uppercase text-gray-500">Importe (€)</label>
                    <input type="number" step="0.01" min="0" name="amount" placeholder="0.00" class="w-full rounded-lg border-gray-300 text-xs">
                </div>
                <div class="md:col-span-3">
                    <input type="file" name="files[]" multiple required accept=".pdf,image/*" class="text-xs w-full">
                </div>
                <div class="md:col-span-1">
                    <button type="submit" class="w-full py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold">Subir</button>
                </div>
            </form>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                @forelse($receipts as $r)
                    <div class="flex items-center justify-between bg-white border border-amber-200 rounded-xl p-3">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-gray-900 truncate">{{ $r->label ?: $r->file_name }}</div>
                            <div class="text-[11px] text-gray-500">
                                {{ $receiptTypes[$r->receipt_type] ?? 'Justificante' }}
                                @if($r->amount !== null) · <strong class="text-teal-700">{{ $fmt($r->amount) }}</strong> @endif
                                · {{ $r->file_size_human }}
                            </div>
                        </div>
                        <div class="flex gap-1.5 shrink-0">
                            <a href="{{ route('allowances.attachments.view', [$allowance, $r]) }}" target="_blank" class="p-1.5 rounded bg-gray-100 text-xs">👁️</a>
                            <a href="{{ route('allowances.attachments.download', [$allowance, $r]) }}" class="p-1.5 rounded bg-gray-100 text-xs">⬇️</a>
                            <form action="{{ route('allowances.attachments.destroy', [$allowance, $r]) }}" method="POST" onsubmit="return confirm('¿Eliminar ticket?');">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1.5 rounded bg-red-50 text-red-600 text-xs">🗑️</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-amber-800/70 italic md:col-span-2">Sin tickets ni justificantes aún.</p>
                @endforelse
            </div>
        </div>

        <!-- DOCUMENTOS ACREDITATIVOS (ACTA, CERTIFICADO, TÍTULO, CONVOCATORIA) -->
        <div class="bg-sky-50/70 border border-sky-200 rounded-2xl p-5 space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold uppercase text-sky-900">📜 Documentos Acreditativos de Asistencia / Actividad ({{ $accreditations->count() }})</h3>
                    <p class="text-xs text-sky-800/80">Acta de la reunión, certificado de asistencia, título o diploma del congreso, convocatoria oficial…</p>
                </div>
            </div>

            <form action="{{ route('allowances.attachments.upload', $allowance) }}" method="POST" enctype="multipart/form-data"
                  class="bg-white border border-sky-200 rounded-xl p-3 grid grid-cols-1 md:grid-cols-12 gap-2 items-end">
                @csrf
                <input type="hidden" name="category" value="accreditation">
                <div class="md:col-span-3">
                    <label class="block text-[10px] font-bold uppercase text-gray-500">Tipo</label>
                    <select name="receipt_type" class="w-full rounded-lg border-gray-300 text-xs">
                        @foreach($accreditationTypes as $ak => $al) <option value="{{ $ak }}">{{ $al }}</option> @endforeach
                    </select>
                </div>
                <div class="md:col-span-4">
                    <label class="block text-[10px] font-bold uppercase text-gray-500">Descripción / título</label>
                    <input type="text" name="label" placeholder="Ej. Acta reunión 27/03, Diploma congreso..." class="w-full rounded-lg border-gray-300 text-xs">
                </div>
                <div class="md:col-span-4">
                    <input type="file" name="files[]" multiple required accept=".pdf,image/*,.doc,.docx,.odt" class="text-xs w-full">
                </div>
                <div class="md:col-span-1">
                    <button type="submit" class="w-full py-2 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold">Subir</button>
                </div>
            </form>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                @forelse($accreditations as $doc)
                    <div class="flex items-center justify-between bg-white border border-sky-200 rounded-xl p-3">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-gray-900 truncate">{{ $doc->label ?: $doc->file_name }}</div>
                            <div class="text-[11px] text-gray-500">
                                <span class="text-sky-700 font-semibold">{{ $accreditationTypes[$doc->receipt_type] ?? 'Documento acreditativo' }}</span>
                                · {{ $doc->file_size_human }}
                            </div>
                        </div>
                        <div class="flex gap-1.5 shrink-0">
                            <a href="{{ route('allowances.attachments.view', [$allowance, $doc]) }}" target="_blank" class="p-1.5 rounded bg-gray-100 text-xs">👁️</a>
                            <a href="{{ route('allowances.attachments.download', [$allowance, $doc]) }}" class="p-1.5 rounded bg-gray-100 text-xs">⬇️</a>
                            <form action="{{ route('allowances.attachments.destroy', [$allowance, $doc]) }}" method="POST" onsubmit="return confirm('¿Eliminar documento acreditativo?');">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1.5 rounded bg-red-50 text-red-600 text-xs">🗑️</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-sky-800/70 italic md:col-span-2">Sin documentos acreditativos aún.</p>
                @endforelse
            </div>
        </div>

        <!-- ARCHIVOS ADJUNTOS GENERALES (diferenciados) -->
        <div class="bg-white border border-gray-200 rounded-2xl p-5 space-y-4 shadow-sm">
            <h3 class="text-sm font-bold uppercase text-gray-700">📎 Archivos Adjuntos Generales ({{ $generalAttachments->count() }})</h3>
            <form action="{{ route('allowances.attachments.upload', $allowance) }}" method="POST" enctype="multipart/form-data" class="flex flex-wrap gap-2 items-center">
                @csrf
                <input type="hidden" name="category" value="attachment">
                <input type="text" name="label" placeholder="Etiqueta opcional (ej. Programa congreso)" class="rounded-lg border-gray-300 text-xs flex-1 min-w-[200px]">
                <input type="file" name="files[]" multiple required class="text-xs">
                <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold">Subir adjunto</button>
            </form>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                @forelse($generalAttachments as $att)
                    <div class="flex items-center justify-between bg-gray-50 border rounded-xl p-3">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-gray-900 truncate">{{ $att->label ?: $att->file_name }}</div>
                            <div class="text-[11px] text-gray-500">{{ $att->file_name }} · {{ $att->file_size_human }}</div>
                        </div>
                        <div class="flex gap-1.5 shrink-0">
                            <a href="{{ route('allowances.attachments.view', [$allowance, $att]) }}" target="_blank" class="p-1.5 rounded bg-white border text-xs">👁️</a>
                            <a href="{{ route('allowances.attachments.download', [$allowance, $att]) }}" class="p-1.5 rounded bg-white border text-xs">⬇️</a>
                            <form action="{{ route('allowances.attachments.destroy', [$allowance, $att]) }}" method="POST" onsubmit="return confirm('¿Eliminar adjunto?');">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1.5 rounded bg-red-50 text-red-600 text-xs">🗑️</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-gray-400 italic md:col-span-2">Sin archivos adjuntos generales.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
