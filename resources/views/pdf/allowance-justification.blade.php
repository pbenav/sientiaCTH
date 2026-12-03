<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>JUSTIFICACIÓN DE DIETAS - {{ $allowance->title }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 1.05cm 1.35cm 1.05cm 1.35cm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: "DejaVu Sans", Arial, sans-serif;
            font-size: 9pt;
            color: #1e293b;
            line-height: 1.38;
            margin: 0;
            padding: 0;
        }
        table {
            border-collapse: collapse;
            width: 100%;
        }
        .top-accent { height: 4px; background: #1e3a5f; margin-bottom: 12px; }
        .header-table { margin-bottom: 12px; border-bottom: 1.5px solid #cbd5e1; padding-bottom: 10px; }
        .header-table td { vertical-align: middle; padding-bottom: 10px; }
        .logo-cell { width: 68px; padding-right: 12px; text-align: center; }
        .header-logo { max-height: 58px; max-width: 62px; }
        .entity-name { font-size: 11.5pt; font-weight: bold; color: #0f172a; line-height: 1.2; }
        .entity-sub { font-size: 8pt; color: #64748b; margin-top: 2px; }
        .doc-title-cell { text-align: right; width: 240px; }
        .doc-badge { display: inline-block; background: #1e3a5f; color: #ffffff; font-size: 10pt; font-weight: bold; letter-spacing: 0.7px; padding: 5px 12px; border-radius: 4px; }
        .doc-subtitle { font-size: 7.5pt; color: #64748b; margin-top: 4px; text-transform: uppercase; letter-spacing: 0.5px; }
        .auth-box { background: #f8fafc; border: 1px solid #cbd5e1; border-left: 4px solid #1e3a5f; border-radius: 4px; padding: 10px 13px; margin-bottom: 11px; }
        .auth-text { font-size: 8.8pt; line-height: 1.55; color: #1e293b; text-align: justify; margin: 0 0 9px 0; }
        .meta-grid { width: 100%; border-top: 1px solid #e2e8f0; padding-top: 7px; }
        .meta-grid td { padding: 5px 8px 2px 0; vertical-align: top; }
        .meta-label { font-size: 6.8pt; font-weight: bold; text-transform: uppercase; color: #64748b; letter-spacing: 0.4px; display: block; }
        .meta-val { font-size: 8.6pt; font-weight: bold; color: #0f172a; }
        .section-bar { background: #e2e8f0; color: #0f172a; font-size: 8.3pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.6px; padding: 5px 10px; border-left: 4px solid #0f766e; margin-top: 10px; margin-bottom: 0; }
        .section-bar-right { float: right; font-weight: bold; color: #0f766e; }
        .calc-table { border: 1px solid #cbd5e1; border-top: none; margin-bottom: 10px; }
        .calc-table th { background: #f8fafc; color: #475569; font-size: 7.2pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; padding: 5px 9px; border-bottom: 1px solid #cbd5e1; text-align: left; }
        .calc-table th.num, .calc-table td.num { text-align: right; white-space: nowrap; }
        .calc-table td { padding: 6px 9px; border-bottom: 1px solid #e2e8f0; font-size: 8.6pt; vertical-align: middle; }
        .calc-table tr.subtotal-row td { background: #f1f5f9; font-weight: bold; color: #0f172a; border-top: 1px solid #94a3b8; border-bottom: none; padding: 6px 9px; }
        .muted { color: #64748b; font-size: 8pt; }
        .right-pill { display: inline-block; padding: 1px 7px; border-radius: 3px; font-size: 7.5pt; font-weight: bold; margin-left: 6px; }
        .right-yes { background: #d1fae5; color: #065f46; border: 1px solid #6ee7b7; }
        .right-no { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .total-banner { background: #1e3a5f; color: #ffffff; border-radius: 5px; margin-top: 10px; margin-bottom: 12px; }
        .total-banner td { padding: 9px 14px; vertical-align: middle; }
        .total-label { font-size: 9.5pt; font-weight: bold; letter-spacing: 0.6px; text-transform: uppercase; }
        .total-sub { font-size: 7.5pt; color: #cbd5e1; margin-top: 1px; }
        .total-value { text-align: right; font-size: 15pt; font-weight: bold; white-space: nowrap; }
        .place-date { text-align: center; font-size: 9pt; color: #334155; margin-top: 6px; margin-bottom: 12px; }
        .signatures-table { width: 100%; margin-top: 4px; }
        .signatures-table td { width: 48%; vertical-align: top; }
        .sig-box { border: 1px solid #cbd5e1; border-radius: 4px; padding: 7px 10px; height: 82px; background: #ffffff; }
        .sig-title { font-size: 8pt; font-weight: bold; text-transform: uppercase; color: #1e3a5f; letter-spacing: 0.4px; border-bottom: 1px solid #e2e8f0; padding-bottom: 4px; text-align: center; }
        .sig-name { font-size: 7.5pt; color: #64748b; text-align: center; margin-top: 44px; }
        .doc-footer { margin-top: 10px; padding-top: 6px; border-top: 1px solid #e2e8f0; font-size: 7pt; color: #94a3b8; }
    </style>
</head>
<body>
@php
    \Carbon\Carbon::setLocale('es');
    $travelDateObj = $allowance->travel_date ?? now();
    $travelDateFormatted = $travelDateObj->translatedFormat('l, j \d\e F \d\e Y');
    $travelEndFormatted = ($allowance->travel_end_date && $allowance->travel_end_date->ne($travelDateObj))
        ? $allowance->travel_end_date->translatedFormat('j \d\e F \d\e Y')
        : null;

    $issueDateObj = $allowance->issue_date ?? now();
    $issueDateFormatted = $issueDateObj->translatedFormat('l, j \d\e F \d\e Y');

    $fmt = fn($val, $dec = 2) => number_format((float) $val, $dec, ',', '.');
    $fmtEur = fn($val) => number_format((float) $val, 2, ',', '.') . ' €';
    $fmtDays = function ($days) {
        $f = (float) $days;
        return ($f == floor($f)) ? (string) ((int) $f) : number_format($f, 1, ',', '.');
    };

    $distanceKm      = (float) $allowance->distance_km;
    $kmRate          = (float) $allowance->km_rate;
    $ownVehicleTotal = (float) $allowance->own_vehicle_total;
    $publicTransport = (float) $allowance->public_transport_amount;
    $otherTravel     = (float) $allowance->other_travel_amount;
    $totalA          = (float) $allowance->total_a;

    $hasRight       = (bool) $allowance->has_allowance_right;
    $halfDays       = (float) $allowance->half_diet_days;
    $halfRate       = (float) $allowance->half_diet_rate;
    $halfTotal      = (float) $allowance->half_diet_total;
    $fullDays       = (float) $allowance->full_diet_days;
    $fullRate       = (float) $allowance->full_diet_rate;
    $fullTotal      = (float) $allowance->full_diet_total;
    $overnightDays  = (float) $allowance->overnight_days;
    $overnightRate  = (float) $allowance->overnight_rate;
    $overnightTotal = (float) $allowance->overnight_total;
    $totalB         = (float) $allowance->total_b;
    $totalAmount    = (float) $allowance->total_amount;

    $entityName   = trim((string) ($allowance->entity_name ?: ($allowance->team?->name ?? '')));
    $municipality = trim((string) ($allowance->municipality ?? ''));
    $authTreatment = $allowance->authorizer_treatment ?: 'D./Dña.';
    $authName = $allowance->authorizer_name ?: '____________________________';
    $authRole = $allowance->authorizer_role ?: ('Responsable de ' . $entityName);
    $benTreatment = $allowance->beneficiary_treatment ?: 'D.';
    $benName = $allowance->beneficiary_name ?: ($owner?->name ?? '');
    $benRole = $allowance->beneficiary_role ?: 'Concejal/Funcionario/Personal municipal';
    $leftSig = $allowance->left_signature_label ?: 'EL/LA RESPONSABLE';
    $rightSig = $allowance->right_signature_label ?: 'EL CONCEJAL O FUNCIONARIO';
@endphp

<div class="top-accent"></div>

<table class="header-table">
    <tr>
        @if(!empty($logoDataUri))
        <td class="logo-cell">
            <img src="{{ $logoDataUri }}" class="header-logo" alt="Escudo">
        </td>
        @endif
        <td>
            <div class="entity-name">{{ str_replace("\n", ' ', $entityName) ?: 'Administración / Entidad' }}</div>
            @if(!empty($municipality))
                <div class="entity-sub">{{ $municipality }}</div>
            @endif
        </td>
        <td class="doc-title-cell">
            <span class="doc-badge">JUSTIFICACIÓN DE DIETAS</span>
            <div class="doc-subtitle">Indemnización por razón del servicio</div>
        </td>
    </tr>
</table>

<div class="auth-box">
    <p class="auth-text">
        {{ $authTreatment }} <strong>{{ $authName }}</strong>, {{ $authRole }}, por la presente
        <strong>AUTORIZO</strong> al {{ $benRole }} {{ $benTreatment }} <strong>{{ $benName }}</strong>
        a que el día <strong>{{ $travelDateFormatted }}</strong>@if($travelEndFormatted) (hasta el {{ $travelEndFormatted }})@endif
        realice un viaje oficial para resolver el asunto <strong>«{{ $allowance->title }}»</strong>
        @if(!empty($allowance->destination)) con destino a <strong>{{ $allowance->destination }}</strong>@endif,
        bajo las siguientes condiciones:
    </p>
    <table class="meta-grid">
        <tr>
            <td style="width: 34%;">
                <span class="meta-label">Asunto / Evento</span>
                <span class="meta-val">{{ $allowance->title }}</span>
            </td>
            <td style="width: 22%;">
                <span class="meta-label">Destino</span>
                <span class="meta-val">{{ $allowance->destination ?: '—' }}</span>
            </td>
            <td style="width: 26%;">
                <span class="meta-label">Horario del viaje</span>
                <span class="meta-val">{{ $allowance->travel_schedule ?: '—' }}</span>
            </td>
            <td style="width: 18%;">
                <span class="meta-label">Vehículo / Matrícula</span>
                <span class="meta-val">{{ !empty($allowance->vehicle_plate) ? strtoupper($allowance->vehicle_plate) : ($distanceKm > 0 ? 'Vehículo propio' : '—') }}</span>
            </td>
        </tr>
    </table>
</div>

<div class="section-bar">
    A) Gastos por Desplazamiento
    <span class="section-bar-right">{{ $fmtEur($totalA) }}</span>
</div>
<table class="calc-table">
    <thead>
        <tr>
            <th style="width: 44%;">Concepto</th>
            <th style="width: 24%;">Cantidad / Detalle</th>
            <th class="num" style="width: 16%;">Tarifa</th>
            <th class="num" style="width: 16%;">Importe</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td><strong>Con vehículo propio</strong> <span class="muted">(kilometraje)</span></td>
            <td>{{ $distanceKm > 0 ? ($distanceKm == floor($distanceKm) ? (int)$distanceKm : $fmt($distanceKm)) . ' km' : '—' }}</td>
            <td class="num">{{ $fmt($kmRate) }} €/km</td>
            <td class="num">{{ $ownVehicleTotal > 0 ? $fmtEur($ownVehicleTotal) : '—' }}</td>
        </tr>
        <tr>
            <td><strong>Con billete de medio de transporte público</strong></td>
            <td class="muted">{{ $publicTransport > 0 ? 'Según justificante' : '—' }}</td>
            <td class="num muted">—</td>
            <td class="num">{{ $publicTransport > 0 ? $fmtEur($publicTransport) : '—' }}</td>
        </tr>
        @if($otherTravel > 0)
        <tr>
            <td><strong>Otros gastos de desplazamiento</strong> <span class="muted">(peajes / aparcamiento)</span></td>
            <td class="muted">Según tickets</td>
            <td class="num muted">—</td>
            <td class="num">{{ $fmtEur($otherTravel) }}</td>
        </tr>
        @endif
        <tr class="subtotal-row">
            <td colspan="3" class="num">TOTAL A) — Gastos por desplazamiento</td>
            <td class="num">{{ $fmtEur($totalA) }}</td>
        </tr>
    </tbody>
</table>

<div class="section-bar">
    B) Clase de Dieta
    <span class="right-pill {{ $hasRight ? 'right-yes' : 'right-no' }}">
        CON DERECHO A DIETA: {{ $hasRight ? 'SÍ' : 'NO' }}
    </span>
    <span class="section-bar-right">{{ $fmtEur($totalB) }}</span>
</div>
<table class="calc-table">
    <thead>
        <tr>
            <th style="width: 44%;">Modalidad</th>
            <th style="width: 24%;">Días / Noches</th>
            <th class="num" style="width: 16%;">Tarifa unitaria</th>
            <th class="num" style="width: 16%;">Importe</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td><strong>1. Media Dieta</strong> <span class="muted">(manutención parcial)</span></td>
            <td>{{ ($hasRight && $halfDays > 0) ? $fmtDays($halfDays) . ' ' . ($halfDays == 1 ? 'día' : 'días') : '—' }}</td>
            <td class="num">{{ $fmtEur($halfRate) }}</td>
            <td class="num">{{ $halfTotal > 0 ? $fmtEur($halfTotal) : '—' }}</td>
        </tr>
        <tr>
            <td><strong>2. Dieta Entera</strong> <span class="muted">(manutención completa)</span></td>
            <td>{{ ($hasRight && $fullDays > 0) ? $fmtDays($fullDays) . ' ' . ($fullDays == 1 ? 'día' : 'días') : '—' }}</td>
            <td class="num">{{ $fmtEur($fullRate) }}</td>
            <td class="num">{{ $fullTotal > 0 ? $fmtEur($fullTotal) : '—' }}</td>
        </tr>
        <tr>
            <td><strong>3. Pernoctar</strong> <span class="muted">(alojamiento)</span></td>
            <td>{{ ($hasRight && $overnightDays > 0) ? $fmtDays($overnightDays) . ' ' . ($overnightDays == 1 ? 'noche' : 'noches') : '—' }}</td>
            <td class="num">{{ $fmtEur($overnightRate) }}</td>
            <td class="num">{{ $overnightTotal > 0 ? $fmtEur($overnightTotal) : '—' }}</td>
        </tr>
        <tr class="subtotal-row">
            <td colspan="3" class="num">TOTAL B) — Dietas</td>
            <td class="num">{{ $fmtEur($totalB) }}</td>
        </tr>
    </tbody>
</table>

<table class="total-banner">
    <tr>
        <td>
            <div class="total-label">Total a Indemnizar — A) + B)</div>
            <div class="total-sub">Desplazamiento ({{ $fmtEur($totalA) }}) + Dietas ({{ $fmtEur($totalB) }})</div>
        </td>
        <td class="total-value">{{ $fmtEur($totalAmount) }}</td>
    </tr>
</table>

<div class="place-date">
    En @if(!empty($municipality))<strong>{{ $municipality }}</strong>, a @endif<strong>{{ $issueDateFormatted }}</strong>
</div>

<table class="signatures-table">
    <tr>
        <td>
            <div class="sig-box">
                <div class="sig-title">{{ str_replace("\n", ' ', $leftSig) }}</div>
                <div class="sig-name">{{ trim($authTreatment . ' ' . $authName) }}</div>
            </div>
        </td>
        <td style="width: 4%;"></td>
        <td>
            <div class="sig-box">
                <div class="sig-title">{{ str_replace("\n", ' ', $rightSig) }}</div>
                <div class="sig-name">{{ trim($benTreatment . ' ' . $benName) }}</div>
            </div>
        </td>
    </tr>
</table>

<table class="doc-footer">
    <tr>
        <td>Documento de Justificación de Dietas · {{ str_replace("\n", ' ', $entityName) }}</td>
        <td style="text-align: right;">Ref.: {{ strtoupper(substr((string) ($allowance->uuid ?? ''), 0, 8)) ?: 'DIETA' }} · Generado el {{ now()->format('d/m/Y') }}</td>
    </tr>
</table>
</body>
</html>
