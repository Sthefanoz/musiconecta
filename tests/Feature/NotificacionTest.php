<?php

namespace Tests\Feature;

use App\Models\Ciudad;
use App\Models\Contratacion;
use App\Models\Genero;
use App\Models\Musico;
use App\Models\PropuestaLocal;
use App\Models\Servicio;
use App\Models\TipoEvento;
use App\Models\TipoServicio;
use App\Models\User;
use Database\Seeders\CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Avisos en la app (campana) en cada paso: solicitud, respuesta, pagos, cancelación y propuestas a locales. */
class NotificacionTest extends TestCase
{
    use RefreshDatabase;

    private Ciudad $quito;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogoSeeder::class);
        Carbon::setTestNow('2026-11-02 12:00:00');
        $this->quito = Ciudad::where('nombre', 'Quito')->first();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function musico(string $nombre): Musico
    {
        $u = User::create(['name' => $nombre, 'email' => str($nombre)->slug().'@t.test', 'password' => 'password', 'rol' => 'musico']);
        $m = Musico::create([
            'user_id' => $u->id, 'ciudad_id' => $this->quito->id, 'genero_principal_id' => Genero::where('nombre', 'Música andina')->value('id'),
            'cedula' => (string) (1700000000 + crc32($nombre) % 999999), 'nombre_artistico' => $nombre,
        ]);
        Servicio::create(['musico_id' => $m->id, 'tipo_servicio_id' => TipoServicio::where('nombre', 'Show en vivo')->value('id'),
            'nombre' => 'Show en vivo', 'precio_base' => 150, 'duracion_horas' => 2]);

        return $m;
    }

    private function solicitar(User $cliente, Servicio $s, string $fecha = '2026-11-20'): Contratacion
    {
        $this->actingAs($cliente)->post("/servicios/{$s->id}/contratar", [
            'tipo_evento_id' => TipoEvento::where('nombre', 'Cumpleaños')->value('id'),
            'provincia_id' => $this->quito->provincia_id, 'ciudad_id' => $this->quito->id,
            'fecha_evento' => $fecha, 'hora_inicio' => '19:00', 'horas' => 2, 'direccion' => 'Av. Amazonas',
        ])->assertRedirect();

        return Contratacion::latest('id')->first();
    }

    public function test_avisos_del_flujo_de_contratacion(): void
    {
        $m = $this->musico('Andino');
        $cliente = User::create(['name' => 'Rosa', 'email' => 'rosa@t.test', 'password' => 'password', 'rol' => 'cliente']);
        $s = $m->servicios()->first();

        // 1. Solicitud → aviso al músico, con la campana en 1.
        $c = $this->solicitar($cliente, $s);
        $this->assertSame(1, $m->user->unreadNotifications()->count());
        $aviso = $m->user->notifications()->first();
        $this->assertSame('Nueva solicitud de contratación', $aviso->data['titulo']);
        $this->assertStringContainsString('Rosa', $aviso->data['mensaje']);
        $this->actingAs($m->user)->get('/notificaciones')->assertOk()->assertSee('Nueva solicitud de contratación');

        // Abrir el aviso lo marca como leído y lleva a la contratación.
        $this->get("/notificaciones/{$aviso->id}")->assertRedirect(route('contrataciones.show', $c));
        $this->assertSame(0, $m->user->unreadNotifications()->count());

        // 2. El músico acepta → aviso al cliente.
        $this->post("/musico/solicitudes/{$c->id}/aceptar")->assertSessionHas('ok');
        $this->assertSame('Solicitud aceptada', $cliente->notifications()->first()->data['titulo']);

        // 3. Anticipo → aviso al músico; 4. cancelación → aviso al músico.
        $this->actingAs($cliente)->post("/contrataciones/{$c->id}/anticipo", ['metodo' => 'tarjeta']);
        $this->post("/contrataciones/{$c->id}/cancelar");
        $titulos = $m->user->notifications()->get()->pluck('data.titulo')->all();
        $this->assertContains('Contratación confirmada', $titulos);
        $this->assertContains('Contratación cancelada', $titulos);

        // Rechazo → aviso al cliente.
        $c2 = $this->solicitar($cliente, $s, '2026-11-27');
        $this->actingAs($m->user)->post("/musico/solicitudes/{$c2->id}/rechazar");
        $this->assertContains('Solicitud rechazada', $cliente->notifications()->get()->pluck('data.titulo')->all());

        // Marcar todas como leídas; nadie puede abrir avisos ajenos.
        $this->post('/notificaciones/leer-todas')->assertSessionHas('ok');
        $this->assertSame(0, $m->user->unreadNotifications()->count());
        $ajeno = $cliente->notifications()->first();
        $this->get("/notificaciones/{$ajeno->id}")->assertNotFound();
    }

    public function test_avisos_de_propuestas_a_locales(): void
    {
        $m = $this->musico('Andino');
        $dueno = User::create(['name' => 'Dueño', 'email' => 'dueno@t.test', 'password' => 'password', 'rol' => 'local']);
        $local = $dueno->local()->create(['ciudad_id' => $this->quito->id, 'nombre' => 'Peña El Chagra', 'tipo' => 'Peña',
            'direccion' => 'Guápulo', 'capacidad' => 90]);

        $this->actingAs($m->user)->post("/musico/locales/{$local->id}/proponer", [
            'servicio_id' => $m->servicios()->value('id'), 'tipo_evento_id' => TipoEvento::where('nombre', 'Bar / restaurante')->value('id'),
            'fecha_evento' => '2026-11-20', 'hora_inicio' => '21:00', 'horas' => 2,
        ]);
        $this->assertSame('Nueva propuesta para tocar', $dueno->notifications()->first()->data['titulo']);

        $p = PropuestaLocal::first();
        $this->actingAs($dueno)->post("/local/propuestas/{$p->id}/aceptar");
        $aviso = $m->user->notifications()->first();
        $this->assertSame('Propuesta aceptada', $aviso->data['titulo']);
        $this->assertSame(route('contrataciones.show', $p->fresh()->contratacion_id), $aviso->data['url']);
    }
}
