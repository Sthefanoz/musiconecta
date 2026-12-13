<?php

namespace Tests\Feature;

use App\Enums\EstadoContratacion as Estado;
use App\Models\Ciudad;
use App\Models\Contratacion;
use App\Models\Genero;
use App\Models\Musico;
use App\Models\Servicio;
use App\Models\TipoEvento;
use App\Models\TipoServicio;
use App\Models\User;
use App\Services\ContratacionService;
use Database\Seeders\CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Listado de contrataciones del admin (búsqueda, filtros, orden, paginación) y exportación a Excel (CSV) y PDF. */
class ExportarTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ana;

    private User $beto;

    private Ciudad $quito;

    private Ciudad $guayaquil;

    private Musico $andres;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogoSeeder::class);
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@t.test', 'password' => 'password', 'rol' => 'admin']);
        $this->ana = User::create(['name' => 'Ana Torres', 'email' => 'ana@t.test', 'password' => 'password', 'rol' => 'cliente']);
        $this->beto = User::create(['name' => 'Beto Ruiz', 'email' => 'beto@t.test', 'password' => 'password', 'rol' => 'cliente']);
        $this->quito = Ciudad::where('nombre', 'Quito')->first();
        $this->guayaquil = Ciudad::where('nombre', 'Guayaquil')->first();
        $this->andres = $this->musico('Andrés Andino', $this->quito);
    }

    private function musico(string $nombre, Ciudad $ciudad): Musico
    {
        $u = User::create(['name' => $nombre, 'email' => str($nombre)->slug().'@t.test', 'password' => 'password', 'rol' => 'musico']);

        return Musico::create([
            'user_id' => $u->id, 'ciudad_id' => $ciudad->id, 'genero_principal_id' => Genero::where('nombre', 'Música andina')->value('id'),
            'cedula' => (string) (1700000000 + crc32($nombre) % 999999), 'nombre_artistico' => $nombre,
        ]);
    }

    private function servicio(Musico $m, string $nombre, float $precio): Servicio
    {
        return Servicio::create(['musico_id' => $m->id, 'tipo_servicio_id' => TipoServicio::where('nombre', 'Serenata')->value('id'),
            'nombre' => $nombre, 'precio_base' => $precio, 'duracion_horas' => 1]);
    }

    private function contratacion(Servicio $s, User $cliente, Ciudad $ciudad, string $fecha, Estado $estado): Contratacion
    {
        $c = Contratacion::forceCreate([
            'cliente_id' => $cliente->id, 'servicio_id' => $s->id, 'tipo_evento_id' => TipoEvento::where('nombre', 'Cumpleaños')->value('id'),
            'ciudad_id' => $ciudad->id, 'fecha_evento' => $fecha, 'hora_inicio' => '20:00', 'horas' => 1, 'direccion' => 'X',
            'monto_total' => $s->precio_base, 'comision' => $s->precio_base * 0.05, 'estado' => $estado,
        ]);
        if ($estado === Estado::Realizada) {
            app(ContratacionService::class)->repartir($c);
        }

        return $c;
    }

    /** 3 contrataciones conocidas: 2 de Andrés en Quito (Ana) y 1 de Gaby en Guayaquil (Beto). */
    private function datos(): void
    {
        $serenata = $this->servicio($this->andres, 'Serenata andina', 100);
        $gaby = $this->musico('Gaby Costa', $this->guayaquil);
        $show = $this->servicio($gaby, 'Show tropical', 300);

        $this->contratacion($serenata, $this->ana, $this->quito, '2026-03-10', Estado::Realizada);
        $this->contratacion($serenata, $this->ana, $this->quito, '2026-05-20', Estado::Cancelada);
        $this->contratacion($show, $this->beto, $this->guayaquil, '2026-04-15', Estado::Realizada);
    }

    public function test_busqueda_filtros_orden_y_totales(): void
    {
        $this->datos();
        $this->actingAs($this->admin);

        $this->get('/admin/contrataciones')->assertOk()->assertSee('Serenata andina')->assertSee('Show tropical')
            ->assertSee('$500');                                                             // monto total de las 3

        // Búsqueda por cliente, por músico y por servicio
        $this->get('/admin/contrataciones?q=beto')->assertSee('Show tropical')->assertDontSee('Serenata andina');
        $this->get('/admin/contrataciones?q=andino')->assertSee('Serenata andina')->assertDontSee('Show tropical');
        $this->get('/admin/contrataciones?q=tropical')->assertSee('Gaby Costa')->assertDontSee('Ana Torres');

        // Estado, ciudad, provincia y fechas
        $this->get('/admin/contrataciones?estado=cancelada')->assertSee('20/05/2026')->assertDontSee('10/03/2026');
        $this->get('/admin/contrataciones?provincia_id='.$this->guayaquil->provincia_id)->assertSee('Show tropical')->assertDontSee('Serenata andina');
        $this->get('/admin/contrataciones?provincia_id='.$this->quito->provincia_id.'&ciudad_id='.$this->quito->id)
            ->assertSee('Serenata andina')->assertDontSee('Show tropical');
        $this->get('/admin/contrataciones?desde=2026-04-01&hasta=2026-04-30')->assertSee('15/04/2026')->assertDontSee('10/03/2026')->assertDontSee('20/05/2026');

        // Totales del conjunto filtrado: 2 contrataciones de Andrés = $200, comisión $10
        $r = $this->get('/admin/contrataciones?q=andino');
        $this->assertSame(2, $r->viewData('resumen')['cantidad']);
        $this->assertEqualsWithDelta(200, $r->viewData('resumen')['monto'], 0.01);
        $this->assertEqualsWithDelta(10, $r->viewData('resumen')['comision'], 0.01);

        // Orden por monto
        $ids = fn ($orden) => $this->get('/admin/contrataciones?orden='.$orden)->viewData('contrataciones')->pluck('monto_total')->map(fn ($v) => (float) $v)->all();
        $this->assertSame([300.0, 100.0, 100.0], $ids('monto_desc'));
        $this->assertSame([100.0, 100.0, 300.0], $ids('monto_asc'));
        $fechas = $this->get('/admin/contrataciones')->viewData('contrataciones')->map(fn ($c) => $c->fecha_evento->toDateString())->all();
        $this->assertSame(['2026-05-20', '2026-04-15', '2026-03-10'], $fechas);   // por defecto, la más reciente primero
    }

    public function test_paginacion_conserva_los_filtros(): void
    {
        $s = $this->servicio($this->andres, 'Serenata andina', 100);
        foreach (range(1, 25) as $i) {
            $this->contratacion($s, $this->ana, $this->quito, '2026-01-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), Estado::Cancelada);
        }

        $p1 = $this->actingAs($this->admin)->get('/admin/contrataciones?estado=cancelada');
        $this->assertSame(20, $p1->viewData('contrataciones')->count());
        $this->assertSame(25, $p1->viewData('contrataciones')->total());
        $p1->assertSee('Mostrando 1–20 de 25')->assertSee('estado=cancelada&amp;page=2', false);

        $this->get('/admin/contrataciones?estado=cancelada&page=2')->assertSee('Mostrando 21–25 de 25');
    }

    public function test_filtros_invalidos_se_rechazan_en_el_servidor(): void
    {
        $this->actingAs($this->admin)->from('/admin/contrataciones');
        $otraProvincia = $this->guayaquil->provincia_id;

        $this->get('/admin/contrataciones?provincia_id='.$otraProvincia.'&ciudad_id='.$this->quito->id)
            ->assertSessionHasErrors(['ciudad_id' => 'La ciudad no pertenece a la provincia elegida.']);
        $this->get('/admin/contrataciones?estado=inventado')->assertSessionHasErrors('estado');
        $this->get('/admin/contrataciones?desde=2026-05-01&hasta=2026-04-01')->assertSessionHasErrors('hasta');
        $this->get('/admin/contrataciones?orden=drop')->assertSessionHasErrors('orden');
    }

    public function test_exportar_csv_respeta_los_filtros(): void
    {
        $this->datos();
        $r = $this->actingAs($this->admin)->get('/admin/contrataciones/exportar/csv?q=andino');

        $r->assertOk();
        $this->assertStringContainsString('text/csv', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=contrataciones-', $r->headers->get('Content-Disposition'));

        $csv = $r->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);                        // BOM: Excel lee bien las tildes
        $lineas = array_values(array_filter(explode("\n", trim(substr($csv, 3)))));
        $this->assertCount(3, $lineas);                                              // encabezado + 2 filas
        $this->assertStringStartsWith('ID;Fecha;Hora;Estado;Cliente', $lineas[0]);
        $this->assertStringContainsString('Andrés Andino', $csv);
        $this->assertStringContainsString(';100,00;5,00;95,00', $csv);              // decimales con coma
        $this->assertStringNotContainsString('Gaby Costa', $csv);
    }

    public function test_exportar_pdf(): void
    {
        $this->datos();
        $r = $this->actingAs($this->admin)->get('/admin/contrataciones/exportar/pdf?estado=realizada');

        $r->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $r->getContent());
    }

    public function test_musico_exporta_sus_ingresos_y_su_reporte(): void
    {
        $this->datos();
        $this->actingAs($this->andres->user);

        $csv = $this->get('/musico/panel/exportar/csv?desde=2026-01-01&hasta=2026-12-31')->assertOk()->streamedContent();
        $this->assertStringContainsString('Fecha;Día;Servicio;"Tipo de evento";Formación;Horas;"Monto total";Comisión;"Mi porcentaje";"Lo que recibí"', $csv);
        $this->assertStringContainsString('10/03/2026;Martes;Serenata;Cumpleaños;Solista;1,00;100,00;5,00;100,00;95,00', $csv);
        $this->assertStringNotContainsString('20/05/2026', $csv);                   // la cancelada no es ingreso
        $this->assertStringNotContainsString('Gaby', $csv);                          // solo sus datos

        $pdf = $this->get('/musico/panel/exportar/pdf?desde=2026-01-01&hasta=2026-12-31')->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->get('/musico/panel')->assertSee('Mis ingresos (Excel)')->assertSee('Reporte PDF');
    }

    public function test_solo_el_admin_ve_y_exporta_todas_las_contrataciones(): void
    {
        foreach (['/admin/contrataciones', '/admin/contrataciones/exportar/csv', '/admin/contrataciones/exportar/pdf'] as $url) {
            $this->actingAs($this->ana)->get($url)->assertForbidden();
            $this->actingAs($this->andres->user)->get($url)->assertForbidden();
        }
        $this->actingAs($this->ana)->get('/musico/panel/exportar/csv')->assertForbidden();
    }
}
