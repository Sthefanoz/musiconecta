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
            'provincia_id' => $this->quito->provincia_id, 'ciudad_id' => $this->quito->id,
        ])->assertRedirect('/admin/locales')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('locales', ['nombre' => 'Peña El Chagra', 'ciudad_id' => $this->quito->id, 'activo' => true]);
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
        ])->assertSessionHasErrors(['tipo', 'ciudad_id']);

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
    }
}
