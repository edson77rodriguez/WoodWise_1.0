<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reporte SAWOPT-AI | Análisis #{{ $analysis->displayNumber() }}</title>
    <style>
        :root {
            --report-forest-deep: #063B27;
            --report-forest: #087A4B;
            --report-green: #0A9B5E;
            --report-green-pale: #DFF8EB;
            --report-background: #F1FCF6;
            --report-ink: #09251A;
            --report-orange: #FF8A24;
        }
        @page { size: A4 portrait; margin: 18px 22px 30px; }
        body { color: var(--report-ink); font-family: "DejaVu Sans", sans-serif; font-size: 8px; line-height: 1.18; }
        h1, h2, h3, p { margin: 0; }
        .brand { color: var(--report-forest-deep); font-size: 22px; font-weight: bold; }
        .subtitle { color: var(--report-ink); font-size: 9px; margin-top: 3px; }
        .report-title { border-bottom: 2px solid var(--report-forest); margin: 11px 0 8px; padding-bottom: 6px; }
        .report-title h1 { color: var(--report-forest-deep); font-size: 15px; margin-bottom: 8px; }
        .meta { color: var(--report-ink); font-size: 9px; }
        .section { margin-top: 6px; }
        .section-title { background: var(--report-green-pale); border-left: 3px solid var(--report-green); color: var(--report-forest-deep); font-size: 10px; font-weight: bold; margin-bottom: 4px; padding: 4px 7px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border-bottom: 1px solid var(--report-green-pale); padding: 2px 4px; text-align: left; vertical-align: top; }
        th { color: var(--report-ink); font-size: 9px; width: 36%; }
        .image-cell { text-align: center; width: 50%; }
        .input-image { max-height: 80px; max-width: 100%; width: auto; }
        .pattern-image { max-height: 90px; max-width: 100%; width: auto; }
        .status { background: var(--report-background); border: 1px solid var(--report-orange); color: var(--report-forest-deep); font-weight: bold; margin: 8px 0; padding: 7px 9px; }
        .status.calibrated { background: var(--report-green-pale); border-color: var(--report-green); color: var(--report-forest-deep); }
        .summary td { width: 50%; }
        .troza { border: 1px solid var(--report-green-pale); margin: 6px 0; page-break-inside: auto; }
        .troza-heading { background: var(--report-background); color: var(--report-forest-deep); font-size: 11px; font-weight: bold; padding: 4px 7px; }
        .troza-content { padding: 4px 7px; }
        .troza-layout { display: table; width: 100%; }
        .troza-details, .troza-pattern { display: table-cell; vertical-align: top; }
        .troza-details { padding-right: 10px; width: 67%; }
        .troza-pattern { text-align: center; width: 33%; }
        .subheading { color: var(--report-forest); font-size: 9px; font-weight: bold; margin: 5px 0 2px; }
        .muted { color: var(--report-ink); }
        .warning { background: var(--report-background); border-left: 3px solid var(--report-orange); margin-top: 6px; padding: 8px; }
        .footer { border-top: 1px solid var(--report-green-pale); bottom: -29px; color: var(--report-ink); font-size: 8px; left: 0; padding-top: 5px; position: fixed; right: 0; }
        .footer-brand { color: var(--report-forest-deep); font-weight: bold; }
    </style>
</head>
<body>
    <header>
        <div class="brand">SAWOPT-AI</div>
        <p class="subtitle">Sistema de visión por computadora para predicción de madera aserrada utilizando imágenes de trozas forestales</p>
    </header>

    <div class="report-title">
        <h1>REPORTE DE ANÁLISIS DE TROZA</h1>
        <div class="meta">
            Análisis #{{ $analysis->displayNumber() }}
            @if($analysisDate) | Fecha: {{ $analysisDate }} @endif
            | Propietario: {{ $ownerName }}
            | Parcela: {{ $parcelName }}
        </div>
    </div>

    <div class="status {{ $physicalCalibrationValid ? 'calibrated' : '' }}">
        {{ $calibrationLabel }}
    </div>

    <section class="section">
        <h2 class="section-title">DATOS DE ENTRADA</h2>
        @if(count($inputFields))
            <table>
                @foreach($inputFields as $field)
                    <tr>
                        <th>{{ $field['label'] }}</th>
                        <td>{{ is_numeric($field['value']) ? $field['value'] : $field['value'] }}@if($field['unit']) {{ $field['unit'] }}@endif</td>
                    </tr>
                @endforeach
            </table>
        @else
            <p class="muted">No hay datos de entrada disponibles.</p>
        @endif

        @if($faceAImage || $faceBImage)
            <table style="margin-top: 8px;">
                <tr>
                    @if($faceAImage)
                        <td class="image-cell"><strong>Cara A</strong><br><img class="input-image" src="{{ $faceAImage }}" alt="Imagen de cara A"></td>
                    @endif
                    @if($faceBImage)
                        <td class="image-cell"><strong>Cara B</strong><br><img class="input-image" src="{{ $faceBImage }}" alt="Imagen de cara B"></td>
                    @endif
                </tr>
            </table>
        @endif
    </section>

    <section class="section">
        <h2 class="section-title">RESUMEN DEL ANÁLISIS</h2>
        <table class="summary">
            <tr>
                @if($summary['detected'] !== null)<td>Trozas detectadas: <strong>{{ $summary['detected'] }}</strong></td>@endif
                @if($summary['processed'] !== null)<td>Trozas procesadas: <strong>{{ $summary['processed'] }}</strong></td>@endif
            </tr>
            <tr>
                @if($summary['errors'] !== null)<td>Errores: <strong>{{ $summary['errors'] }}</strong></td>@endif
                @if($summary['volume'] !== null)<td>{{ $physicalCalibrationValid ? 'Volumen calculado' : 'Volumen estimado' }}: <strong>{{ number_format($summary['volume'], 6) }} m³</strong></td>@endif
            </tr>
            <tr>
                @if($summary['recovery'] !== null)<td>Aprovechamiento {{ $physicalCalibrationValid ? 'global' : 'global estimado' }}: <strong>{{ number_format($summary['recovery'], 2) }}%</strong></td>@endif
                @if($summary['totalPieces'] !== null)<td>Total de piezas{{ $physicalCalibrationValid ? '' : ' estimadas' }}: <strong>{{ $summary['totalPieces'] }}</strong></td>@endif
            </tr>
        </table>
        @if(count($summary['products']))
            <p class="subheading">Productos totales</p>
            <table>
                @foreach($summary['products'] as $product)
                    <tr><th>{{ $product['label'] }}</th><td>{{ $product['quantity'] }}{{ $physicalCalibrationValid ? '' : ' estimadas' }}</td></tr>
                @endforeach
            </table>
        @endif
    </section>

    <section class="section">
        <h2 class="section-title">RESULTADOS Y RECOMENDACIÓN DE ASERRÍO POR TROZA</h2>
        @forelse($trozas as $troza)
            <article class="troza">
                <div class="troza-heading">TROZA @if($troza['number'] !== null)#{{ str_pad((string) $troza['number'], 2, '0', STR_PAD_LEFT) }}@endif</div>
                <div class="troza-content">
                    <div class="troza-layout">
                    <div class="troza-details">
                    @if(count($troza['fields']))
                        <table>
                            @foreach($troza['fields'] as $field)
                                <tr><th>{{ $field['label'] }}</th><td>{{ $field['value'] }}@if($field['unit']) {{ $field['unit'] }}@endif</td></tr>
                            @endforeach
                        </table>
                    @endif

                    @if($troza['volume'] !== null || $troza['recovery'] !== null || $troza['totalPieces'] !== null)
                        <table>
                            @if($troza['volume'] !== null)<tr><th>Volumen {{ $troza['estimated'] ? 'estimado' : 'calculado' }}</th><td>{{ number_format($troza['volume'], 6) }} m³</td></tr>@endif
                            @if($troza['recovery'] !== null)<tr><th>Aprovechamiento {{ $troza['estimated'] ? 'estimado' : '' }}</th><td>{{ number_format($troza['recovery'], 2) }}%</td></tr>@endif
                            @if($troza['totalPieces'] !== null)<tr><th>Piezas{{ $troza['estimated'] ? ' estimadas' : '' }}</th><td>{{ $troza['totalPieces'] }}</td></tr>@endif
                        </table>
                    @endif

                    @if($troza['recommendation'])
                        <p class="subheading">Producto recomendado: {{ $troza['recommendation'] }}</p>
                    @endif
                    @if(count($troza['products']))
                        <p class="subheading">Cantidades por producto</p>
                        <table>
                            @foreach($troza['products'] as $product)
                                <tr><th>{{ $product['label'] }}</th><td>{{ $product['quantity'] }}{{ $troza['estimated'] ? ' estimadas' : '' }}</td></tr>
                            @endforeach
                        </table>
                    @endif
                    @if(count($troza['variants']))
                        <p class="subheading">Dimensiones / variantes</p>
                        <table>
                            @foreach($troza['variants'] as $variant)
                                <tr><th>{{ $variant['name'] }}</th><td>{{ $variant['quantity'] }}{{ $troza['estimated'] ? ' estimadas' : '' }}</td></tr>
                            @endforeach
                        </table>
                    @endif
                    </div>
                    <div class="troza-pattern">
                    <p class="subheading">Patrón de corte</p>
                    @if($troza['patternImage'])
                        <img class="pattern-image" src="{{ $troza['patternImage'] }}" alt="Patrón de corte de troza {{ $troza['number'] }}">
                    @else
                        <p class="muted">Patrón de corte no disponible.</p>
                    @endif
                    </div>
                    </div>
                </div>
            </article>
        @empty
            <p class="muted">No hay resultados por troza disponibles en este análisis.</p>
        @endforelse
    </section>

    <section class="section">
        <h2 class="section-title">OBSERVACIONES</h2>
        @if($observations)
            <p>{{ $observations }}</p>
        @endif
        @if($physicalCalibrationValid)
            <p>{{ $calibrationMethod ? 'Método de calibración utilizado: '.$calibrationMethod.'.' : 'Medición con calibración física.' }}</p>
        @else
            <p class="warning">{{ $visualDisclaimer }}</p>
        @endif
    </section>

    <footer class="footer"><span class="footer-brand">SAWOPT-AI</span> | Reporte generado automáticamente</footer>
</body>
</html>
