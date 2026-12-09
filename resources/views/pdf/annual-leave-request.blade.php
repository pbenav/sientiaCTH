<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Solicitud de Vacaciones y Asuntos Propios</title>
    <style>
        @page { margin: 18mm 16mm 18mm 16mm; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9.5pt;
            color: #1f2937;
            line-height: 1.45;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #0f766e;
            padding-bottom: 10px;
            margin-bottom: 14px;
            border-collapse: collapse;
        }
        .header-table td { vertical-align: middle; }
        .entity-name { font-size: 11pt; font-weight: bold; color: #0f766e; }
        .doc-title { font-size: 13pt; font-weight: bold; color: #111827; margin-top: 2px; }
        .doc-subtitle { font-size: 8.5pt; color: #4b5563; }

        .section-title {
            font-size: 9pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #0f766e;
            border-bottom: 1px solid #d1d5db;
            padding-bottom: 3px;
            margin: 14px 0 8px 0;
        }

        .info-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        .info-grid td {
            padding: 5px 8px;
            border: 1px solid #e5e7eb;
            font-size: 9pt;
        }
        .info-label {
            width: 24%;
            background: #f9fafb;
            font-weight: bold;
            color: #374151;
        }

        .kpi-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 8px -6px 12px -6px;
        }
        .kpi-box {
            border: 1px solid #d1d5db;
            border-radius: 6px;
            background: #f9fafb;
            padding: 8px 10px;
            text-align: center;
        }
        .kpi-num { font-size: 15pt; font-weight: bold; color: #111827; }
        .kpi-lbl { font-size: 7.5pt; text-transform: uppercase; color: #6b7280; font-weight: bold; }

        .range-box {
            background: #f0fdfa;
            border: 1px solid #99f6e4;
            border-radius: 6px;
            padding: 8px 10px;
            margin-bottom: 10px;
            font-size: 9pt;
        }
        .range-box ul { margin: 4px 0 0 16px; padding: 0; }
        .range-box li { margin-bottom: 2px; }

        .days-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
            font-size: 8.5pt;
        }
        .days-table th {
            background: #0f766e;
            color: #ffffff;
            text-align: left;
            padding: 5px 8px;
            font-size: 8pt;
            text-transform: uppercase;
        }
        .days-table td {
            padding: 4px 8px;
            border-bottom: 1px solid #e5e7eb;
        }
        .days-table tr:nth-child(even) td { background: #f9fafb; }

        .badge {
            display: inline-block;
            padding: 1px 6px;
            border-radius: 4px;
            font-size: 7.5pt;
            font-weight: bold;
        }
        .badge-vac { background: #dcfce7; color: #166534; }
        .badge-prev { background: #cffafe; color: #155e75; }
        .badge-pers { background: #ffedd5; color: #9a3412; }

        .solicita-box {
            margin-top: 14px;
            padding: 10px 12px;
            border: 1px solid #d1d5db;
            background: #ffffff;
            border-radius: 6px;
            font-size: 9pt;
        }
        .signature-area {
            margin-top: 28px;
            text-align: center;
            font-size: 9pt;
            page-break-inside: avoid;
        }
        .signature-line {
            margin: 44px auto 4px auto;
            width: 240px;
            border-top: 1px solid #374151;
        }
        .footer-note {
            margin-top: 16px;
            font-size: 7.5pt;
            color: #6b7280;
            text-align: center;
        }
    </style>
</head>
<body>
@php
    $fullName = trim(($targetUser->name ?? '') . ' ' . ($targetUser->family_name1 ?? '') . ' ' . ($targetUser->family_name2 ?? ''));
    $entityTitle = !empty($settings->entity_name) ? $settings->entity_name : $team->name;
    $municipality = $settings->municipality ?? '';
    $logoDataUri = $settings->logo_data_uri ?? null;
    $docHeading = $allowsPersonalDays && $typesFilter !== 'vacation'
        ? ($typesFilter === 'personal' ? 'SOLICITUD DE DÍAS DE ASUNTOS PROPIOS' : 'SOLICITUD DE VACACIONES Y ASUNTOS PROPIOS')
        : 'SOLICITUD DE DÍAS DE VACACIONES';
@endphp

<table class="header-table">
    <tr>
        @if($logoDataUri)
            <td style="width: 68px; padding-right: 12px;">
                <img src="{{ $logoDataUri }}" style="max-height: 54px; max-width: 64px;" alt="Escudo">
            </td>
        @endif
        <td>
            <div class="entity-name">{{ $entityTitle }}</div>
            <div class="doc-title">{{ $docHeading }}</div>
            <div class="doc-subtitle">
                Periodo seleccionado: del <strong>{{ $summary['from']->format('d/m/Y') }}</strong> al <strong>{{ $summary['to']->format('d/m/Y') }}</strong>
                · Modo de cómputo: {{ $targetUser->vacation_calculation_type === 'natural' ? 'Días naturales' : 'Días hábiles' }}
            </div>
        </td>
    </tr>
</table>

<div class="section-title">1. Datos de la persona solicitante</div>
<table class="info-grid">
    <tr>
        <td class="info-label">Nombre y apellidos</td>
        <td style="width: 34%;">{{ $fullName }}</td>
        <td class="info-label">DNI / NIF</td>
        <td>{{ $targetUser->dni ?: '—' }}</td>
    </tr>
    <tr>
        <td class="info-label">Correo electrónico</td>
        <td>{{ $targetUser->email }}</td>
        <td class="info-label">Unidad / Equipo</td>
        <td>{{ $team->name }}</td>
    </tr>
</table>

<div class="section-title">2. Resumen de días solicitados</div>
<table class="kpi-table">
    <tr>
        <td>
            <div class="kpi-box">
                <div class="kpi-num" style="color: #15803d;">{{ $summary['counts']['vacation_total'] }}</div>
                <div class="kpi-lbl">Días de Vacaciones</div>
            </div>
        </td>
        @if($allowsPersonalDays)
            <td>
                <div class="kpi-box">
                    <div class="kpi-num" style="color: #c2410c;">{{ $summary['counts']['personal'] }}</div>
                    <div class="kpi-lbl">Asuntos Propios</div>
                </div>
            </td>
        @endif
        <td>
            <div class="kpi-box">
                <div class="kpi-num" style="color: #0f766e;">{{ $summary['counts']['total'] }}</div>
                <div class="kpi-lbl">Total Días en Periodo</div>
            </div>
        </td>
    </tr>
</table>

@if(!empty($summary['vacation_ranges']) || !empty($summary['personal_ranges']))
    <div class="range-box">
        <strong>Tramos agrupados:</strong>
        <ul>
            @foreach($summary['vacation_ranges'] as $r)
                <li>
                    <strong>{{ $r['type'] === 'vacation_previous' ? 'Vacaciones (año anterior)' : 'Vacaciones' }}:</strong>
                    @if($r['start'] === $r['end'])
                        {{ $r['start'] }} (1 día)
                    @else
                        Del {{ $r['start'] }} al {{ $r['end'] }} ({{ $r['days'] }} días)
                    @endif
                </li>
            @endforeach
            @foreach($summary['personal_ranges'] as $r)
                <li>
                    <strong>Asuntos propios:</strong>
                    @if($r['start'] === $r['end'])
                        {{ $r['start'] }} (1 día)
                    @else
                        Del {{ $r['start'] }} al {{ $r['end'] }} ({{ $r['days'] }} días)
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif

<div class="section-title">3. Relación detallada de días</div>
@if(empty($summary['all_days']))
    <p style="padding: 12px; background: #fef3c7; border: 1px solid #fcd34d; border-radius: 6px; color: #92400e;">
        No constan días de vacaciones ni de asuntos propios registrados en el rango del {{ $summary['from']->format('d/m/Y') }} al {{ $summary['to']->format('d/m/Y') }}.
    </p>
@else
    <table class="days-table">
        <thead>
            <tr>
                <th style="width: 8%;">#</th>
                <th style="width: 18%;">Fecha</th>
                <th style="width: 18%;">Día</th>
                <th style="width: 34%;">Tipo de permiso</th>
                <th style="width: 22%;">Estado en cuadrante</th>
            </tr>
        </thead>
        <tbody>
            @foreach($summary['all_days'] as $idx => $day)
                @php
                    $badgeCls = match($day['type']) {
                        'personal' => 'badge-pers',
                        'vacation_previous' => 'badge-prev',
                        default => 'badge-vac',
                    };
                @endphp
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td><strong>{{ $day['formatted'] }}</strong></td>
                    <td>{{ $day['weekday'] }}</td>
                    <td><span class="badge {{ $badgeCls }}">{{ $day['type_label'] }}</span></td>
                    <td>{{ $day['is_authorized'] ? 'Autorizado' : 'Pendiente / Planificado' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<div class="solicita-box">
    <strong>EXPONE Y SOLICITA:</strong>
    Que, conforme al calendario laboral vigente y a la planificación registrada en la plataforma de control horario,
    <strong>SOLICITA</strong> le sean concedidos los <strong>{{ $summary['counts']['total'] }} día(s)</strong> detallados en la relación anterior
    para su disfrute dentro del periodo comprendido entre el {{ $summary['from']->format('d/m/Y') }} y el {{ $summary['to']->format('d/m/Y') }}.
    @if(!empty($observations))
        <div style="margin-top: 6px; padding-top: 6px; border-top: 1px dashed #d1d5db;">
            <strong>Observaciones:</strong> {{ $observations }}
        </div>
    @endif
</div>

<div class="signature-area">
    <div>
        {{ $municipality ? 'En ' . $municipality . ', ' : 'A ' }}{{ now()->locale('es')->isoFormat('D [de] MMMM [de] YYYY') }}
    </div>
    <div class="signature-line"></div>
    <div><strong>Fdo.: {{ $fullName }}</strong></div>
    @if($targetUser->dni)
        <div style="font-size: 8pt; color: #6b7280;">DNI/NIF: {{ $targetUser->dni }}</div>
    @endif
</div>

<div class="footer-note">
    Documento generado desde sientiaCTH el {{ now()->format('d/m/Y H:i') }} para su presentación mediante instancia.
</div>
</body>
</html>
