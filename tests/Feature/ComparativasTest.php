<?php

namespace Tests\Feature;

use App\Enums\EstadoContratacion as Estado;
use App\Models\Ciudad;
use App\Models\Contratacion;
use App\Models\Genero;
use App\Models\Local;
use App\Models\Musico;
use App\Models\Servicio;
use App\Models\TipoEvento;
use App\Models\TipoServicio;
use App\Models\User;
use App\Services\ContratacionService;
use App\Services\ReporteLocalesService;
use App\Services\ReporteMusicoService;
use Database\Seeders\CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Comparativas: precio vs. mercado, temporada, tasa de aceptación y mejor día/horario. */
class ComparativasTest extends TestCase
{
    use RefreshDatabase;

    private Ciudad $quito;

    private User $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogoSeeder::class);
        $this->quito = Ciudad::where('nombre', 'Quito')->first();
        $this->cliente = User::create(['name' => 'Cliente', 'email' => 'cli@t.test', 'password' => 'password', 'rol' => 'cliente']);
    }

    private function musico(string $nombre, string $genero = 'Música andina'): Musico
    {
        $u = User::create(['name' => $nombre, 'email' => str($nombre)->slug().'@t.test', 'password' => 'password', 'rol' => 'musico']);

        return Musico::create([
            'user_id' => $u->id, 'ciudad_id' => $this->quito->id, 'cedula' => (string) (1700000000 + crc32($nombre) % 999999),
            'genero_principal_id' => Genero::where('nombre', $genero)->value('id'), 'nombre_artistico' => $nombre,
        ]);
    }

    private function serenata(Musico $m, float $precio): Servicio
    {
        return Servicio::create(['musico_id' => $m->id, 'tipo_servicio_id' => TipoServicio::where('nombre', 'Serenata')->value('id'),
            'nombre' => 'Serenata', 'precio_base' => $precio, 'duracion_horas' => 1]);
    }

    private function contratacion(Servicio $s, string $fecha, array $extra = []): Contratacion
    {
        $k = Contratacion::forceCreate(array_merge([
            'cliente_id' => $this->cliente->id, 'servicio_id' => $s->id, 'tipo_evento_id' => TipoEvento::where('nombre', 'Cumpleaños')->value('id'),
            'ciudad_id' => $this->quito->id, 'fecha_evento' => $fecha, 'hora_inicio' => '20:00', 'horas' => 1, 'direccion' => 'X',
            'monto_total' => $s->precio_base, 'comision' => $s->precio_base * 0.05, 'estado' => Estado::Realizada,
        ], $extra));
        if ($k->estado === Estado::Realizada) {
            app(ContratacionService::class)->repartir($k);
        }

        return $k;
    }

    private function reporte(Musico $m): ReporteMusicoService
    {
        return app(ReporteMusicoService::class)->para($m->load('ciudad', 'generoPrincipal'), Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
    }

    public function test_precio_vs_mercado(): void
    {
        $yo = $this->musico('Yo');
        $mio = $this->serenata($yo, 80);
        $a = $this->serenata($this->musico('A'), 100);
        $b = $this->serenata($this->musico('B'), 120);
        $this->serenata($this->musico('Salsero', 'Salsa'), 300);   // otro género: no es mercado
        foreach (['2026-03-01', '2026-04-01', '2026-05-01'] as $f) {
            $this->contratacion($mio, $f);
        }
        $this->contratacion($a, '2026-03-02');
        $this->contratacion($b, '2026-03-03');

        $item = $this->reporte($yo)->precioMercado()['items']->first();

        $this->assertSame(2, $item['competidores']);
        $this->assertEquals(110, $item['promedio']);
        $this->assertEqualsWithDelta(-27.27, $item['diferencia'], 0.01);   // (80 − 110) / 110
        $this->assertEquals(0, $item['posicion']);                         // nadie es más barato
        $this->assertSame(3, $item['demanda']);
        $this->assertEquals(1, $item['demanda_mercado']);
        $this->assertSame('subir', $item['recomendacion']['clave']);
    }

    public function test_reglas_de_recomendacion_de_precio(): void
    {
        $this->assertSame('subir', ReporteMusicoService::recomendacionPrecio(-20, 5, 3)['clave']);
        $this->assertSame('revisar', ReporteMusicoService::recomendacionPrecio(-20, 1, 3)['clave']);
        $this->assertSame('bajar', ReporteMusicoService::recomendacionPrecio(25, 1, 3)['clave']);
        $this->assertSame('justificado', ReporteMusicoService::recomendacionPrecio(25, 4, 3)['clave']);
        $this->assertSame('competitivo', ReporteMusicoService::recomendacionPrecio(5, 1, 3)['clave']);
        $this->assertSame('sin_mercado', ReporteMusicoService::recomendacionPrecio(null, 1, null)['clave']);
    }

    public function test_temporada_indice_estacional(): void
    {
        $yo = $this->musico('Yo');
        $s = $this->serenata($yo, 80);
        // 12 contrataciones en el año: 6 en junio → índice de junio = 6 / (12/12) = 6
        foreach (range(1, 6) as $d) {
            $this->contratacion($s, '2026-06-'.str_pad($d, 2, '0', STR_PAD_LEFT));
        }
        foreach (['01', '02', '03', '04', '05', '07'] as $mes) {
            $this->contratacion($s, "2026-$mes-10");
        }

        $t = $this->reporte($yo)->temporada();

        $junio = array_search('2026-06', $t['meses']);
        $this->assertEquals(6, $t['mercadoTotal']['indice'][$junio]);
        $this->assertEquals(0, $t['mercadoTotal']['indice'][array_search('2026-12', $t['meses'])]);
        $this->assertEquals(6, $t['mio']['indice'][$junio]);
        $this->assertSame('Cumpleaños', $t['tipos']->first()['tipo']);
        $this->assertStringContainsString('Jun. 2026', $t['conclusion']);
    }

    public function test_tasa_de_aceptacion_y_tiempo_de_respuesta(): void
    {
        $yo = $this->musico('Yo');
        $s = $this->serenata($yo, 80);
        $pedida = Carbon::parse('2026-03-01 10:00');
        $this->contratacion($s, '2026-04-01', ['created_at' => $pedida, 'respondida_en' => $pedida->copy()->addHours(2)]);
        $this->contratacion($s, '2026-04-02', ['created_at' => $pedida, 'respondida_en' => $pedida->copy()->addHours(4)]);
        $this->contratacion($s, '2026-04-03', ['created_at' => $pedida, 'respondida_en' => $pedida->copy()->addHours(30), 'estado' => Estado::Rechazada]);
        $this->contratacion($s, '2026-04-04', ['created_at' => $pedida, 'estado' => Estado::Cancelada]);

        $t = $this->reporte($yo)->tasaAceptacion();

        $this->assertSame(4, $t['yo']['n']);
        $this->assertEquals(50, $t['yo']['realizadas']);
        $this->assertEquals(25, $t['yo']['rechazadas']);
        $this->assertEquals(25, $t['yo']['canceladas']);
        $this->assertEquals(12, $t['yo']['horas_respuesta']);          // (2 + 4 + 30) / 3
        $this->assertEqualsWithDelta(200 / 3, $t['yo']['en_24h'], 0.01);

        // Al responder una solicitud real se guarda cuándo se respondió.
        Carbon::setTestNow('2026-11-02 12:00:00');
        $k = app(ContratacionService::class)->solicitar($this->cliente, $s, [
            'tipo_evento_id' => TipoEvento::first()->id, 'ciudad_id' => $this->quito->id, 'fecha_evento' => '2026-12-10',
            'hora_inicio' => '19:00', 'horas' => 1, 'direccion' => 'X',
        ]);
        Carbon::setTestNow('2026-11-02 15:30:00');
        app(ContratacionService::class)->responder($k, false);
        $this->assertEquals('2026-11-02 15:30:00', $k->fresh()->respondida_en->toDateTimeString());
        Carbon::setTestNow();
    }

    public function test_clientes_que_repiten(): void
    {
        $yo = $this->musico('Yo');
        $s = $this->serenata($yo, 100);   // parte de Yo por tocada: 95
        $otro = User::create(['name' => 'Otro Cliente', 'email' => 'otro@t.test', 'password' => 'password', 'rol' => 'cliente']);
        foreach (['2026-02-01', '2026-03-01', '2026-04-01'] as $f) {
            $this->contratacion($s, $f);                                   // el cliente principal repite 3 veces
        }
        $this->contratacion($s, '2026-05-01', ['cliente_id' => $otro->id]);  // otro cliente, una vez

        $c = $this->reporte($yo)->clientesRecurrentes();

        $this->assertSame(2, $c['yo']['clientes']);
        $this->assertEquals(50, $c['yo']['tasa']);                        // 1 de 2 repite
        $this->assertEquals(2, $c['yo']['por_cliente']);                  // 4 contrataciones / 2 clientes
        $this->assertEquals(190, $c['yo']['ingreso_cliente']);            // 380 / 2
        $this->assertEquals(75, $c['yo']['ingreso_fieles']);              // 285 de 380
        $this->assertSame('Cliente', $c['top']->first()['nombre']);
        $this->assertSame(['1 vez' => 1, '2 veces' => 0, '3 veces' => 1, '4 o más' => 0], $c['distribucion']);
    }

    public function test_reputacion(): void
    {
        $yo = $this->musico('Yo');
        $s = $this->serenata($yo, 100);
        $peña = Local::create(['ciudad_id' => $this->quito->id, 'nombre' => 'Peña', 'tipo' => 'Peña', 'direccion' => 'X', 'capacidad' => 100]);
        $boda = TipoEvento::where('nombre', 'Boda')->value('id');
        $this->contratacion($s, '2026-03-01', ['tipo_evento_id' => $boda, 'local_id' => $peña->id, 'asistentes' => 95])->resena()->create(['puntuacion' => 5]);
        $this->contratacion($s, '2026-03-08', ['tipo_evento_id' => $boda, 'local_id' => $peña->id, 'asistentes' => 85])->resena()->create(['puntuacion' => 5]);
        $this->contratacion($s, '2026-03-15', ['local_id' => $peña->id, 'asistentes' => 50])->resena()->create(['puntuacion' => 3]);

        $r = $this->reporte($yo)->reputacion();

        $this->assertEqualsWithDelta(13 / 3, $r['yo']['promedio'], 0.001);
        $this->assertEqualsWithDelta(200 / 3, $r['yo']['cinco'], 0.01);
        $this->assertEquals(90, $r['yo']['ocupacion_cinco']);
        $this->assertEquals(50, $r['yo']['ocupacion_menos']);
        $this->assertSame('Boda', $r['por_evento']->first()['nombre']);
        $this->assertEquals(5, $r['por_evento']->first()['promedio']);
        $this->assertSame(2, $r['distribucion'][5]);
        $this->assertStringContainsString('un público más grande se traduce en mejores reseñas', $r['conclusion']);
    }

    public function test_proyeccion_de_ingresos(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $yo = $this->musico('Yo');
        $s = $this->serenata($yo, 100);   // parte de Yo por tocada: 95
        // Historial de los últimos 12 meses: 12 tocadas, 3 de ellas en diciembre del año pasado.
        foreach (['2025-12-05', '2025-12-12', '2025-12-19', '2026-01-10', '2026-02-10', '2026-03-10', '2026-04-10', '2026-05-10', '2026-06-10',
            '2026-07-10', '2026-08-10', '2026-09-10'] as $f) {
            $this->contratacion($s, $f);
        }
        // Futuro: una confirmada en diciembre.
        $this->contratacion($s, '2026-12-20', ['estado' => Estado::Confirmada]);

        $p = $this->reporte($yo)->proyeccion();
        $dic = $p['meses']->first();

        $this->assertEquals(95, $p['promedio_mensual']);               // 12 × 95 / 12
        $this->assertSame('2026-12', $dic['mes']);
        $this->assertEquals(95, $dic['confirmado']);
        $this->assertEquals(3, $dic['indice']);                         // diciembre pasado: 285 / 95
        $this->assertEquals(285, $dic['estimado']);
        $this->assertEquals(190, $dic['por_llenar']);
        $this->assertSame(2, $dic['tocadas_faltan']);
        Carbon::setTestNow();
    }

    public function test_registrar_interes_cuando_el_musico_esta_ocupado(): void
    {
        Carbon::setTestNow('2026-11-02 12:00:00');
        $yo = $this->musico('Yo');
        $s = $this->serenata($yo, 80);
        $yo->bloqueos()->create(['inicio' => '2026-12-12 00:00:00', 'fin' => '2026-12-12 23:59:59', 'motivo' => 'Viaje']);
        $datos = ['tipo_evento_id' => TipoEvento::first()->id, 'fecha_evento' => '2026-12-12', 'hora_inicio' => '20:00', 'horas' => 1];

        $this->actingAs($this->cliente)->post("/servicios/{$s->id}/interes", $datos)->assertRedirect('/');
        $this->post("/servicios/{$s->id}/interes", $datos);   // no se duplica

        $this->assertDatabaseCount('solicitudes_perdidas', 1);
        $p = \App\Models\SolicitudPerdida::first();
        $this->assertSame('bloqueo', $p->motivo);
        $this->assertEquals(80, $p->monto_estimado);

        // Si en realidad está libre, no se registra nada.
        $this->post("/servicios/{$s->id}/interes", ['fecha_evento' => '2026-12-13'] + $datos)->assertSessionHas('ok');
        $this->assertDatabaseCount('solicitudes_perdidas', 1);
        Carbon::setTestNow();
    }

    public function test_solicitud_rechazada_por_agenda_queda_como_demanda_perdida(): void
    {
        Carbon::setTestNow('2026-11-02 12:00:00');
        $yo = $this->musico('Yo');
        $s = $this->serenata($yo, 80);
        $svc = app(ContratacionService::class);
        $datos = ['tipo_evento_id' => TipoEvento::first()->id, 'ciudad_id' => $this->quito->id, 'fecha_evento' => '2026-12-12', 'hora_inicio' => '20:00', 'horas' => 1, 'direccion' => 'X'];
        $primera = $svc->solicitar($this->cliente, $s, $datos);
        $svc->responder($primera, true);   // ocupa la agenda

        $otro = User::create(['name' => 'Otro', 'email' => 'otro@t.test', 'password' => 'password', 'rol' => 'cliente']);
        try {
            $svc->solicitar($otro, $s, $datos);
            $this->fail('Debía rechazarse por agenda ocupada');
        } catch (\App\Exceptions\ReglaNegocioException) {
        }

        $p = \App\Models\SolicitudPerdida::first();
        $this->assertSame('contratacion', $p->motivo);
        $this->assertSame($primera->id, $p->ocupado_por_contratacion_id);
        $this->assertSame($otro->id, $p->cliente_id);
        Carbon::setTestNow();
    }

    public function test_demanda_no_atendida_y_precio_dinamico(): void
    {
        $yo = $this->musico('Yo');
        $s = $this->serenata($yo, 100);   // su parte neta por tocada: 95
        $boda = Servicio::create(['musico_id' => $yo->id, 'tipo_servicio_id' => TipoServicio::where('nombre', 'Ceremonia de boda')->value('id'),
            'nombre' => 'Boda', 'precio_base' => 300, 'duracion_horas' => 2]);
        $sabados = ['2026-03-07', '2026-03-14', '2026-03-21', '2026-03-28', '2026-04-04', '2026-04-11', '2026-04-18', '2026-04-25'];
        $ocupantes = [];
        foreach ($sabados as $f) {
            $ocupantes[] = $this->contratacion($s, $f);
        }
        $this->contratacion($s, '2026-03-10');   // un martes
        // 4 pedidos perdidos en sábados: 3 de serenata y 1 de boda (mejor pagada que la serenata que tenía).
        foreach ([[0, $s, 100], [1, $s, 100], [2, $s, 100], [3, $boda, 300]] as [$i, $serv, $monto]) {
            \App\Models\SolicitudPerdida::create(['servicio_id' => $serv->id, 'fecha_evento' => $sabados[$i], 'hora_inicio' => '20:00', 'horas' => 1,
                'monto_estimado' => $monto, 'motivo' => 'contratacion', 'ocupado_por_contratacion_id' => $ocupantes[$i]->id]);
        }

        $d = $this->reporte($yo)->demandaNoAtendida();
        $sab = $d['dias']->firstWhere('iso', 6);

        $this->assertSame(4, $d['resumen']['n']);
        $this->assertEquals(3 * 95 + 285, $d['resumen']['perdido']);         // 95 % de cada monto
        $this->assertSame(8, $sab['realizadas']);
        $this->assertSame(4, $sab['perdidas']);
        $this->assertEqualsWithDelta(100 / 3, $sab['saturacion'], 0.01);       // 4 / (8 + 4)
        $this->assertEquals(1.2, $sab['multiplicador']);                        // 1 + 0,333 × 0,6
        $this->assertEquals(0.9, $d['dias']->firstWhere('iso', 1)['multiplicador']);  // lunes sin tocadas: promoción
        $this->assertEquals(1.0, $d['dias']->firstWhere('iso', 2)['multiplicador']);  // martes: 1 tocada ≥ la mitad del promedio (9/7/2)
        $this->assertSame(1, $d['resumen']['mejores']);                         // la boda (285) > la serenata que tenía (95)
        $this->assertEquals(190, $d['resumen']['diferencia_mejores']);
        $this->assertSame('Sábado', $d['dia_alto']['dia']);
        $this->assertEquals(120, $d['precios']->firstWhere('servicio', 'Serenata')['alto']);
        $this->assertStringContainsString('sábado', $d['conclusion']);
    }

    public function test_que_formacion_rinde_mas(): void
    {
        $yo = $this->musico('Yo');
        $compa = $this->musico('Compa');
        $solo = $this->serenata($yo, 100);   // solista: 95/h neto
        $duo = \App\Models\Banda::create(['lider_id' => $yo->id, 'genero_id' => $yo->genero_principal_id, 'ciudad_id' => $this->quito->id, 'nombre' => 'Dúo']);
        $duo->integrantes()->attach([$yo->id => ['instrumento' => 'Voz', 'porcentaje_pago' => 50], $compa->id => ['instrumento' => 'Guitarra', 'porcentaje_pago' => 50]]);
        $sDuo = Servicio::create(['banda_id' => $duo->id, 'tipo_servicio_id' => TipoServicio::where('nombre', 'Serenata')->value('id'),
            'nombre' => 'Serenata a dúo', 'precio_base' => 300, 'duracion_horas' => 1]);   // dúo: 285/h, 142,5 por integrante
        foreach (['2026-03-01', '2026-03-02', '2026-03-03'] as $f) {
            $this->contratacion($solo, $f);
            $this->contratacion($sDuo, $f);
        }

        $r = $this->reporte($yo)->formaciones();
        $solista = $r['por_formacion']->firstWhere('formacion', 1);
        $dos = $r['por_formacion']->firstWhere('formacion', 2);

        $this->assertSame(6, $r['total']);
        $this->assertEquals(95, $solista['por_integrante_hora']);
        $this->assertEquals(285, $dos['precio_hora']);
        $this->assertEquals(142.5, $dos['por_integrante_hora']);
        $this->assertSame(2, $r['mejor_por_evento']['Cumpleaños']['formacion']);   // el dúo le deja más a cada uno
        // Modelo: ln(285) − ln(95) = ln 3 → el precio del conjunto se triplica con un integrante más.
        $this->assertEqualsWithDelta(log(3), $r['modelo']['b'], 0.0001);
        $this->assertEqualsWithDelta(200, $r['modelo']['aumento_por_integrante'], 0.01);
        $this->assertEqualsWithDelta(1.0, $r['modelo']['r2'], 0.0001);
        $this->assertEqualsWithDelta(142.5, $r['modelo']['prediccion'][2]['por_integrante_hora'], 0.01);
        // Sus formaciones: con el dúo recibe 142,5/h; como solista, 95/h.
        $this->assertSame('Dúo', $r['mias']->first()['nombre']);
        $this->assertEquals(142.5, $r['mias']->first()['tu_hora']);
        $this->assertStringContainsString('con Dúo', $r['conclusion']);
    }

    public function test_mejor_dia_y_horario(): void
    {
        $yo = $this->musico('Yo');
        $s = $this->serenata($yo, 80);
        $peña = Local::create(['ciudad_id' => $this->quito->id, 'nombre' => 'Peña', 'tipo' => 'Peña', 'direccion' => 'X', 'capacidad' => 100]);
        // Sábados 21:00 llenos (90 %), lunes 12:00 flojos (40 %): 3 de cada uno.
        foreach (['2026-10-03', '2026-10-10', '2026-10-17'] as $sab) {
            $this->contratacion($s, $sab, ['hora_inicio' => '21:00', 'local_id' => $peña->id, 'asistentes' => 90]);
        }
        foreach (['2026-10-05', '2026-10-12', '2026-10-19'] as $lun) {
            $this->contratacion($s, $lun, ['hora_inicio' => '12:00', 'local_id' => $peña->id, 'asistentes' => 40]);
        }

        $h = app(ReporteLocalesService::class)->comparar($this->quito, Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31'), [], $yo->load('generoPrincipal'))['horarios'];

        $this->assertSame(6, $h['total']);
        $this->assertEquals(90, $h['grid'][6]['tarde_noche']['ocupacion']);   // sábado, desde las 21 h
        $this->assertTrue($h['grid'][6]['tarde_noche']['confiable']);
        $this->assertEquals(40, $h['grid'][1]['mediodia']['ocupacion']);      // lunes, mediodía
        $this->assertNull($h['grid'][3]['noche']['ocupacion']);               // sin datos
        $this->assertSame('Sábado', $h['mejores']->first()['dia']);
        $this->assertStringContainsString('sábado desde las 21 h', $h['conclusion']);
        $this->assertSame('mediodia', ReporteLocalesService::franja('15:59'));
        $this->assertSame('tarde_noche', ReporteLocalesService::franja('21:00'));
    }

    public function test_ingresos_por_dia_de_la_semana(): void
    {
        $yo = $this->musico('Yo');
        $par = $this->musico('Par');                       // mismo género y ciudad → es su mercado
        $otro = $this->musico('Otro', 'Salsa');            // otro género → no cuenta
        $s = $this->serenata($yo, 100);                    // neto 95 por contratación

        $this->contratacion($s, '2026-10-03');             // sábado
        $this->contratacion($s, '2026-10-10');             // sábado
        $this->contratacion($s, '2026-10-06');             // martes
        $this->contratacion($this->serenata($par, 100), '2026-10-07');   // miércoles
        $this->contratacion($this->serenata($par, 100), '2026-10-14');   // miércoles
        $this->contratacion($this->serenata($otro, 100), '2026-10-05');  // lunes (otro género)

        $r = $this->reporte($yo)->ingresosPorDiaSemana();
        $dias = $r['dias']->keyBy('dia');

        $this->assertCount(7, $r['dias']);
        $this->assertEqualsWithDelta(285, $r['total'], 0.01);
        $this->assertSame(2, $dias['Sábado']['cantidad']);
        $this->assertEqualsWithDelta(190, $dias['Sábado']['ingreso'], 0.01);
        $this->assertEqualsWithDelta(95, $dias['Sábado']['promedio'], 0.01);
        $this->assertEqualsWithDelta(95, $dias['Sábado']['por_hora'], 0.01);
        $this->assertEqualsWithDelta(200 / 3, $dias['Sábado']['participacion'], 0.01);
        $this->assertSame(0, $dias['Lunes']['cantidad']);
        $this->assertEqualsWithDelta(100, $dias['Miércoles']['mercado'], 0.01);  // el par trabaja solo miércoles
        $this->assertEqualsWithDelta(0, $dias['Lunes']['mercado'], 0.01);        // el de salsa no cuenta
        $this->assertTrue($dias['Viernes']['fin_de_semana']);
        $this->assertFalse($dias['Jueves']['fin_de_semana']);
        $this->assertStringContainsString('<b>sábado</b>', $r['conclusion']);
        $this->assertStringContainsString('<b>miércoles</b>', $r['conclusion']);   // oportunidad
    }
}
