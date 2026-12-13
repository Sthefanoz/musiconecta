<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Reporte de {{ $musico->nombre_artistico }}</title>
<style>
    @page { margin: 32px 36px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; }
    h1 { font-size: 18px; margin: 0; color: #4338ca; }
    h2 { font-size: 12px; margin: 16px 0 6px; color: #4338ca; border-bottom: 1px solid #c7d2fe; padding-bottom: 3px; }
    .sub { color: #64748b; margin: 2px 0 12px; }
    .kpis { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px; }
    .kpis td { background: #eef2ff; padding: 7px 9px; border-radius: 4px; width: 25%; }
    .kpis b { display: block; font-size: 14px; margin-top: 2px; }
    table.t { width: 100%; border-collapse: collapse; }
    table.t th { background: #4338ca; color: #fff; text-align: left; padding: 4px 5px; font-size: 9px; }
    table.t td { padding: 3px 5px; border-bottom: 1px solid #e2e8f0; }
    table.t tr:nth-child(even) td { background: #f8fafc; }
    .r { text-align: right; }
    .dos { width: 100%; border-collapse: separate; border-spacing: 10px 0; margin: 0 -10px; }
    .dos > tbody > tr > td { width: 50%; vertical-align: top; }
    ol { padding-left: 16px; margin: 0; }
    li { margin-bottom: 6px; line-height: 1.4; }
    li .tit { font-weight: bold; color: #334155; }
    .pie { position: fixed; bottom: -16px; left: 0; right: 0; text-align: right; color: #94a3b8; font-size: 8px; }
</style>
</head>
<body>
@php
    $totalRango = $mesServicio['totalesMes']->sum();
    $nRango = $mesServicio['porServicio']->sum('cantidad');
@endphp
    <h1>{{ $musico->nombre_artistico }} · Reporte de ingresos y comparativas</h1>
    <p class="sub">{{ $musico->generoPrincipal->nombre }} · {{ $musico->ciudad->nombre }} · del {{ $desde->format('d/m/Y') }} al {{ $hasta->format('d/m/Y') }} · generado el {{ now()->format('d/m/Y H:i') }}</p>

    <table class="kpis"><tr>
        <td>Ingreso neto del período<b>{{ dinero($totalRango) }}</b></td>
        <td>Contrataciones realizadas<b>{{ $nRango }}</b></td>
        <td>Promedio por contratación<b>{{ $nRango ? dinero($totalRango / $nRango) : '—' }}</b></td>
        <td>Calificación<b>{{ $kpi['calificacion'] ? number_format($kpi['calificacion'], 1, ',', '.').' ★' : '—' }}</b> <span style="color:#64748b">{{ $kpi['resenas'] }} reseñas</span></td>
    </tr></table>

    <table class="dos"><tr>
        <td>
            <h2>Ingresos por mes</h2>
            <table class="t">
                <thead><tr><th>Mes</th><th class="r">Ingreso neto</th></tr></thead>
                <tbody>
                @foreach ($mesServicio['totalesMes'] as $mes => $v)
                    <tr><td>{{ mes_corto($mes) }}</td><td class="r">{{ dinero($v) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </td>
        <td>
            <h2>Ingresos por día de la semana</h2>
            <table class="t">
                <thead><tr><th>Día</th><th class="r">Contr.</th><th class="r">Ingreso</th><th class="r">Part.</th><th class="r">Mercado</th></tr></thead>
                <tbody>
                @foreach ($dias['dias'] as $d)
                    <tr><td>{{ $d['dia'] }}</td><td class="r">{{ $d['cantidad'] }}</td><td class="r">{{ dinero($d['ingreso']) }}</td><td class="r">{{ pct($d['participacion'], 0) }}</td><td class="r">{{ pct($d['mercado'], 0) }}</td></tr>
                @endforeach
                </tbody>
            </table>

            <h2>Ingresos por tipo de evento</h2>
            <table class="t">
                <thead><tr><th>Tipo</th><th class="r">Contr.</th><th class="r">Ingreso</th><th class="r">Promedio</th></tr></thead>
                <tbody>
                @forelse ($eventos['tipos'] as $t)
                    <tr><td>{{ $t['tipo'] }}</td><td class="r">{{ $t['cantidad'] }}</td><td class="r">{{ dinero($t['ingreso']) }}</td><td class="r">{{ dinero($t['promedio']) }}</td></tr>
                @empty
                    <tr><td colspan="4">Sin datos.</td></tr>
                @endforelse
                </tbody>
            </table>
        </td>
    </tr></table>

    <h2>Ingresos por servicio</h2>
    <table class="t">
        <thead><tr><th>Servicio</th><th class="r">Contrataciones</th><th class="r">Ingreso</th><th class="r">Promedio</th><th class="r">Participación</th></tr></thead>
        <tbody>
        @forelse ($mesServicio['porServicio'] as $s)
            <tr><td>{{ $s['servicio'] }}</td><td class="r">{{ $s['cantidad'] }}</td><td class="r">{{ dinero($s['ingreso']) }}</td><td class="r">{{ dinero($s['promedio']) }}</td><td class="r">{{ pct($s['participacion'], 0) }}</td></tr>
        @empty
            <tr><td colspan="5">Sin datos.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>Conclusiones de cada comparativa</h2>
    <ol>
        @foreach ($conclusiones as $titulo => $texto)
            <li><span class="tit">{{ $titulo }}:</span> {!! $texto !!}</li>
        @endforeach
    </ol>

    <div class="pie">MusiConecta · reporte del músico</div>
</body>
</html>
