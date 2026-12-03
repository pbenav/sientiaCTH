<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Dossier de Justificación de Dietas ({{ count($entries) }})</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 1.05cm 1.35cm 1.05cm 1.35cm;
        }
        * { box-sizing: border-box; }
        body {
            font-family: "DejaVu Sans", Arial, sans-serif;
            font-size: 9pt;
            color: #1e293b;
            line-height: 1.38;
            margin: 0;
            padding: 0;
        }
        table { border-collapse: collapse; width: 100%; }
        .page-break { page-break-before: always; }

        .top-accent { height: 4px; background: #1e3a5f; margin-bottom: 12px; }
        .header-table { margin-bottom: 12px; border-bottom: 1.5px solid #cbd5e1; }
        .header-table td { vertical-align: middle; padding-bottom: 10px; }
        .logo-cell { width: 68px; padding-right: 12px; text-align: center; }
        .header-logo { max-height: 58px; max-width: 62px; }
        .entity-name { font-size: 11.5pt; font-weight: bold; color: #0f172a; line-height: 1.2; }
        .entity-sub { font-size: 8pt; color: #64748b; margin-top: 2px; }
        .doc-title-cell { text-align: right; width: 250px; }
        .doc-badge { display: inline-block; background: #1e3a5f; color: #ffffff; font-size: 10pt; font-weight: bold; letter-spacing: 0.7px; padding: 5px 12px; border-radius: 4px; }
        .doc-subtitle { font-size: 7.5pt; color: #64748b; margin-top: 4px; text-transform: uppercase; letter-spacing: 0.5px; }

        .auth-box { background: #f8fafc; border: 1px solid #cbd5e1; border-left: 4px solid #1e3a5f; border-radius: 4px; padding: 10px 13px; margin-bottom: 11px; }
        .auth-text { font-size: 8.8pt; line-height: 1.55; color: #1e293b; text-align: justify; margin: 0 0 9px 0; }
        .meta-grid { width: 100%; border-top: 1px solid #e2e8f0; }
        .meta-grid td { padding: 5px 8px 2px 0; vertical-align: top; }
        .meta-label { font-size: 6.8pt; font-weight: bold; text-transform: uppercase; color: #64748b; letter-spacing: 0.4px; display: block; }
        .meta-val { font-size: 8.6pt; font-weight: bold; color: #0f172a; }

        .section-bar { background: #e2e8f0; color: #0f172a; font-size: 8.3pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.6px; padding: 5px 10px; border-left: 4px solid #0f766e; margin-top: 10px; }
        .section-bar-right { float: right; font-weight: bold; color: #0f766e; }
        .calc-table { border: 1px solid #cbd5e1; border-top: none; margin-bottom: 10px; }
        .calc-table th { background: #f8fafc; color: #475569; font-size: 7.2pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; padding: 5px 8px; border-bottom: 1px solid #cbd5e1; text-align: left; }
        .calc-table th.num, .calc-table td.num { text-align: right; white-space: nowrap; }
        .calc-table td { padding: 6px 8px; border-bottom: 1px solid #e2e8f0; font-size: 8.5pt; vertical-align: middle; }
        .calc-table tr.subtotal-row td { background: #f1f5f9; font-weight: bold; color: #0f172a; border-top: 1px solid #94a3b8; border-bottom: none; padding: 6px 8px; }
        .muted { color: #64748b; font-size: 7.8pt; }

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

        /* Anexo de tickets */
        .receipt-card { border: 1px solid #cbd5e1; border-radius: 5px; padding: 8px; background: #ffffff; margin-bottom: 10px; page-break-inside: avoid; }
        .receipt-img { max-width: 100%; max-height: 270px; display: block; margin: 6px auto 0 auto; border: 1px solid #e2e8f0; }
    </style>
</head>
<body>
@php
    \Carbon\Carbon::setLocale('es');
    $fmt = fn($val, $dec = 2) => number_format((float) $val, $dec, ',', '.');
    $fmtEur = fn($val) => number_format((float) $val, 2, ',', '.') . ' €';
    $fmtDays = function ($days) {
        $f = (float) $days;
        return ($f == floor($f)) ? (string) ((int) $f) : number_format($f, 1, ',', '.');
    };
    $hasRenderedAnyPage = false;
@endphp

@if($includeSummary && count($entries) > 0)
    @php
        $hasRenderedAnyPage = true;
        $sumA = collect($entries)->sum(fn($e) => (float) ($e['data']['total_a'] ?? 0));
        $sumB = collect($entries)->sum(fn($e) => (float) ($e['data']['total_b'] ?? 0));
        $sumTotal = collect($entries)->sum(fn($e) => (float) ($e['data']['total_amount'] ?? 0));
        $sumKm = collect($entries)->sum(fn($e) => (float) ($e['data']['distance_km'] ?? 0));
        $firstData = $entries[0]['data'] ?? [];
        $summaryEntity = trim((string) ($userSettings->entity_name ?: ($firstData['entity_name'] ?? $teamName ?? '')));
        $summaryMunicipality = trim((string) ($userSettings->municipality ?: ($firstData['municipality'] ?? '')));
        $summaryLeftSig = $userSettings->left_signature_label ?: ($firstData['left_signature_label'] ?? 'EL/LA RESPONSABLE');
        $summaryRightSig = $userSettings->right_signature_label ?: ($firstData['right_signature_label'] ?? 'EL/LA INTERESADO/A');
        $summaryAuthName = trim(($userSettings->authorizer_treatment ?: '') . ' ' . ($userSettings->authorizer_name ?: ($firstData['authorizer_name'] ?? '')));
        $summaryBenName = trim(($userSettings->beneficiary_treatment ?: '') . ' ' . ($userSettings->beneficiary_name_default ?: ($generatedBy->name ?? '')));
    @endphp
    <div class="top-accent"></div>
    <table class="header-table">
        <tr>
            @if(!empty($summaryLogoDataUri))
                <td class="logo-cell"><img src="{{ $summaryLogoDataUri }}" class="header-logo" alt="Escudo"></td>
            @endif
            <td>
                <div class="entity-name">{{ str_replace("\n", ' ', $summaryEntity) ?: 'Administración / Entidad' }}</div>
                @if(!empty($summaryMunicipality))
                    <div class="entity-sub">{{ $summaryMunicipality }}</div>
                @endif
            </td>
            <td class="doc-title-cell">
                <span class="doc-badge">RELACIÓN DE DIETAS</span>
                <div class="doc-subtitle">Dossier de liquidación ({{ count($entries) }} {{ count($entries) === 1 ? 'dieta' : 'dietas' }})</div>
            </td>
        </tr>
    </table>

    <div class="auth-box">
        <p class="auth-text" style="margin-bottom: 0;">
            Relación resumen de las <strong>{{ count($entries) }}</strong> justificaciones de dietas y gastos de desplazamiento adjuntas en el presente documento para su tramitación y liquidación, emitida el <strong>{{ now()->translatedFormat('l, j \d\e F \d\e Y') }}</strong>.
        </p>
    </div>

    <div class="section-bar">
        Desglose de Dietas Incluidas en el Lote
        <span class="section-bar-right">{{ count($entries) }} registros</span>
    </div>
    <table class="calc-table">
        <thead>
            <tr>
                <th style="width: 5%;">#</th>
                <th style="width: 12%;">Fecha</th>
                <th style="width: 31%;">Asunto / Evento</th>
                <th style="width: 16%;">Destino</th>
                <th class="num" style="width: 9%;">Km</th>
                <th class="num" style="width: 9%;">Total A</th>
                <th class="num" style="width: 9%;">Total B</th>
                <th class="num" style="width: 9%;">Total A+B</th>
            </tr>
        </thead>
        <tbody>
            @foreach($entries as $idx => $entry)
                @php $d = $entry['data']; @endphp
                <tr>
                    <td class="muted">{{ $idx + 1 }}</td>
                    <td style="white-space: nowrap;">{{ !empty($d['travel_date']) ? \Carbon\Carbon::parse($d['travel_date'])->format('d/m/Y') : '—' }}</td>
                    <td><strong>{{ $entry['title'] }}</strong></td>
                    <td>{{ $d['destination'] ?: '—' }}</td>
                    <td class="num">{{ $fmt($d['distance_km'] ?? 0, 1) }}</td>
                    <td class="num">{{ $fmtEur($d['total_a'] ?? 0) }}</td>
                    <td class="num">{{ $fmtEur($d['total_b'] ?? 0) }}</td>
                    <td class="num"><strong>{{ $fmtEur($d['total_amount'] ?? 0) }}</strong></td>
                </tr>
            @endforeach
            <tr class="subtotal-row">
                <td colspan="4" class="num">TOTALES DEL LOTE</td>
                <td class="num">{{ $fmt($sumKm, 1) }} km</td>
                <td class="num">{{ $fmtEur($sumA) }}</td>
                <td class="num">{{ $fmtEur($sumB) }}</td>
                <td class="num">{{ $fmtEur($sumTotal) }}</td>
            </tr>
        </tbody>
    </table>

    <table class="total-banner">
        <tr>
            <td>
                <div class="total-label">Importe Total del Lote a Indemnizar</div>
                <div class="total-sub">Desplazamiento ({{ $fmtEur($sumA) }}) + Dietas ({{ $fmtEur($sumB) }}) · {{ $fmt($sumKm, 1) }} km totales</div>
            </td>
            <td class="total-value">{{ $fmtEur($sumTotal) }}</td>
        </tr>
    </table>

    <div class="place-date">
        En @if(!empty($summaryMunicipality))<strong>{{ $summaryMunicipality }}</strong>, a @endif<strong>{{ now()->translatedFormat('l, j \d\e F \d\e Y') }}</strong>
    </div>

    <table class="signatures-table">
        <tr>
            <td>
                <div class="sig-box">
                    <div class="sig-title">{{ str_replace("\n", ' ', $summaryLeftSig) }}</div>
                    <div class="sig-name">{{ $summaryAuthName }}</div>
                </div>
            </td>
            <td style="width: 4%;"></td>
            <td>
                <div class="sig-box">
                    <div class="sig-title">{{ str_replace("\n", ' ', $summaryRightSig) }}</div>
                    <div class="sig-name">{{ $summaryBenName }}</div>
                </div>
            </td>
        </tr>
    </table>

    <table class="doc-footer">
        <tr>
            <td>Relación de Dietas · {{ str_replace("\n", ' ', $summaryEntity) }}</td>
            <td style="text-align: right;">Lote de {{ count($entries) }} documentos · Generado el {{ now()->format('d/m/Y H:i') }}</td>
        </tr>
    </table>
@endif

@foreach($entries as $idx => $entry)
    @php
        $data = $entry['data'];
        $logoDataUri = $entry['logoDataUri'] ?? null;
        $travelDateObj = !empty($data['travel_date']) ? \Carbon\Carbon::parse($data['travel_date']) : now();
        $travelDateFormatted = $travelDateObj->translatedFormat('l, j \d\e F \d\e Y');
        $travelEndFormatted = !empty($data['travel_end_date']) && $data['travel_end_date'] !== ($data['travel_date'] ?? null)
            ? \Carbon\Carbon::parse($data['travel_end_date'])->translatedFormat('j \d\e F \d\e Y')
            : null;
        $issueDateObj = !empty($data['issue_date']) ? \Carbon\Carbon::parse($data['issue_date']) : now();
        $issueDateFormatted = $issueDateObj->translatedFormat('l, j \d\e F \d\e Y');

        $distanceKm      = (float) ($data['distance_km'] ?? 0);
        $kmRate          = (float) ($data['km_rate'] ?? 0.26);
        $ownVehicleTotal = (float) ($data['own_vehicle_total'] ?? 0);
        $publicTransport = (float) ($data['public_transport_amount'] ?? 0);
        $otherTravel     = (float) ($data['other_travel_amount'] ?? 0);
        $totalA          = (float) ($data['total_a'] ?? 0);

        $hasRight       = (bool) ($data['has_allowance_right'] ?? true);
        $halfDays       = (float) ($data['half_diet_days'] ?? 0);
        $halfRate       = (float) ($data['half_diet_rate'] ?? 20.42);
        $halfTotal      = (float) ($data['half_diet_total'] ?? 0);
        $fullDays       = (float) ($data['full_diet_days'] ?? 0);
        $fullRate       = (float) ($data['full_diet_rate'] ?? 40.82);
        $fullTotal      = (float) ($data['full_diet_total'] ?? 0);
        $overnightDays  = (float) ($data['overnight_days'] ?? 0);
        $overnightRate  = (float) ($data['overnight_rate'] ?? 64.27);
        $overnightTotal = (float) ($data['overnight_total'] ?? 0);
        $totalB         = (float) ($data['total_b'] ?? 0);
        $totalAmount    = (float) ($data['total_amount'] ?? 0);

        $entityName    = trim((string) ($data['entity_name'] ?: ($teamName ?? '')));
        $municipality  = trim((string) ($data['municipality'] ?? ''));
        $authTreatment = $data['authorizer_treatment'] ?: 'D./Dña.';
        $authName      = $data['authorizer_name'] ?: '____________________________';
        $authRole      = $data['authorizer_role'] ?: ('Responsable de ' . $entityName);
        $benTreatment  = $data['beneficiary_treatment'] ?: 'D.';
        $benName       = $data['beneficiary_name'] ?: ($entry['ownerName'] ?? '');
        $benRole       = $data['beneficiary_role'] ?: 'Concejal/Funcionario/Personal municipal';
        $leftSig       = $data['left_signature_label'] ?: 'EL/LA RESPONSABLE';
        $rightSig      = $data['right_signature_label'] ?: 'EL CONCEJAL O FUNCIONARIO';
    @endphp

    <div class="{{ $hasRenderedAnyPage ? 'page-break' : '' }}">
        @php $hasRenderedAnyPage = true; @endphp
        <div class="top-accent"></div>

        <table class="header-table">
            <tr>
                @if(!empty($logoDataUri))
                    <td class="logo-cell"><img src="{{ $logoDataUri }}" class="header-logo" alt="Escudo"></td>
                @endif
                <td>
                    <div class="entity-name">{{ str_replace("\n", ' ', $entityName) ?: 'Administración / Entidad' }}</div>
                    @if(!empty($municipality))
                        <div class="entity-sub">{{ $municipality }}</div>
                    @endif
                </td>
                <td class="doc-title-cell">
                    <span class="doc-badge">JUSTIFICACIÓN DE DIETAS</span>
                    <div class="doc-subtitle">Documento {{ $idx + 1 }} de {{ count($entries) }} · Indemnización por servicio</div>
                </td>
            </tr>
        </table>

        <div class="auth-box">
            <p class="auth-text">
                {{ $authTreatment }} <strong>{{ $authName }}</strong>, {{ $authRole }}, por la presente
                <strong>AUTORIZO</strong> al {{ $benRole }} {{ $benTreatment }} <strong>{{ $benName }}</strong>
                a que el día <strong>{{ $travelDateFormatted }}</strong>@if($travelEndFormatted) (hasta el {{ $travelEndFormatted }})@endif
                realice un viaje oficial para resolver el asunto <strong>«{{ $entry['title'] }}»</strong>
                @if(!empty($data['destination'])) con destino a <strong>{{ $data['destination'] }}</strong>@endif,
                bajo las siguientes condiciones:
            </p>
            <table class="meta-grid">
                <tr>
                    <td style="width: 34%;">
                        <span class="meta-label">Asunto / Evento</span>
                        <span class="meta-val">{{ $entry['title'] }}</span>
                    </td>
                    <td style="width: 22%;">
                        <span class="meta-label">Destino</span>
                        <span class="meta-val">{{ $data['destination'] ?: '—' }}</span>
                    </td>
                    <td style="width: 26%;">
                        <span class="meta-label">Horario del viaje</span>
                        <span class="meta-val">{{ $data['travel_schedule'] ?: '—' }}</span>
                    </td>
                    <td style="width: 18%;">
                        <span class="meta-label">Vehículo / Matrícula</span>
                        <span class="meta-val">{{ !empty($data['vehicle_plate']) ? strtoupper($data['vehicle_plate']) : ($distanceKm > 0 ? 'Vehículo propio' : '—') }}</span>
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
                <td style="text-align: right;">Ref.: {{ strtoupper(substr((string) ($entry['uuid'] ?? ''), 0, 8)) ?: 'DIETA' }} · Generado el {{ now()->format('d/m/Y') }}</td>
            </tr>
        </table>
    </div>
@endforeach

@if(!empty($receiptAnnexes))
    <div class="page-break">
        <div class="top-accent"></div>
        <div class="section-bar" style="margin-top: 0; margin-bottom: 12px;">
            Anexo — Tickets y Justificantes Gráficos ({{ count($receiptAnnexes) }})
        </div>

        @foreach(array_chunk($receiptAnnexes, 2) as $pair)
            <table style="width: 100%; margin-bottom: 10px;">
                <tr>
                    @foreach($pair as $rec)
                        <td style="width: 49%; vertical-align: top; padding-right: 6px;">
                            <div class="receipt-card">
                                <div style="font-size: 8pt; font-weight: bold; color: #0f172a;">{{ $rec['allowance_title'] }}</div>
                                <div style="font-size: 7.5pt; color: #475569; margin-top: 2px;">
                                    {{ $rec['label'] }}
                                    @if($rec['amount'] !== null) · <strong style="color: #0f766e;">{{ $fmtEur($rec['amount']) }}</strong>@endif
                                </div>
                                <img src="{{ $rec['data_uri'] }}" class="receipt-img" alt="Ticket">
                            </div>
                        </td>
                    @endforeach
                    @if(count($pair) === 1)
                        <td style="width: 49%;"></td>
                    @endif
                </tr>
            </table>
        @endforeach
    </div>
@endif
</body>
</html>
