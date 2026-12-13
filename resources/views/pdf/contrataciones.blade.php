<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Contrataciones</title>
<style>
    @page { margin: 28px 30px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1e293b; }
    h1 { font-size: 16px; margin: 0; color: #4338ca; }
    .sub { color: #64748b; margin: 2px 0 10px; }
    .kpis { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 10px; }
    .kpis td { background: #eef2ff; padding: 6px 8px; border-radius: 4px; }
    .kpis b { display: block; font-size: 12px; }
    table.t { width: 100%; border-collapse: collapse; }
    table.t th { background: #4338ca; color: #fff; text-align: left; padding: 4px; font-size: 8px; }
    table.t td { padding: 3px 4px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
    .r { text-align: right; }
    .nota { margin-top: 8px; color: #64748b; }
    .pie { position: fixed; bottom: -14px; left: 0; right: 0; text-align: right; color: #94a3b8; font-size: 8px; }
</style>
</head>
<body>
    <h1>MusiConecta · Reporte de contrataciones</h1>
    <p class="sub">Generado el {{ now()->format('d/m/Y H:i') }}. {{ $descripcion }}</p>

    <table class="kpis"><tr>
        <td>Contrataciones<b>{{ number_format($resumen['cantidad'], 0, ',', '.') }}</b></td>
        <td>Monto total<b>{{ dinero($resumen['monto']) }}</b></td>
        <td>Comisión plataforma<b>{{ dinero($resumen['comision']) }}</b></td>
        <td>Neto para músicos<b>{{ dinero($resumen['neto']) }}</b></td>
        <td>Por estado<b style="font-size:9px">{{ $resumen['por_estado']->map(fn ($n, $e) => "$e: $n")->join(' · ') ?: '—' }}</b></td>
    </tr></table>

    <table class="t">
        <thead><tr><th>#</th><th>Fecha</th><th>Cliente</th><th>Músico / banda</th><th>Servicio</th><th>Evento</th><th>Ciudad</th><th>Estado</th><th class="r">Horas</th><th class="r">Monto</th><th class="r">Comisión</th></tr></thead>
        <tbody>
        @forelse ($contrataciones as $c)
            <tr>
                <td>{{ $c->id }}</td>
                <td>{{ $c->fecha_evento->format('d/m/Y') }} {{ $c->hora_inicio }}</td>
                <td>{{ $c->cliente->name }}</td>
                <td>{{ $c->servicio->proveedorNombre() }}</td>
                <td>{{ $c->servicio->nombre }}</td>
                <td>{{ $c->tipoEvento->nombre }}{{ $c->local ? ' · '.$c->local->nombre : '' }}</td>
                <td>{{ $c->ciudad->nombre }}</td>
                <td>{{ $c->estado->label() }}</td>
                <td class="r">{{ rtrim(rtrim(number_format((float) $c->horas, 1, ',', ''), '0'), ',') }}</td>
                <td class="r">{{ dinero($c->monto_total) }}</td>
                <td class="r">{{ dinero($c->comision) }}</td>
            </tr>
        @empty
            <tr><td colspan="11" style="text-align:center;padding:12px">No hay contrataciones con esos filtros.</td></tr>
        @endforelse
        </tbody>
    </table>

    @if ($resumen['cantidad'] > $contrataciones->count())
        <p class="nota">Se muestran las primeras {{ $contrataciones->count() }} de {{ $resumen['cantidad'] }} contrataciones (los totales sí incluyen todas). Para el listado completo usa la exportación a Excel.</p>
    @endif
    <div class="pie">MusiConecta</div>
</body>
</html>
