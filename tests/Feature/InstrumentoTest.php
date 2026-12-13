<?php

namespace Tests\Feature;

use App\Models\Ciudad;
use App\Models\Genero;
use App\Models\Instrumento;
use App\Models\Musico;
use App\Models\User;
use Database\Seeders\CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Módulo "Mis instrumentos": alta con validación en el servidor, sin duplicados y solo el dueño puede borrar. */
class InstrumentoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogoSeeder::class);
    }

    private function musico(string $nombre): Musico
    {
        $u = User::create(['name' => $nombre, 'email' => str($nombre)->slug().'@t.test', 'password' => 'password', 'rol' => 'musico']);

        return Musico::create([
            'user_id' => $u->id, 'ciudad_id' => Ciudad::where('nombre', 'Quito')->value('id'),
            'genero_principal_id' => Genero::where('nombre', 'Música andina')->value('id'),
            'cedula' => (string) (1700000000 + crc32($nombre) % 999999), 'nombre_artistico' => $nombre,
        ]);
    }

    public function test_musico_agrega_instrumento_y_se_ve_en_su_perfil(): void
    {
        $m = $this->musico('Andrés');

        $this->actingAs($m->user)->get('/musico/instrumentos')->assertOk()->assertSee('Aún no registras instrumentos');

        $this->actingAs($m->user)
            ->post('/musico/instrumentos', ['nombre' => '  charango ', 'nivel' => 'avanzado', 'anios' => 8])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('instrumentos', ['musico_id' => $m->id, 'nombre' => 'Charango', 'nivel' => 'avanzado', 'anios' => 8]);
        $this->actingAs($m->user)->get('/musico/instrumentos')->assertSee('Charango')->assertSee('Avanzado');
        $this->get('/musicos/'.$m->id)->assertOk()->assertSee('Charango · Avanzado · 8 años');
    }

    public function test_validacion_en_el_servidor(): void
    {
        $m = $this->musico('Andrés');
        $m->instrumentos()->create(['nombre' => 'Quena', 'nivel' => 'basico', 'anios' => 1]);

        $this->actingAs($m->user)
            ->post('/musico/instrumentos', ['nombre' => 'quena', 'nivel' => 'avanzado', 'anios' => 3])
            ->assertSessionHasErrors(['nombre' => 'Ya registraste ese instrumento.']);           // duplicado
        $this->actingAs($m->user)
            ->post('/musico/instrumentos', ['nombre' => 'Bajo', 'nivel' => 'experto', 'anios' => 3])
            ->assertSessionHasErrors('nivel');                                                    // nivel inventado
        $this->actingAs($m->user)
            ->post('/musico/instrumentos', ['nombre' => 'Bajo', 'nivel' => 'basico', 'anios' => 120])
            ->assertSessionHasErrors('anios');                                                    // fuera de rango
        $this->actingAs($m->user)
            ->post('/musico/instrumentos', ['nombre' => '', 'nivel' => 'basico', 'anios' => 1])
            ->assertSessionHasErrors('nombre');                                                   // vacío

        $this->assertSame(1, Instrumento::count());

        // Otro músico sí puede registrar "Quena": el nombre es único solo por músico.
        $otro = $this->musico('María');
        $this->actingAs($otro->user)
            ->post('/musico/instrumentos', ['nombre' => 'Quena', 'nivel' => 'intermedio', 'anios' => 2])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Instrumento::count());
    }

    public function test_solo_el_dueno_puede_eliminar(): void
    {
        $dueno = $this->musico('Andrés');
        $ajeno = $this->musico('María');
        $i = $dueno->instrumentos()->create(['nombre' => 'Guitarra', 'nivel' => 'intermedio', 'anios' => 4]);

        $this->actingAs($ajeno->user)->delete('/musico/instrumentos/'.$i->id)->assertForbidden();
        $this->assertDatabaseHas('instrumentos', ['id' => $i->id]);

        $this->actingAs($dueno->user)->delete('/musico/instrumentos/'.$i->id)->assertRedirect();
        $this->assertDatabaseMissing('instrumentos', ['id' => $i->id]);
    }

    public function test_un_cliente_no_entra_al_modulo(): void
    {
        $cliente = User::create(['name' => 'Cli', 'email' => 'cli@t.test', 'password' => 'password', 'rol' => 'cliente']);
        $this->actingAs($cliente)->get('/musico/instrumentos')->assertForbidden();
        auth()->logout();
        $this->get('/musico/instrumentos')->assertRedirect('/login');
    }
}
