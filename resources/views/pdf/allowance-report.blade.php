<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Informe de Dietas y Desplazamientos</title>
    <style>
        @page { size: A4 landscape; margin: 1.2cm 1.4cm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5pt; color: #1f2937; }
        .header { width: 100%; border-bottom: 2px solid #0d9488; padding-bottom: 8px; margin-bottom: 12px; }
        .header td { vertical-align: middle; }
        .logo { max-height: 46px; max-width: 70px; }
        .title { font-size: 14pt; font-weight: bold; color: #0f766e; margin: 0; }
        .subtitle { font-size: 8.5pt; color: #4b5563; margin-top: 2px; }
        .kpi-table { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin-bottom: 12px; }
        .kpi-box { border: 1px solid #e5e7eb; border-radius: 6px; padding: 7px 10px; background: #f9fafb; text-align: center; }
        .kpi-label { font-size: 7pt; text-transform: uppercase; color: #6b7280; font-weight: bold; }
        .kpi-value { font-size: 11.5pt; font-weight: bold; color: #111827; margin-top: 2px; }
        .data-table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        .data-table th { background: #0f766e; color: #ffffff; font-size: 7.5pt; text-transform: uppercase; padding: 6px 5px; text-align: left; }
        .data-table th.num, .data-table td.num { text-align: right; white-space: nowrap; }
        .data-table td { border-bottom: 1px solid #e5e7eb; padding: 5px; vertical-align: top; }
        .data-table tr:nth-child(even) td { background: #f9fafb; }
        .badge { display: inline-block; padding: 2px 6px; border-radius: 9px; font-size: 7pt; font-weight: bold; }
        .badge-pending { background: #fef3c7; color: #92400e; }
        .badge-submitted { background: #dbeafe; color: #1e40af; }
        .badge-paid { background: #d1fae5; color: #065f46; }
        .badge-cancelled { background: #fee2e2; color: #991b1b; }
        .totals-row td { background: #ecfdf5 !important; font-weight: bold; border-top: 2px solid #0d9488; padding: 7px 5px; }
        .footer { margin-top: 12px; font-size: 7.5pt; color: #6b7280; text-align: right; }
    </style>
</head>
<body>
@php
    $fmt = fn($v) => number_format((float) $v, 2, ',', '.') . ' €';
    $statusLabels = \App\Models\TravelAllowance::STATUS_LABELS;
@endphp

<table class="header">
    <tr>
        <td style="width: 80px;">
            @if(!empty($logoDataUri))
                <img src="{{ $logoDataUri }}" class="logo" alt="Logo">
            @endif
        </td>
        <td>
            <div class="title">Informe de Dietas y Desplazamientos</div>
            <div class="subtitle">
                <strong>{{ $entityName }}</strong>
                &nbsp;|&nbsp; Periodo:
                <strong>{{ !empty($filters['from']) ? \Carbon\Carbon::parse($filters['from'])->format('d/m/Y') : 'Inicio' }}</strong>
                al
                <strong>{{ !empty($filters['to']) ? \Carbon\Carbon::parse($filters['to'])->format('d/m/Y') : 'Actualidad' }}</strong>
                @if(!empty($filters['status']))
                    &nbsp;|&nbsp; Estado: <strong>{{ $statusLabels[$filters['status']] ?? $filters['status'] }}</strong>
                @endif
            </div>
        </td>
        <td style="text-align: right; font-size: 7.5pt; color: #6b7280;">
            Emitido el {{ now()->format('d/m/Y H:i') }}<br>
            Por: {{ $generatedBy->name }}
        </td>
    </tr>
</table>

<table class="kpi-table">
    <tr>
        <td class="kpi-box"><div class="kpi-label">Total dietas ({{ $kpis['count'] }})</div><div class="kpi-value" style="color: #0f766e;">{{ $fmt($kpis['total_amount']) }}</div></td>
        <td class="kpi-box"><div class="kpi-label">Pendientes ({{ $kpis['pending_count'] }})</div><div class="kpi-value" style="color: #b45309;">{{ $fmt($kpis['pending_amount']) }}</div></td>
        <td class="kpi-box"><div class="kpi-label">Presentadas ({{ $kpis['submitted_count'] }})</div><div class="kpi-value" style="color: #1d4ed8;">{{ $fmt($kpis['submitted_amount']) }}</div></td>
        <td class="kpi-box"><div class="kpi-label">Cobradas ({{ $kpis['paid_count'] }})</div><div class="kpi-value" style="color: #047857;">{{ $fmt($kpis['paid_amount']) }}</div></td>
        <td class="kpi-box"><div class="kpi-label">Distancia Total</div><div class="kpi-value">{{ number_format((float) $kpis['total_km'], 1, ',', '.') }} km</div></td>
    </tr>
</table>

<table class="data-table">
    <thead>
        <tr>
            <th>Fecha</th>
            <th>Asunto / Evento</th>
            <th>Destino</th>
            <th>Beneficiario</th>
            <th>Estado</th>
            <th class="num">Km</th>
            <th class="num">Total A)</th>
            <th class="num">Total B)</th>
            <th class="num">Total A+B</th>
            <th class="num">Tickets</th>
        </tr>
    </thead>
    <tbody>
        @forelse($allowances as $a)
            <tr>
                <td style="white-space: nowrap;">{{ $a->travel_date?->format('d/m/Y') ?? '—' }}</td>
                <td><strong>{{ $a->title }}</strong></td>
                <td>{{ $a->destination ?: '—' }}</td>
                <td>{{ trim(($a->beneficiary_treatment ?? '') . ' ' . ($a->beneficiary_name ?? '')) ?: ($a->user?->name ?? '—') }}</td>
                <td><span class="badge badge-{{ $a->status }}">{{ $a->status_label }}</span></td>
                <td class="num">{{ number_format((float) $a->distance_km, 1, ',', '.') }}</td>
                <td class="num">{{ $fmt($a->total_a) }}</td>
                <td class="num">{{ $fmt($a->total_b) }}</td>
                <td class="num"><strong>{{ $fmt($a->total_amount) }}</strong></td>
                <td class="num">{{ $a->receipts->count() }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="10" style="text-align: center; padding: 20px; color: #6b7280;">No se encontraron dietas en el rango seleccionado.</td>
            </tr>
        @endforelse
        @if($allowances->isNotEmpty())
            <tr class="totals-row">
                <td colspan="5">TOTALES DEL PERIODO ({{ $kpis['count'] }} dietas)</td>
                <td class="num">{{ number_format((float) $kpis['total_km'], 1, ',', '.') }} km</td>
                <td class="num">{{ $fmt($kpis['total_a']) }}</td>
                <td class="num">{{ $fmt($kpis['total_b']) }}</td>
                <td class="num">{{ $fmt($kpis['total_amount']) }}</td>
                <td class="num">{{ $allowances->sum(fn($a) => $a->receipts->count()) }}</td>
            </tr>
        @endif
    </tbody>
</table>

<div class="footer">sientiaCTH — Gestión de Dietas y Desplazamientos</div>
</body>
</html>
