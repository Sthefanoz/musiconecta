<?php

namespace Tests\Feature;

use App\Enums\EstadoContratacion as Estado;
use App\Models\Ciudad;
use App\Models\Contratacion;
use App\Models\Genero;
use App\Models\Local;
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

/** Apartado del dueño de local: el músico propone tocar y el local acepta/rechaza; el local también contrata músicos. */
class LocalTest extends TestCase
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

        return Musico::create([
            'user_id' => $u->id, 'ciudad_id' => $this->quito->id, 'genero_principal_id' => Genero::where('nombre', 'Música andina')->value('id'),
            'cedula' => (string) (1700000000 + crc32($nombre) % 999999), 'nombre_artistico' => $nombre,
        ]);
    }

    private function show(Musico $m, float $precio = 150): Servicio
    {
        return Servicio::create([
            'musico_id' => $m->id, 'tipo_servicio_id' => TipoServicio::where('nombre', 'Show en vivo')->value('id'),
            'nombre' => 'Show en vivo', 'precio_base' => $precio, 'duracion_horas' => 2,
        ]);
    }

    /** Dueño con su local registrado. */
    private function dueno(string $local = 'Peña El Chagra'): User
    {
        $u = User::create(['name' => 'Dueño '.$local, 'email' => str($local)->slug().'@local.test', 'password' => 'password', 'rol' => 'local']);
        $u->local()->create(['ciudad_id' => $this->quito->id, 'nombre' => $local, 'tipo' => 'Peña', 'direccion' => 'Guápulo', 'capacidad' => 90,
            'dueno_nombre' => $u->name, 'dueno_telefono' => '0991234567', 'dueno_email' => $u->email]);

        return $u;
    }

    private function propuesta(Musico $m, Local $local, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($m->user)->post("/musico/locales/{$local->id}/proponer", $extra + [
            'servicio_id' => $m->servicios()->value('id'), 'tipo_evento_id' => TipoEvento::where('nombre', 'Bar / restaurante')->value('id'),
            'fecha_evento' => '2026-11-20', 'hora_inicio' => '21:00', 'horas' => 2, 'mensaje' => 'Show andino',
        ]);
    }

    public function test_registro_de_dueno_y_alta_del_local(): void
    {
        $this->post('/registro', [
            'name' => 'Rosa Pérez', 'email' => 'rosa@t.test', 'rol' => 'local', 'password' => 'secreto123', 'password_confirmation' => 'secreto123',
        ])->assertRedirect('/local/perfil');

        // Sin local registrado, el panel lo manda a registrarlo.
        $this->get('/local')->assertRedirect('/local/perfil');

        // Validación en el servidor: aforo y teléfono.
        $datos = ['nombre' => 'Bar La Rosa', 'tipo' => 'Bar', 'provincia_id' => $this->quito->provincia_id, 'ciudad_id' => $this->quito->id,
            'direccion' => 'La Floresta', 'capacidad' => 0, 'telefono' => '123'];
        $this->put('/local/perfil', $datos)->assertSessionHasErrors(['capacidad', 'telefono']);
        $this->assertDatabaseMissing('locales', ['nombre' => 'Bar La Rosa']);

        $this->put('/local/perfil', ['capacidad' => 80, 'telefono' => '0998887766'] + $datos)->assertRedirect('/local');
        $local = User::where('email', 'rosa@t.test')->first()->local;
        $this->assertSame('Bar La Rosa', $local->nombre);
        $this->assertSame('rosa@t.test', $local->dueno_email);
        $this->get('/local')->assertOk()->assertSee('Bar La Rosa');
    }

    public function test_musico_propone_y_el_local_acepta(): void
    {
        $dueno = $this->dueno();
        $m = $this->musico('Andino');
        $this->show($m, 150);

        $this->propuesta($m, $dueno->local)->assertSessionHasNoErrors()->assertRedirect();
        $p = PropuestaLocal::first();
        $this->assertSame(PropuestaLocal::PENDIENTE, $p->estado);
        $this->actingAs($m->user)->get('/musico/solicitudes?filtro=propuestas')->assertOk()->assertSee('Peña El Chagra');

        // El dueño la ve y la acepta.
        $this->actingAs($dueno)->get('/local')->assertOk()->assertSee('Andino')->assertSee('Show andino');
        $this->post("/local/propuestas/{$p->id}/aceptar")->assertRedirect();

        $p->refresh();
        $c = Contratacion::find($p->contratacion_id);
        $this->assertSame(PropuestaLocal::ACEPTADA, $p->estado);
        $this->assertSame(Estado::Aceptada, $c->estado);          // el músico ya se ofreció: queda aceptada
        $this->assertSame($dueno->id, $c->cliente_id);             // el local es el cliente
        $this->assertSame($dueno->local->id, $c->local_id);        // y el lugar del evento
        $this->assertEquals(150.0, (float) $c->monto_total);       // precio del show de 2 h
        $this->assertFalse($m->estaDisponible($c->inicio(), $c->fin())); // agenda bloqueada

        // El local paga el anticipo como cualquier cliente.
        $this->post("/contrataciones/{$c->id}/anticipo", ['metodo' => 'tarjeta'])->assertSessionHas('ok');
        $this->assertSame(Estado::Confirmada, $c->fresh()->estado);

        // No se puede responder dos veces.
        $this->post("/local/propuestas/{$p->id}/rechazar")->assertSessionHas('error');
    }

    public function test_local_rechaza_y_musico_retira(): void
    {
        $dueno = $this->dueno();
        $m = $this->musico('Andino');
        $this->show($m);

        $this->propuesta($m, $dueno->local);
        $this->propuesta($m, $dueno->local, ['fecha_evento' => '2026-11-27']);
        [$p1, $p2] = PropuestaLocal::orderBy('id')->get();

        $this->actingAs($dueno)->post("/local/propuestas/{$p1->id}/rechazar", ['respuesta' => 'Ya tenemos programación'])->assertSessionHas('ok');
        $this->assertSame(PropuestaLocal::RECHAZADA, $p1->fresh()->estado);
        $this->assertSame(0, Contratacion::count());

        $this->actingAs($m->user)->post("/musico/propuestas/{$p2->id}/cancelar")->assertSessionHas('ok');
        $this->assertSame(PropuestaLocal::CANCELADA, $p2->fresh()->estado);
    }

    public function test_reglas_de_la_propuesta(): void
    {
        $dueno = $this->dueno();
        $otroDueno = $this->dueno('Bar La Esquina');
        $m = $this->musico('Andino');
        $this->show($m);
        $ajeno = $this->show($this->musico('Otro músico'));

        // Servicio de otro músico.
        $this->propuesta($m, $dueno->local, ['servicio_id' => $ajeno->id])->assertSessionHas('error');
        // Fecha pasada.
        $this->propuesta($m, $dueno->local, ['fecha_evento' => '2026-10-01'])->assertSessionHasErrors('fecha_evento');
        // Agenda ocupada.
        $m->bloqueos()->create(['inicio' => '2026-11-20 00:00', 'fin' => '2026-11-20 23:59', 'motivo' => 'Viaje']);
        $this->propuesta($m, $dueno->local)->assertSessionHas('error');
        // Local sin cuenta de dueño.
        $sinCuenta = Local::create(['ciudad_id' => $this->quito->id, 'nombre' => 'Sin cuenta', 'tipo' => 'Bar', 'direccion' => 'x', 'capacidad' => 50]);
        $this->propuesta($m, $sinCuenta, ['fecha_evento' => '2026-11-21'])->assertSessionHas('error');
        $this->assertSame(0, PropuestaLocal::count());

        // Un dueño no puede responder propuestas de otro local.
        $this->propuesta($m, $dueno->local, ['fecha_evento' => '2026-11-21'])->assertSessionHasNoErrors();
        $p = PropuestaLocal::first();
        $this->actingAs($otroDueno)->post("/local/propuestas/{$p->id}/aceptar")->assertForbidden();
        $this->actingAs($m->user)->get('/local')->assertForbidden();
    }

    public function test_el_local_contrata_un_musico_y_el_evento_queda_en_su_local(): void
    {
        $dueno = $this->dueno();
        $m = $this->musico('Andino');
        $s = $this->show($m);
        $guayaquil = Ciudad::where('nombre', 'Guayaquil')->first();

        // Aunque el formulario envíe otra ciudad o dirección, el servidor fija el local del dueño.
        $this->actingAs($dueno)->get("/servicios/{$s->id}/contratar")->assertOk()->assertSee('Evento en tu local');
        $this->post("/servicios/{$s->id}/contratar", [
            'tipo_evento_id' => TipoEvento::where('nombre', 'Bar / restaurante')->value('id'),
            'provincia_id' => $guayaquil->provincia_id, 'ciudad_id' => $guayaquil->id, 'direccion' => 'Otra',
            'fecha_evento' => '2026-11-20', 'hora_inicio' => '21:00', 'horas' => 2,
        ])->assertRedirect();

        $c = Contratacion::first();
        $this->assertSame(Estado::Solicitada, $c->estado);
        $this->assertSame($dueno->local->id, $c->local_id);
        $this->assertSame($this->quito->id, $c->ciudad_id);
        $this->assertSame('Guápulo', $c->direccion);
        $this->get('/mis-contrataciones')->assertOk();
    }
}
