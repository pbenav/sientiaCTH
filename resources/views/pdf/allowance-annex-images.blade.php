<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $section['title'] }}</title>
    <style>
        @page { margin: 14mm 15mm; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9.5pt;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        .header-bar {
            border-left: 4px solid {{ $section['accent'] }};
            background: {{ $section['bg'] }};
            padding: 9px 14px;
            margin-bottom: 12px;
        }
        .badge {
            font-size: 7.5pt;
            font-weight: bold;
            letter-spacing: 0.8px;
            color: {{ $section['accent'] }};
            text-transform: uppercase;
            margin-bottom: 3px;
        }
        .title {
            font-size: 13pt;
            font-weight: bold;
            color: #0f172a;
            margin: 0;
        }
        .card {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 9px 11px;
            margin-bottom: 11px;
            page-break-inside: avoid;
        }
        .card-head {
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 5px;
            margin-bottom: 7px;
        }
        .card-title {
            font-size: 9.8pt;
            font-weight: bold;
            color: #0f172a;
        }
        .card-meta {
            font-size: 8pt;
            color: #475569;
            margin-top: 2px;
        }
        .amount-pill {
            color: #0f766e;
            font-weight: bold;
        }
        .img-wrap {
            text-align: center;
            padding: 3px 0;
        }
        .img-wrap img {
            max-width: 100%;
            max-height: 170mm;
            border: 1px solid #e2e8f0;
        }
        .pdf-index-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .pdf-index-table th {
            background: #f1f5f9;
            color: #334155;
            font-size: 8.5pt;
            text-align: left;
            padding: 7px 10px;
            border: 1px solid #cbd5e1;
        }
        .pdf-index-table td {
            font-size: 8.8pt;
            padding: 7px 10px;
            border: 1px solid #cbd5e1;
        }
        .note {
            margin-top: 12px;
            font-size: 8.2pt;
            color: #64748b;
        }
        .warn-box {
            margin-top: 14px;
            border: 1px solid #fcd34d;
            background: #fffbeb;
            border-radius: 6px;
            padding: 9px 12px;
            font-size: 8.3pt;
            color: #92400e;
        }
    </style>
</head>
<body>
    <div class="header-bar">
        <div class="badge">{{ $section['badge'] }}</div>
        <h1 class="title">{{ $section['title'] }}</h1>
    </div>

    @if(!empty($images))
        @foreach($images as $idx => $img)
            <div class="card">
                <div class="card-head">
                    <div class="card-title">{{ $idx + 1 }}. {{ $img['label'] }}</div>
                    <div class="card-meta">
                        @if(!empty($img['allowance_title']))
                            Dieta: <strong>{{ $img['allowance_title'] }}</strong>
                        @endif
                        @if(!empty($img['type_label']))
                            &nbsp;·&nbsp; {{ $img['type_label'] }}
                        @endif
                        @if($img['amount'] !== null)
                            &nbsp;·&nbsp; Importe: <span class="amount-pill">{{ number_format((float) $img['amount'], 2, ',', '.') }} €</span>
                        @endif
                    </div>
                </div>
                <div class="img-wrap">
                    <img src="{{ $img['data_uri'] }}" alt="{{ $img['label'] }}">
                </div>
            </div>
        @endforeach
    @endif

    @if(!empty($pdfList))
        <p style="font-size: 9pt; color: #334155; margin-bottom: 8px;">
            A continuación se incorporan íntegros los siguientes documentos adjuntos al expediente:
        </p>
        <table class="pdf-index-table">
            <thead>
                <tr>
                    <th style="width: 34px; text-align: center;">#</th>
                    <th>Documento</th>
                    <th>Tipo</th>
                    <th>Dieta asociada</th>
                    <th style="width: 85px; text-align: right;">Importe</th>
                </tr>
            </thead>
            <tbody>
                @foreach($pdfList as $idx => $doc)
                    <tr>
                        <td style="text-align: center;">{{ $idx + 1 }}</td>
                        <td><strong>{{ $doc['label'] }}</strong></td>
                        <td>{{ $doc['type_label'] ?: 'Documento PDF' }}</td>
                        <td>{{ $doc['allowance_title'] ?: '—' }}</td>
                        <td style="text-align: right;">
                            {{ $doc['amount'] !== null ? number_format((float) $doc['amount'], 2, ',', '.') . ' €' : '—' }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="note">
            Los documentos originales figuran en las páginas siguientes de este mismo archivo PDF.
        </p>
    @endif

    @if(!empty($skippedList))
        <div class="warn-box">
            <strong>Adjuntos que no se pudieron incrustar automáticamente:</strong>
            <ul style="margin: 5px 0 0 18px; padding: 0;">
                @foreach($skippedList as $sk)
                    <li><strong>{{ $sk['label'] }}</strong> ({{ $sk['reason'] }})</li>
                @endforeach
            </ul>
        </div>
    @endif
</body>
</html>
