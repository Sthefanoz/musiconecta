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
use App\Services\ReporteMusicoService;
use Database\Seeders\CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Locales: CRUD del admin, dropdown Ciudad → Local y comparativa "Dónde tocar". */
class LocalesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Ciudad $quito;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogoSeeder::class);
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@t.test', 'password' => 'password', 'rol' => 'admin']);
        $this->quito = Ciudad::where('nombre', 'Quito')->first();
    }

    private function local(string $nombre, ?Ciudad $ciudad = null, string $tipo = 'Bar'): Local
    {
        return Local::create(['ciudad_id' => ($ciudad ?? $this->quito)->id, 'nombre' => $nombre, 'tipo' => $tipo, 'direccion' => 'Calle 1']);
    }

    private function musico(string $nombre, string $genero): Musico
    {
        $u = User::create(['name' => $nombre, 'email' => str($nombre)->slug().'@t.test', 'password' => 'password', 'rol' => 'musico']);

        return Musico::create([
            'user_id' => $u->id, 'ciudad_id' => $this->quito->id, 'cedula' => (string) (1700000000 + crc32($nombre) % 999999),
            'genero_principal_id' => Genero::where('nombre', $genero)->value('id'), 'nombre_artistico' => $nombre,
        ]);
    }

    public function test_admin_crea_local_con_provincia_y_ciudad(): void
    {
        $this->actingAs($this->admin)->post('/admin/locales', [
            'nombre' => 'Peña El Chagra', 'tipo' => 'Peña', 'direccion' => 'Guápulo', 'capacidad' => 90, 'activo' => 1,
            'dueno_nombre' => 'Rocío Benalcázar', 'dueno_telefono' => '0991234567', 'dueno_email' => 'rocio@pena.test',
            'provincia_id' => $this->quito->provincia_id, 'ciudad_id' => $this->quito->id,
        ])->assertRedirect('/admin/locales')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('locales', ['nombre' => 'Peña El Chagra', 'ciudad_id' => $this->quito->id, 'activo' => true, 'dueno_nombre' => 'Rocío Benalcázar']);
        $this->get('/admin/locales')->assertOk()->assertSee('Peña El Chagra');
        $this->get('/admin/locales/crear')->assertOk()->assertSee('data-provincia', false);
    }

    public function test_local_valida_tipo_ciudad_y_nombre_repetido(): void
    {
        $this->local('Bar Uno');
        $cuenca = Ciudad::where('nombre', 'Cuenca')->first();

        $this->actingAs($this->admin)->post('/admin/locales', [
            'nombre' => 'Bar Uno', 'tipo' => 'Nave espacial', 'direccion' => 'X',
            'provincia_id' => $cuenca->provincia_id, 'ciudad_id' => $this->quito->id,   // Quito no es de Azuay
            'dueno_nombre' => 'X', 'dueno_telefono' => '12345', 'dueno_email' => 'no-es-correo',
        ])->assertSessionHasErrors(['tipo', 'ciudad_id', 'capacidad', 'dueno_telefono', 'dueno_email']);

        $this->post('/admin/locales', [
            'nombre' => 'Bar Uno', 'tipo' => 'Bar', 'direccion' => 'X',
            'provincia_id' => $this->quito->provincia_id, 'ciudad_id' => $this->quito->id,
        ])->assertSessionHasErrors('nombre');

        $this->assertDatabaseCount('locales', 1);
    }

    public function test_no_se_elimina_un_local_con_contrataciones(): void
    {
        $local = $this->local('Bar Uno');
        $m = $this->musico('Ana', 'Música andina');
        $s = Servicio::create(['musico_id' => $m->id, 'tipo_servicio_id' => TipoServicio::first()->id, 'nombre' => 'S', 'precio_base' => 100, 'duracion_horas' => 1]);
        Contratacion::create([
            'cliente_id' => $this->admin->id, 'servicio_id' => $s->id, 'tipo_evento_id' => TipoEvento::first()->id, 'ciudad_id' => $this->quito->id,
            'local_id' => $local->id, 'fecha_evento' => '2026-10-10', 'hora_inicio' => '20:00', 'horas' => 1, 'direccion' => 'X',
            'monto_total' => 100, 'comision' => 5, 'estado' => Estado::Realizada,
        ]);

        $this->actingAs($this->admin)->delete("/admin/locales/{$local->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('locales', ['id' => $local->id]);

        $vacio = $this->local('Bar Dos');
        $this->delete("/admin/locales/{$vacio->id}")->assertSessionHas('ok');
        $this->assertDatabaseMissing('locales', ['id' => $vacio->id]);
    }

    public function test_endpoint_devuelve_solo_locales_activos_de_la_ciudad(): void
    {
        $this->local('Bar Quito');
        Local::create(['ciudad_id' => $this->quito->id, 'nombre' => 'Cerrado', 'tipo' => 'Bar', 'direccion' => 'X', 'activo' => false]);
        $this->local('Bar Cuenca', Ciudad::where('nombre', 'Cuenca')->first());

        $nombres = array_column($this->getJson("/ubicacion/ciudades/{$this->quito->id}/locales")->assertOk()->json(), 'nombre');

        $this->assertSame(['Bar Quito'], $nombres);
    }

    public function test_solicitud_rechaza_un_local_de_otra_ciudad(): void
    {
        Carbon::setTestNow('2026-11-02 12:00:00');
        $m = $this->musico('Ana', 'Música andina');
        $s = Servicio::create(['musico_id' => $m->id, 'tipo_servicio_id' => TipoServicio::first()->id, 'nombre' => 'S', 'precio_base' => 100, 'duracion_horas' => 1]);
        $enCuenca = $this->local('Bar Cuenca', Ciudad::where('nombre', 'Cuenca')->first());
        $enQuito = $this->local('Bar Quito');
        $cliente = User::create(['name' => 'C', 'email' => 'c@t.test', 'password' => 'password', 'rol' => 'cliente']);
        $datos = [
            'tipo_evento_id' => TipoEvento::first()->id, 'provincia_id' => $this->quito->provincia_id, 'ciudad_id' => $this->quito->id,
            'fecha_evento' => '2026-12-01', 'hora_inicio' => '20:00', 'horas' => 1, 'direccion' => 'Calle 1',
        ];

        $this->actingAs($cliente)->post("/servicios/{$s->id}/contratar", $datos + ['local_id' => $enCuenca->id])->assertSessionHasErrors('local_id');
        $this->post("/servicios/{$s->id}/contratar", $datos + ['local_id' => $enQuito->id])->assertSessionHasNoErrors();

        $this->assertSame($enQuito->id, Contratacion::first()->local_id);
        Carbon::setTestNow();
    }

    public function test_exito_de_tocadas_compara_asistencia_con_capacidad_por_genero(): void
    {
        $yo = $this->musico('Yo', 'Música andina');
        $otro = $this->musico('Otro', 'Música andina');
        $salsero = $this->musico('Salsero', 'Salsa');
        $peña = Local::create(['ciudad_id' => $this->quito->id, 'nombre' => 'Peña', 'tipo' => 'Peña', 'direccion' => 'X', 'capacidad' => 100]);
        $bar = Local::create(['ciudad_id' => $this->quito->id, 'nombre' => 'Bar', 'tipo' => 'Bar', 'direccion' => 'X', 'capacidad' => 200]);
        $svc = app(ContratacionService::class);
        $tipo = TipoServicio::first()->id;

        $crear = function (Musico $m, Local $l, string $fecha, int $asistentes) use ($tipo, $svc) {
            $s = Servicio::firstOrCreate(['musico_id' => $m->id], ['tipo_servicio_id' => $tipo, 'nombre' => 'S', 'precio_base' => 100, 'duracion_horas' => 1]);
            $k = Contratacion::create([
                'cliente_id' => $this->admin->id, 'servicio_id' => $s->id, 'tipo_evento_id' => TipoEvento::first()->id, 'ciudad_id' => $this->quito->id,
                'local_id' => $l->id, 'asistentes' => $asistentes, 'fecha_evento' => $fecha, 'hora_inicio' => '20:00', 'horas' => 1, 'direccion' => 'X',
                'monto_total' => 100, 'comision' => 5, 'estado' => Estado::Realizada,
            ]);
            $svc->repartir($k);
        };

        $crear($yo, $peña, '2026-09-10', 90);        // 90 %
        $crear($yo, $peña, '2026-10-10', 100);       // 100 % (lleno)
        $crear($otro, $peña, '2026-10-12', 50);      // 50 %
        $crear($salsero, $bar, '2026-10-20', 180);   // 90 %
        $crear($salsero, $bar, '2026-10-25', 160);   // 80 %

        $r = app(ReporteMusicoService::class)->para($yo, Carbon::parse('2026-09-01'), Carbon::parse('2026-10-31'))->exitoTocadas();

        $this->assertEquals(95, $r['yo']['ocupacion']);                  // (90 + 100) / 2
        $this->assertEquals(100, $r['yo']['llenos']);                    // las 2 tocadas tuvieron ocupación ≥ 90 %
        $this->assertEqualsWithDelta(200 / 3, $r['genero_resumen']['llenos'], 0.01); // su género: 90, 100 y 50 → 2 de 3 llenos
        $this->assertEqualsWithDelta(80, $r['genero_resumen']['ocupacion'], 0.01);   // (90 + 100 + 50) / 3
        $this->assertEqualsWithDelta(82, $r['general']['ocupacion'], 0.01);          // (90 + 100 + 50 + 90 + 80) / 5
        $this->assertSame('Salsa', $r['por_genero']->first()['genero']); // 85 % > 80 %
        $peñaFila = $r['por_local']->firstWhere('local', 'Peña');
        $this->assertSame(2, $peñaFila['mis_tocadas']);
        $this->assertEquals(95, $peñaFila['mi_ocupacion']);
        $this->assertStringContainsString('95 %', $r['conclusion']);
    }

    public function test_comparativa_entre_locales(): void
    {
        $yo = $this->musico('Yo', 'Música andina');
        $salsero = $this->musico('Salsero', 'Salsa');
        $peña = Local::create(['ciudad_id' => $this->quito->id, 'nombre' => 'Peña', 'tipo' => 'Peña', 'direccion' => 'X', 'capacidad' => 100]);
        $bar = Local::create(['ciudad_id' => $this->quito->id, 'nombre' => 'Bar', 'tipo' => 'Bar', 'direccion' => 'X', 'capacidad' => 200]);
        $vacio = Local::create(['ciudad_id' => $this->quito->id, 'nombre' => 'Vacío', 'tipo' => 'Bar', 'direccion' => 'X', 'capacidad' => 50]);
        $svc = app(ContratacionService::class);
        $tipo = TipoServicio::first()->id;

        $crear = function (Musico $m, Local $l, string $fecha, float $monto, int $asistentes) use ($tipo, $svc) {
            $s = Servicio::firstOrCreate(['musico_id' => $m->id], ['tipo_servicio_id' => $tipo, 'nombre' => 'S', 'precio_base' => 100, 'duracion_horas' => 1]);
            $k = Contratacion::create([
                'cliente_id' => $this->admin->id, 'servicio_id' => $s->id, 'tipo_evento_id' => TipoEvento::first()->id, 'ciudad_id' => $this->quito->id,
                'local_id' => $l->id, 'asistentes' => $asistentes, 'fecha_evento' => $fecha, 'hora_inicio' => '20:00', 'horas' => 1, 'direccion' => 'X',
                'monto_total' => $monto, 'comision' => $monto * 0.05, 'estado' => Estado::Realizada,
            ]);
            $svc->repartir($k);
        };

        $crear($yo, $peña, '2026-09-10', 100, 95);       // peña: 3 contrataciones, ocupación 95/80/60 → 78,3 %
        $crear($salsero, $peña, '2026-10-10', 100, 80);
        $crear($yo, $peña, '2026-10-20', 200, 60);
        $crear($salsero, $bar, '2026-10-12', 400, 190);  // bar: 1 contratación, 95 %, paga 380

        $r = app(\App\Services\ReporteLocalesService::class)
            ->comparar($this->quito, Carbon::parse('2026-09-01'), Carbon::parse('2026-10-31'), [], $yo);

        $this->assertSame(['Peña', 'Bar', 'Vacío'], $r['ranking']->pluck('nombre')->all());   // ordenado por match, incluye locales sin tocadas
        // Match: su perfil es 100 % música andina (sus 2 tocadas en la peña).
        $this->assertSame(70, $r['ranking'][0]['match']);   // afinidad 2/3 → 46,7 + éxito (95 + 60)/2 = 77,5 → 23,25
        $this->assertSame(29, $r['ranking'][1]['match']);   // afinidad 0 + éxito 95 → 28,5
        $this->assertSame(15, $r['ranking'][2]['match']);   // sin tocadas: 0 + 50 → 15
        $this->assertTrue($r['recomendados']->isEmpty());   // la peña ya la tocó; el resto tiene match < 50 %
        $p = $r['ranking']->firstWhere('nombre', 'Peña');
        $this->assertSame(3, $p['n']);
        $this->assertEqualsWithDelta(235 / 3, $p['ocupacion'], 0.01);
        $this->assertEqualsWithDelta(100 / 3, $p['llenos'], 0.01);                            // solo la de 95 %
        $this->assertEqualsWithDelta((95 + 95 + 190) / 3, $p['pago'], 0.01);
        $this->assertEqualsWithDelta(200 / 3, $p['mi_genero'], 0.01);                          // 2 de 3 son música andina
        $this->assertSame(2, $p['mis_tocadas']);
        $this->assertNull($r['ranking']->firstWhere('nombre', 'Vacío')['ocupacion']);
        $this->assertSame(['Peña', 'Bar', 'Vacío'], $r['comparados']->pluck('nombre')->all()); // por defecto, los de más actividad
        $this->assertStringContainsString('<b>Peña</b> es el más activo', $r['conclusion']);
        $this->assertStringContainsString('<b>Bar</b> es el que más se llena', $r['conclusion']);

        // Elegir solo dos locales; un id de otra ciudad se ignora.
        $otro = Local::create(['ciudad_id' => Ciudad::where('nombre', 'Cuenca')->value('id'), 'nombre' => 'Lejos', 'tipo' => 'Bar', 'direccion' => 'X', 'capacidad' => 10]);
        $r2 = app(\App\Services\ReporteLocalesService::class)
            ->comparar($this->quito, Carbon::parse('2026-09-01'), Carbon::parse('2026-10-31'), [$bar->id, $vacio->id, $otro->id], $yo);
        $this->assertSame(['Bar', 'Vacío'], $r2['comparados']->pluck('nombre')->all());

        // Elegir otro género: los indicadores del género cambian (salsa), el match no (depende del perfil del músico).
        $salsa = Genero::where('nombre', 'Salsa')->first();
        $r3 = app(\App\Services\ReporteLocalesService::class)
            ->comparar($this->quito, Carbon::parse('2026-09-01'), Carbon::parse('2026-10-31'), [], $yo, $salsa);
        $barS = $r3['ranking']->firstWhere('nombre', 'Bar');
        $peS = $r3['ranking']->firstWhere('nombre', 'Peña');
        $this->assertSame('Salsa', $r3['genero']->nombre);
        $this->assertEquals(100, $barS['mi_genero']);                         // el bar solo tuvo salsa
        $this->assertSame(1, $barS['genero_n']);
        $this->assertEquals(95, $barS['genero_ocupacion']);
        $this->assertEquals(380, $barS['genero_pago']);
        $this->assertEqualsWithDelta(100 / 3, $peS['mi_genero'], 0.01);        // 1 de 3 en la peña fue salsa
        $this->assertSame(70, $peS['match']);                                   // el match no cambia
        $this->assertSame('Bar', $r3['comparados']->first()['nombre']);         // por defecto: donde más se toca salsa
        $this->assertStringContainsString('Para la salsa, donde más se toca es <b>Bar</b>', $r3['conclusion']);

        // La página responde con el selector de género y valida el máximo de locales a comparar.
        $bar->update(['dueno_nombre' => 'Rocío Benalcázar', 'dueno_telefono' => '0991234567', 'dueno_email' => 'rocio@bar.test']);
        $this->actingAs($yo->user)->get('/musico/locales?genero_id='.$salsa->id)->assertOk()
            ->assertSee('Contrataciones de salsa')
            ->assertSee('Rocío Benalcázar')->assertSee('0991234567')->assertSee('rocio@bar.test');   // datos del dueño visibles
        $this->actingAs($yo->user)->get('/musico/locales')->assertOk()->assertSee('Lado a lado');
        $this->get('/musico/locales?'.http_build_query(['locales' => [1, 2, 3, 4, 5, 6]]))->assertSessionHasErrors('locales');
    }

    public function test_asistencia_es_obligatoria_y_no_supera_la_capacidad(): void
    {
        Carbon::setTestNow('2026-11-20 12:00:00');
        $m = $this->musico('Ana', 'Música andina');
        $peña = Local::create(['ciudad_id' => $this->quito->id, 'nombre' => 'Peña', 'tipo' => 'Peña', 'direccion' => 'X', 'capacidad' => 80]);
        $s = Servicio::create(['musico_id' => $m->id, 'tipo_servicio_id' => TipoServicio::first()->id, 'nombre' => 'S', 'precio_base' => 100, 'duracion_horas' => 1]);
        $k = Contratacion::create([
            'cliente_id' => $this->admin->id, 'servicio_id' => $s->id, 'tipo_evento_id' => TipoEvento::first()->id, 'ciudad_id' => $this->quito->id,
            'local_id' => $peña->id, 'fecha_evento' => '2026-11-19', 'hora_inicio' => '20:00', 'horas' => 1, 'direccion' => 'X',
            'monto_total' => 100, 'comision' => 5, 'estado' => Estado::Confirmada,
        ]);
        $k->pagos()->create(['tipo' => 'saldo', 'monto' => 70, 'metodo' => 'tarjeta', 'pagado_en' => now()]);

        $this->actingAs($m->user)->post("/musico/solicitudes/{$k->id}/realizada", ['asistentes' => 81])->assertSessionHasErrors('asistentes');
        $this->post("/musico/solicitudes/{$k->id}/realizada", ['asistentes' => -1])->assertSessionHasErrors('asistentes');
        $this->assertSame(Estado::Confirmada, $k->fresh()->estado);

        $this->post("/musico/solicitudes/{$k->id}/realizada", ['asistentes' => 80])->assertSessionHas('ok');
        $this->assertSame(Estado::Realizada, $k->fresh()->estado);
        $this->assertEquals(100, $k->fresh()->load('local')->ocupacion());
        Carbon::setTestNow();
    }

    public function test_donde_tocar_recomienda_locales_con_demanda_de_su_genero_donde_no_ha_tocado(): void
    {
        $yo = $this->musico('Yo', 'Música andina');
        $otro = $this->musico('Otro', 'Música andina');
        $salsero = $this->musico('Salsero', 'Salsa');
        $peña = $this->local('Peña', null, 'Peña');
        $hotel = $this->local('Hotel', null, 'Hotel');
        $salsoteca = $this->local('Salsoteca', null, 'Discoteca');
        $svc = app(ContratacionService::class);
        $tipo = TipoServicio::first()->id;

        $crear = function (Musico $m, Local $l, string $fecha, float $monto) use ($tipo, $svc) {
            $s = Servicio::firstOrCreate(['musico_id' => $m->id], ['tipo_servicio_id' => $tipo, 'nombre' => 'S', 'precio_base' => 100, 'duracion_horas' => 1]);
            $k = Contratacion::create([
                'cliente_id' => $this->admin->id, 'servicio_id' => $s->id, 'tipo_evento_id' => TipoEvento::first()->id, 'ciudad_id' => $this->quito->id,
                'local_id' => $l->id, 'fecha_evento' => $fecha, 'hora_inicio' => '20:00', 'horas' => 1, 'direccion' => 'X',
                'monto_total' => $monto, 'comision' => $monto * 0.05, 'estado' => Estado::Realizada,
            ]);
            $svc->repartir($k);
        };

        $crear($yo, $peña, '2026-09-10', 100);       // yo ya toqué en la peña
        $crear($otro, $peña, '2026-09-12', 100);
        $crear($otro, $hotel, '2026-10-01', 400);    // andina en el hotel, donde no he tocado
        $crear($otro, $hotel, '2026-10-15', 400);
        $crear($salsero, $salsoteca, '2026-10-20', 300); // salsa: no es mi género

        $r = app(ReporteMusicoService::class)->para($yo, Carbon::parse('2026-09-01'), Carbon::parse('2026-10-31'))->dondeTocar();

        $this->assertSame(5, $r['total']);
        $this->assertSame(['Hotel'], $r['recomendados']->pluck('local')->all());
        $hotelFila = $r['locales']->firstWhere('local', 'Hotel');
        $this->assertSame(2, $hotelFila['mi_genero']);
        $this->assertEquals(100, $hotelFila['participacion']);
        $this->assertEquals(380, $hotelFila['pago_promedio']);        // 400 − 5 % de comisión
        $this->assertSame(1, $r['locales']->firstWhere('local', 'Peña')['mis_veces']);
        $this->assertSame('Salsa', $r['locales']->firstWhere('local', 'Salsoteca')['genero_dominante']);
        $this->assertStringContainsString('Hotel', $r['conclusion']);

        // Match: su perfil (últimas tocadas) es 100 % música andina.
        $this->assertEquals(['Música andina' => 100.0], $r['perfil']->all());
        $this->assertEquals(100, $hotelFila['afinidad']);           // el hotel solo contrató música andina
        $this->assertEquals(85, $hotelFila['match']);               // 70 % · 1 + 30 % · 50 (sin datos de aforo → 50 %)
        $salsa = $r['locales']->firstWhere('local', 'Salsoteca');
        $this->assertEquals(0, $salsa['afinidad']);                  // nada en común
        $this->assertEquals(15, $salsa['match']);
        $this->assertEquals([85, 85, 15], $r['locales']->pluck('match')->all()); // la tabla se ordena por match
        $this->assertSame('Salsoteca', $r['locales']->last()['local']);
    }
}
