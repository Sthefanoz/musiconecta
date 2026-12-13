<?php

namespace Database\Seeders;

use App\Enums\EstadoContratacion as Estado;
use App\Models\Banda;
use App\Models\Cancion;
use App\Models\Ciudad;
use App\Models\Contratacion;
use App\Models\Genero;
use App\Models\Local;
use App\Models\Musico;
use App\Models\Servicio;
use App\Models\TipoEvento;
use App\Models\TipoServicio;
use App\Models\User;
use App\Services\AgendaService;
use App\Services\ContratacionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Datos de demostración: ~14 meses de historial para que las comparativas del Core tengan contenido.
 * Cuentas: admin@ / andres@ / maria@ / local@musiconecta.test — contraseña "password".
 */
class DemoSeeder extends Seeder
{
    private array $generos;

    private array $ciudades;

    private array $tiposServicio;

    private array $tiposEvento;

    private array $canciones = [];

    /** @var User[] */
    private array $clientes = [];

    private array $repertorioCache = [];

    /** Clientes fieles de cada proveedor (índices de $clientes). */
    private array $fieles = [];

    private ContratacionService $svc;

    public function run(): void
    {
        mt_srand(2026);
        $this->svc = app(ContratacionService::class);

        $this->generos = Genero::pluck('id', 'nombre')->all();
        $this->ciudades = Ciudad::pluck('id', 'nombre')->all();
        $this->tiposServicio = TipoServicio::pluck('id', 'nombre')->all();
        $this->tiposEvento = TipoEvento::pluck('id', 'nombre')->all();

        DB::transaction(fn () => $this->sembrar());
    }

    private function sembrar(): void
    {
        /* ---------- Usuarios base ---------- */
        User::create(['name' => 'Administrador', 'email' => 'admin@musiconecta.test', 'password' => 'password', 'rol' => 'admin']);
        $maria = User::create(['name' => 'María Torres', 'email' => 'maria@musiconecta.test', 'password' => 'password', 'rol' => 'cliente', 'telefono' => '0991234567']);
        $this->clientes[] = $maria;
        foreach (['Carlos Mena', 'Lucía Paredes', 'Daniel Ruiz', 'Ana Salazar', 'Bar La Ronda', 'Empresa Andina S.A.', 'Gabriela Andrade', 'Fernando Castillo',
            'Sofía Herrera', 'Mateo Villacís', 'Valentina Ortiz', 'Hotel Colonial', 'Paula Cevallos', 'Ricardo Benítez', 'Camila Játiva', 'Restaurante El Ventanal'] as $nombre) {
            $this->clientes[] = User::create([
                'name' => $nombre,
                'email' => $this->slug($nombre).'@cliente.test',
                'password' => 'password',
                'rol' => 'cliente',
                'telefono' => '09'.mt_rand(10000000, 99999999),
            ]);
        }

        // Más clientes (personas y empresas) para que la recontratación sea realista: se insertan en bloque.
        $nombres = ['Alejandro', 'Belén', 'Cristian', 'Daniela', 'Emilio', 'Fernanda', 'Gonzalo', 'Helena', 'Ignacio', 'Juliana', 'Kevin', 'Lorena',
            'Manuel', 'Natalia', 'Óscar', 'Pamela', 'Quintín', 'Rebeca', 'Sebastián', 'Tatiana'];
        $apellidos = ['Aguirre', 'Bravo', 'Cevallos', 'Duque', 'Espinoza', 'Flores', 'Granda', 'Hidalgo', 'Iturralde', 'Jaramillo', 'León', 'Merino', 'Navas'];
        $hash = \Illuminate\Support\Facades\Hash::make('password');
        $filas = [];
        foreach (range(1, 140) as $i) {
            $nombre = $nombres[$i % count($nombres)].' '.$apellidos[intdiv($i, count($nombres)) % count($apellidos)];
            $filas[] = ['name' => $nombre, 'email' => 'cliente'.$i.'@cliente.test', 'password' => $hash, 'rol' => 'cliente',
                'telefono' => '09'.mt_rand(10000000, 99999999), 'created_at' => now(), 'updated_at' => now()];
        }
        User::insert($filas);
        $this->clientes = [...$this->clientes, ...User::where('email', 'like', 'cliente%@cliente.test')->orderBy('id')->get()->all()];

        /* ---------- Canciones (cada una con su estilo) ---------- */
        $lista = [
            ['Vasija de barro', 'Benítez y Valencia', 'Pasillo'], ['Sombras', 'Carlota Jaramillo', 'Pasillo'], ['El aguacate', 'Julio Jaramillo', 'Pasillo'],
            ['Ángel de luz', 'Benítez y Valencia', 'Pasillo'], ['Guayaquil de mis amores', 'Nicasio Safadi', 'Pasillo'], ['Romance de mi destino', 'Julio Jaramillo', 'Pasillo'],
            ['Bésame mucho', 'Consuelo Velázquez', 'Bolero'], ['Perfidia', 'Alberto Domínguez', 'Bolero'], ['Cuando calienta el sol', 'Los Hermanos Rigual', 'Bolero'],
            ['Sabor a mí', 'Álvaro Carrillo', 'Bolero'], ['Contigo aprendí', 'Armando Manzanero', 'Bolero'], ['Somos novios', 'Armando Manzanero', 'Bolero'],
            ['El cóndor pasa', 'Daniel Alomía Robles', 'Música andina'], ['Ojos azules', 'Tradicional', 'Música andina'], ['Llaqui llaqui', 'Tradicional', 'Música andina'],
            ['Toro barroso', 'Tradicional', 'Sanjuanito'], ['Pobre corazón', 'Tradicional', 'Sanjuanito'], ['Esta guitarra vieja', 'Tradicional', 'Sanjuanito'],
            ['Vivir mi vida', 'Marc Anthony', 'Salsa'], ['Yo no sé mañana', 'Luis Enrique', 'Salsa'], ['Idilio', 'Willie Colón', 'Salsa'],
            ['Lamento boliviano', 'Enanitos Verdes', 'Rock en español'], ['De música ligera', 'Soda Stereo', 'Rock en español'], ['Persiana americana', 'Soda Stereo', 'Rock en español'],
            ['Te amo', 'Franco de Vita', 'Balada'], ['Sin ti', 'Los Panchos', 'Balada'], ['Hoy tengo ganas de ti', 'Miguel Gallardo', 'Balada'],
            ['El rey', 'José Alfredo Jiménez', 'Mariachi'], ['Cielito lindo', 'Quirino Mendoza', 'Mariachi'], ['Hermoso cariño', 'Vicente Fernández', 'Mariachi'],
            ['La pollera colorá', 'Wilson Choperena', 'Cumbia'], ['Cariñito', 'Los Hijos del Sol', 'Cumbia'],
            ['Fly me to the moon', 'Bart Howard', 'Jazz'], ['Autumn leaves', 'Joseph Kosma', 'Jazz'],
        ];
        foreach ($lista as [$titulo, $artista, $estilo]) {
            $this->canciones[$titulo] = Cancion::create(['titulo' => $titulo, 'artista_original' => $artista, 'genero_id' => $this->generos[$estilo]]);
        }

        /* ---------- Andrés Vega (cuenta principal de la demo) ---------- */
        $andres = $this->musico('Andrés Vega', 'andres@musiconecta.test', 'Música andina', 'Quito', 12, true, ['Pasillo', 'Bolero', 'Sanjuanito'],
            'Guitarrista y cantante quiteño. Doce años llevando pasillos, boleros y música andina a serenatas, bodas y escenarios del país.');
        $this->repertorio($andres, ['Vasija de barro', 'Bésame mucho', 'Sombras', 'El aguacate', 'Perfidia', 'Cuando calienta el sol', 'Ángel de luz',
            'El cóndor pasa', 'Ojos azules', 'Toro barroso', 'Contigo aprendí', 'Sabor a mí', 'Romance de mi destino']);
        $andresSerenata = $this->servicio($andres, null, 'Serenata', 'Serenata', 80, 1, 'Serenata con guitarra y voz: pasillos, boleros y lo que pidas.');
        $andresClase = $this->servicio($andres, null, 'Clase particular', 'Clase de guitarra', 25, 1, 'Clases personalizadas de guitarra para todos los niveles.');

        // Compañeros de banda
        $diego = $this->musico('Diego Paredes', null, 'Música andina', 'Quito', 15, true, ['Sanjuanito']);
        $luis = $this->musico('Luis Cabrera', null, 'Música andina', 'Quito', 8, false, ['Salsa']);
        $carla = $this->musico('Carla Montalvo', null, 'Música andina', 'Quito', 6, true, ['Balada']);
        $jorge = $this->musico('Jorge Almeida', null, 'Pasillo', 'Quito', 20, true, ['Bolero', 'Música andina']);
        $pablo = $this->musico('Pablo Guerrero', null, 'Bolero', 'Quito', 9, false, ['Pasillo']);

        $andinos = $this->banda('Los Andinos', $diego, 'Música andina', 'Quito', [
            [$diego, 'Charango', 25], [$andres, 'Guitarra y voz', 25], [$luis, 'Quena y zampoña', 25], [$carla, 'Bombo y percusión', 25],
        ], 'Cuarteto de música andina contemporánea para bares, empresas y celebraciones.');
        $this->repertorio($andinos, ['El cóndor pasa', 'Ojos azules', 'Llaqui llaqui', 'Toro barroso', 'Pobre corazón', 'Esta guitarra vieja',
            'Vivir mi vida', 'Lamento boliviano', 'Vasija de barro', 'Sombras', 'Yo no sé mañana']);
        $andinosShow = $this->servicio(null, $andinos, 'Show en vivo', 'Show en vivo', 1050, 3, 'Show de tres horas con música andina y fusiones.');

        $trio = $this->banda('Trío Quiteño', $andres, 'Pasillo', 'Quito', [
            [$andres, 'Guitarra y voz', 35], [$jorge, 'Requinto', 35], [$pablo, 'Voz y maracas', 30],
        ], 'Trío clásico de pasillos y boleros para ceremonias y serenatas.');
        $this->repertorio($trio, ['Vasija de barro', 'Bésame mucho', 'Sombras', 'El aguacate', 'Perfidia', 'Cuando calienta el sol', 'Ángel de luz',
            'Sabor a mí', 'Contigo aprendí', 'Somos novios', 'Guayaquil de mis amores', 'Te amo']);
        $trioBoda = $this->servicio(null, $trio, 'Ceremonia de boda', 'Ceremonia de boda', 900, 2, 'Música para la ceremonia y el brindis.');
        $trioSerenata = $this->servicio(null, $trio, 'Serenata', 'Serenata con trío', 240, 1, 'Serenata clásica con requinto.');

        // Servicios propios de los compañeros
        $extra = [];
        $extra[] = [$this->servicio($diego, null, 'Show en vivo', 'Show andino', 200, 2), 0.8];
        $extra[] = [$this->servicio($jorge, null, 'Serenata', 'Serenata de pasillos', 110, 1), 1.1];
        $extra[] = [$this->servicio($carla, null, 'Clase particular', 'Clase de percusión', 30, 1), 0.7];
        $extra[] = [$this->servicio($luis, null, 'Serenata', 'Serenata andina', 70, 1), 0.6];
        $extra[] = [$this->servicio($pablo, null, 'Serenata', 'Serenata de boleros', 90, 1), 0.9];

        /* ---------- Otros músicos de música andina en Quito (grupo de comparación) ---------- */
        $paresMusicos = [];
        $pares = ['Rosa Quishpe', 'Marco Tipán', 'Elena Chicaiza', 'Santiago Lema', 'Nelly Guamán', 'Iván Pilataxi', 'Karina Toapanta', 'Wilson Cuzco',
            'Patricia Simbaña', 'Hernán Ushiña', 'Mónica Pazmiño', 'Raúl Gualotuña', 'Verónica Collaguazo', 'Edwin Farinango', 'Gloria Yánez',
            'Fausto Caiza', 'Lorena Morocho', 'Oswaldo Quilumba'];
        foreach ($pares as $i => $nombre) {
            $m = $this->musico($nombre, null, 'Música andina', 'Quito', mt_rand(2, 25), mt_rand(0, 1) === 1, ['Sanjuanito', 'Pasillo']);
            $this->repertorio($m, $this->azar(['Vasija de barro', 'Sombras', 'El cóndor pasa', 'Ojos azules', 'Llaqui llaqui', 'Toro barroso', 'Pobre corazón',
                'Esta guitarra vieja', 'El aguacate', 'Ángel de luz', 'Bésame mucho'], mt_rand(5, 9)));
            $factor = [0.4, 0.7, 0.9, 1.1, 1.4, 1.7, 2.0, 2.4, 2.9, 3.4][$i % 10];
            $extra[] = [$this->servicio($m, null, 'Serenata', 'Serenata', mt_rand(6, 12) * 10, 1), $factor];
            $extra[] = [$this->servicio($m, null, 'Show en vivo', 'Show en vivo', mt_rand(13, 22) * 10, 2), $i % 2 === 0 ? $factor : $factor * 0.5];
            if ($i % 3 === 0) {
                $extra[] = [$this->servicio($m, null, 'Clase particular', 'Clase de música', mt_rand(15, 30), 1), $factor];
            }
            $paresMusicos[] = $m;
        }

        // Otras bandas de Quito: son la competencia de los servicios con banda de Andrés (comparativa de precios).
        $huayras = $this->banda('Los Huayras', $paresMusicos[0], 'Música andina', 'Quito', [
            [$paresMusicos[0], 'Charango', 25], [$paresMusicos[1], 'Quena', 25], [$paresMusicos[2], 'Guitarra', 25], [$paresMusicos[3], 'Bombo', 25],
        ], 'Conjunto de música andina con 20 años en los escenarios de Quito.');
        $this->repertorio($huayras, ['El cóndor pasa', 'Ojos azules', 'Llaqui llaqui', 'Toro barroso', 'Vasija de barro']);
        $extra[] = [$this->servicio(null, $huayras, 'Show en vivo', 'Show andino', 1200, 3), 1.0];

        $duo = $this->banda('Dúo Pasillero', $paresMusicos[4], 'Pasillo', 'Quito', [
            [$paresMusicos[4], 'Guitarra y voz', 50], [$paresMusicos[5], 'Requinto', 50],
        ], 'Dúo de pasillos clásicos.');
        $this->repertorio($duo, ['Vasija de barro', 'Sombras', 'El aguacate', 'Ángel de luz', 'Guayaquil de mis amores']);
        $extra[] = [$this->servicio(null, $duo, 'Ceremonia de boda', 'Ceremonia de boda', 700, 2), 1.0];
        $extra[] = [$this->servicio(null, $duo, 'Serenata', 'Serenata de pasillos', 180, 1), 1.0];

        $bohemios = $this->banda('Trío Los Bohemios', $paresMusicos[6], 'Pasillo', 'Quito', [
            [$paresMusicos[6], 'Voz', 34], [$paresMusicos[7], 'Guitarra', 33], [$paresMusicos[8], 'Requinto', 33],
        ], 'Trío bohemio de pasillos y boleros.');
        $this->repertorio($bohemios, ['Vasija de barro', 'Sombras', 'Romance de mi destino', 'Bésame mucho', 'Sabor a mí']);
        $extra[] = [$this->servicio(null, $bohemios, 'Ceremonia de boda', 'Ceremonia de boda', 1100, 2), 0.6];
        $extra[] = [$this->servicio(null, $bohemios, 'Serenata', 'Serenata bohemia', 300, 1), 0.5];

        /* ---------- Músicos de otros géneros y ciudades ---------- */
        $otros = [
            ['Salsa Brava', 'Salsa', 'Guayaquil', ['Vivir mi vida', 'Yo no sé mañana', 'Idilio']],
            ['Nicolás Rivas', 'Rock en español', 'Cuenca', ['Lamento boliviano', 'De música ligera', 'Persiana americana']],
            ['Mariachi Los Reyes', 'Mariachi', 'Quito', ['El rey', 'Cielito lindo', 'Hermoso cariño']],
            ['Daniela Ponce', 'Balada', 'Guayaquil', ['Te amo', 'Sin ti', 'Hoy tengo ganas de ti']],
            ['Quinteto Jazz Loja', 'Jazz', 'Loja', ['Fly me to the moon', 'Autumn leaves']],
            ['Los Cumbiancheros', 'Cumbia', 'Ambato', ['La pollera colorá', 'Cariñito']],
            ['Julio Andrade', 'Pasillo', 'Cuenca', ['Vasija de barro', 'Guayaquil de mis amores', 'Romance de mi destino', 'El aguacate']],
            ['Fernanda Mera', 'Bolero', 'Manta', ['Bésame mucho', 'Sabor a mí', 'Somos novios', 'Perfidia']],
        ];
        foreach ($otros as [$nombre, $genero, $ciudad, $canciones]) {
            $m = $this->musico($nombre, null, $genero, $ciudad, mt_rand(3, 18), mt_rand(0, 1) === 1, []);
            $this->repertorio($m, $canciones);
            $extra[] = [$this->servicio($m, null, 'Show en vivo', 'Show en vivo', mt_rand(12, 22) * 10, 2), 0.8];
            $extra[] = [$this->servicio($m, null, 'Serenata', 'Serenata', mt_rand(7, 15) * 10, 1), 0.8];
        }

        // Escena de Quito con otros géneros: da variedad a los locales para la comparativa "Dónde tocar".
        $escenaQuito = [
            ['Quito Salsa Club', 'Salsa', ['Vivir mi vida', 'Yo no sé mañana', 'Idilio'], 2.2],
            ['Los Rockeros del Sur', 'Rock en español', ['Lamento boliviano', 'De música ligera', 'Persiana americana'], 2.0],
            ['Valeria Jazz Trío', 'Jazz', ['Fly me to the moon', 'Autumn leaves'], 1.6],
            ['Bolero de Barrio', 'Bolero', ['Bésame mucho', 'Sabor a mí', 'Somos novios', 'Perfidia'], 1.8],
            ['Camila Pop', 'Pop', ['Te amo', 'Hoy tengo ganas de ti'], 1.4],
            ['Cumbia Capital', 'Cumbia', ['La pollera colorá', 'Cariñito'], 1.8],
            ['Mariachi Imperial', 'Mariachi', ['El rey', 'Cielito lindo', 'Hermoso cariño'], 1.5],
        ];
        foreach ($escenaQuito as [$nombre, $genero, $canciones, $factor]) {
            $m = $this->musico($nombre, null, $genero, 'Quito', mt_rand(4, 15), mt_rand(0, 1) === 1, []);
            $this->repertorio($m, $canciones);
            $extra[] = [$this->servicio($m, null, 'Show en vivo', 'Show en vivo', mt_rand(13, 22) * 10, 2), $factor];
        }

        /* ---------- Locales donde se toca ---------- */
        $this->andresId = $andres->id;
        $this->crearLocales();

        /* ---------- Historial: los 14 meses completos anteriores al mes actual ---------- */
        $planes = [
            // [servicio, mín, máx por mes, tipos de evento (ponderados), horas posibles]
            [$andresSerenata, 2, 6, ['Cumpleaños', 'Cumpleaños', 'Cumpleaños', 'Aniversario', 'Aniversario', 'Boda'], [1, 1, 1, 1.5]],
            [$andresClase, 1, 4, ['Otro'], [1, 2, 2]],
            [$andinosShow, 1, 3, ['Bar / restaurante', 'Bar / restaurante', 'Corporativo', 'Corporativo', 'Cumpleaños'], [3]],
            [$trioBoda, 0, 2, ['Boda'], [2]],
            [$trioSerenata, 0, 2, ['Aniversario', 'Cumpleaños'], [1]],
        ];
        foreach ($extra as [$servicio, $factor]) {
            $tipo = $servicio->tipo->nombre;
            $planes[] = match ($tipo) {
                'Serenata' => [$servicio, 0, (int) round(5 * $factor), ['Cumpleaños', 'Aniversario', 'Boda'], [1]],
                'Show en vivo' => [$servicio, 0, max(1, (int) round(3 * $factor)), ['Bar / restaurante', 'Corporativo', 'Cumpleaños'], [$servicio->duracion_horas]],
                'Ceremonia de boda' => [$servicio, 0, max(1, (int) round(2 * $factor)), ['Boda'], [$servicio->duracion_horas]],
                default => [$servicio, 0, (int) round(4 * $factor), ['Otro'], [1, 2]],
            };
        }

        $mes = now()->startOfMonth()->subMonths(14);
        $limite = now()->startOfMonth()->subDay();
        while ($mes->lte($limite)) {
            $temporada = in_array($mes->month, [12, 5, 6]) ? 1 : 0; // diciembre y temporada de bodas
            foreach ($planes as [$servicio, $min, $max, $eventos, $horas]) {
                $n = mt_rand($min, $max + $temporada);
                for ($i = 0; $i < $n; $i++) {
                    $this->realizada($servicio, $this->fechaEnMes($mes), $this->eventoDeTemporada($eventos, $mes->month), (float) $horas[array_rand($horas)]);
                }
            }
            // Días que Andrés bloqueó a mano (viajes, descanso) en los que también lo buscaron.
            foreach (range(1, mt_rand(0, 2)) as $k) {
                if ($k === 0) {
                    continue;
                }
                $fechaBloqueo = $this->fechaEnMes($mes);
                \App\Models\SolicitudPerdida::create([
                    'servicio_id' => $andresSerenata->id,
                    'cliente_id' => $this->clientes[mt_rand(0, count($this->clientes) - 1)]->id,
                    'tipo_evento_id' => $this->tiposEvento[['Cumpleaños', 'Aniversario'][mt_rand(0, 1)]],
                    'fecha_evento' => $fechaBloqueo->toDateString(),
                    'hora_inicio' => $fechaBloqueo->format('H:i'),
                    'horas' => 1,
                    'monto_estimado' => $andresSerenata->precio_base,
                    'motivo' => 'bloqueo',
                ]);
            }
            $mes->addMonth();
        }

        /* ---------- Contrataciones en curso (para probar el flujo) ---------- */
        $agenda = app(AgendaService::class);
        $carlos = $this->clientes[1];
        $lucia = $this->clientes[2];
        $ana = $this->clientes[4];
        $bar = $this->clientes[5];

        // Por responder
        $this->svc->solicitar($maria, $trioBoda, $this->datos($this->dia(12), '16:00', 2, 'Boda', 'Hacienda La Carriona, Sangolquí'),
            $this->ids(['Vasija de barro', 'Bésame mucho', 'Sombras', 'Cuando calienta el sol']));
        $this->svc->solicitar($carlos, $andresSerenata, $this->datos($this->dia(6), '20:00', 1, 'Cumpleaños', 'Av. República de El Salvador N34-120'),
            $this->ids(['Sabor a mí', 'El aguacate']));

        // Aceptada: María debe pagar el anticipo
        $c = $this->svc->solicitar($maria, $andresSerenata, $this->datos($this->dia(26), '19:00', 1, 'Aniversario', 'Cumbayá, calle Francisco de Orellana'),
            $this->ids(['Contigo aprendí', 'Perfidia']));
        $this->svc->responder($c, true);

        // Confirmada a futuro
        $c = $this->svc->solicitar($bar, $andinosShow, $this->datos($this->dia(18), '21:00', 3, 'Bar / restaurante', '', 'Bar La Esquina Andina'),
            $this->ids(['El cóndor pasa', 'Vivir mi vida', 'Lamento boliviano']));
        $this->svc->responder($c, true);
        $this->svc->pagarAnticipo($c, 'transferencia');

        $c = $this->svc->solicitar($lucia, $andresSerenata, $this->datos($this->dia(22), '19:30', 1, 'Aniversario', 'Conocoto, barrio La Moya'),
            $this->ids(['Bésame mucho']));
        $this->svc->responder($c, true);
        $this->svc->pagarAnticipo($c, 'tarjeta');

        // Confirmada ya ocurrida (ayer): María puede pagar el saldo y Andrés marcarla como realizada
        $c = Contratacion::create([
            'cliente_id' => $maria->id, 'servicio_id' => $andresSerenata->id, 'tipo_evento_id' => $this->tiposEvento['Cumpleaños'],
            'ciudad_id' => $this->ciudades['Quito'], 'fecha_evento' => $this->dia(-1), 'hora_inicio' => '19:30', 'horas' => 1,
            'local_id' => $this->datos('', '', 1, 'Cumpleaños', '', 'Peña Bohemia Quiteña')['local_id'],
            'direccion' => 'La Ronda, calle Juan de Dios Morales', 'monto_total' => 80, 'comision' => 4, 'estado' => Estado::Confirmada,
        ]);
        $c->canciones()->attach($this->ids(['Vasija de barro', 'Sombras']));
        $c->pagos()->create(['tipo' => 'anticipo', 'monto' => $c->montoAnticipo(), 'metodo' => 'tarjeta', 'pagado_en' => now()->subDays(12)]);
        $agenda->bloquear($c);

        // Cancelada y rechazada
        $c = $this->svc->solicitar($ana, $andresSerenata, $this->datos($this->dia(33), '17:00', 1, 'Cumpleaños', 'Tumbaco'), []);
        $this->svc->cancelar($c);
        $c = $this->svc->solicitar($this->clientes[7], $andresClase, $this->datos($this->dia(8), '10:00', 2, 'Otro', 'Online'), []);
        $this->svc->responder($c, false);

        // Propuestas de músicos a la Peña El Chagra: una pendiente y una rechazada.
        $propuestas = app(\App\Services\PropuestaLocalService::class);
        $chagra = Local::where('nombre', self::LOCAL_CON_CUENTA)->first();
        foreach ([['Bolero de Barrio', 10, 'Noche de boleros para parejas, dos horas.'], ['Camila Pop', 15, 'Pop acústico para un viernes.']] as $i => [$nombre, $dias, $mensaje]) {
            $m = Musico::where('nombre_artistico', $nombre)->first();
            $p = $propuestas->proponer($m, $chagra, [
                'servicio_id' => $m->servicios()->value('id'), 'tipo_evento_id' => $this->tiposEvento['Bar / restaurante'],
                'fecha_evento' => $this->dia($dias), 'hora_inicio' => '21:00', 'horas' => 2, 'mensaje' => $mensaje,
            ]);
            if ($i === 1) {
                $propuestas->rechazar($p, 'Esa noche ya tenemos programación; escríbenos para el próximo mes.');
            }
        }

        // Avisos de ejemplo (campana): solicitudes por responder de Andrés, la aceptada de María y las propuestas del local.
        $avisos = app(\App\Services\Notificador::class);
        Contratacion::deMusico($andres)->where('estado', Estado::Solicitada->value)->get()->each(fn ($c) => $avisos->solicitudNueva($c));
        Contratacion::where('cliente_id', $maria->id)->where('estado', Estado::Aceptada->value)->get()->each(fn ($c) => $avisos->solicitudRespondida($c, true));
        $chagra->propuestas()->get()->each(fn ($p) => $p->estado === \App\Models\PropuestaLocal::PENDIENTE ? $avisos->propuestaNueva($p) : $avisos->propuestaRespondida($p));

        // Bloqueo manual
        $andres->bloqueos()->create(['inicio' => $this->dia(9).' 00:00:00', 'fin' => $this->dia(9).' 23:59:59', 'motivo' => 'Viaje a Cuenca']);
    }

    /* ======================= helpers ======================= */

    /** Instrumentos de ejemplo según el género principal del músico. */
    private function instrumentos(Musico $musico, string $genero, int $anios): void
    {
        $porGenero = [
            'Música andina' => ['Charango', 'Quena', 'Zampoña'], 'Sanjuanito' => ['Guitarra', 'Charango', 'Bombo'],
            'Pasillo' => ['Requinto', 'Guitarra', 'Voz'], 'Bolero' => ['Requinto', 'Guitarra', 'Voz'],
            'Balada' => ['Voz', 'Piano', 'Guitarra'], 'Salsa' => ['Percusión', 'Trompeta', 'Piano'],
            'Rock en español' => ['Guitarra', 'Bajo', 'Batería'], 'Pop' => ['Voz', 'Teclado', 'Guitarra'],
            'Jazz' => ['Saxofón', 'Piano', 'Bajo'], 'Mariachi' => ['Trompeta', 'Violín', 'Voz'],
            'Cumbia' => ['Acordeón', 'Percusión', 'Teclado'], 'Música clásica' => ['Violín', 'Piano', 'Voz'],
        ];
        $niveles = ['avanzado', 'intermedio', 'basico'];
        foreach (array_slice($porGenero[$genero] ?? ['Guitarra', 'Voz'], 0, mt_rand(1, 3)) as $i => $nombre) {
            $musico->instrumentos()->create([
                'nombre' => $nombre,
                'nivel' => $niveles[min($i, 2)],
                'anios' => max(1, $anios - $i * mt_rand(1, 4)),
            ]);
        }
    }

    private function musico(string $nombre, ?string $email, string $genero, string $ciudad, int $anios, bool $verificado, array $otrosGeneros, ?string $bio = null): Musico
    {
        $user = User::create([
            'name' => $nombre,
            'email' => $email ?? $this->slug($nombre).'@musico.test',
            'password' => 'password',
            'rol' => 'musico',
            'telefono' => '09'.mt_rand(10000000, 99999999),
        ]);

        $musico = Musico::create([
            'user_id' => $user->id,
            'ciudad_id' => $this->ciudades[$ciudad],
            'genero_principal_id' => $this->generos[$genero],
            'cedula' => $this->cedula(),
            'nombre_artistico' => $nombre,
            'biografia' => $bio ?? "Músico de {$genero} en {$ciudad} con {$anios} años de experiencia.",
            'anios_experiencia' => $anios,
            'verificado' => $verificado,
        ]);
        $musico->generos()->sync(array_unique(array_map(fn ($g) => $this->generos[$g], [$genero, ...$otrosGeneros])));
        $this->instrumentos($musico, $genero, $anios);

        return $musico;
    }

    private function banda(string $nombre, Musico $lider, string $genero, string $ciudad, array $integrantes, string $descripcion): Banda
    {
        $banda = Banda::create([
            'lider_id' => $lider->id,
            'genero_id' => $this->generos[$genero],
            'ciudad_id' => $this->ciudades[$ciudad],
            'nombre' => $nombre,
            'descripcion' => $descripcion,
        ]);
        foreach ($integrantes as [$musico, $instrumento, $porcentaje]) {
            $banda->integrantes()->attach($musico->id, ['instrumento' => $instrumento, 'porcentaje_pago' => $porcentaje]);
        }

        return $banda;
    }

    private function servicio(?Musico $musico, ?Banda $banda, string $tipo, string $nombre, float $precio, float $horas, ?string $descripcion = null): Servicio
    {
        $servicio = Servicio::create([
            'musico_id' => $musico?->id,
            'banda_id' => $banda?->id,
            'tipo_servicio_id' => $this->tiposServicio[$tipo],
            'nombre' => $nombre,
            'descripcion' => $descripcion,
            'precio_base' => $precio,
            'duracion_horas' => $horas,
            'activo' => true,
        ]);

        return $servicio->load(['tipo', 'musico', 'banda.integrantes']);
    }

    private function repertorio(Musico|Banda $duenio, array $titulos): void
    {
        $duenio->repertorio()->syncWithoutDetaching($this->ids($titulos));
    }

    private function ids(array $titulos): array
    {
        return array_map(fn ($t) => $this->canciones[$t]->id, $titulos);
    }

    private function azar(array $lista, int $n): array
    {
        shuffle($lista);

        return array_slice($lista, 0, $n);
    }

    private function datos(string $fecha, string $hora, float $horas, string $evento, string $direccion, ?string $local = null): array
    {
        $l = $local ? collect($this->locales)->flatten(1)->firstWhere('modelo.nombre', $local)['modelo'] : null;

        return [
            'tipo_evento_id' => $this->tiposEvento[$evento],
            'ciudad_id' => $this->ciudades['Quito'],
            'local_id' => $l?->id,
            'fecha_evento' => $fecha,
            'hora_inicio' => $hora,
            'horas' => $horas,
            'direccion' => $l?->direccion ?? $direccion,
        ];
    }

    /* ---------- Locales ---------- */

    /** Locales de demostración: [ciudad, nombre, tipo, dirección, capacidad, géneros que suelen sonar ahí]. */
    private const LOCALES = [
        ['Quito', 'Peña Bohemia Quiteña', 'Peña', 'La Ronda, calle Juan de Dios Morales', 120, ['Pasillo', 'Música andina', 'Bolero']],
        ['Quito', 'Peña El Chagra', 'Peña', 'Guápulo, calle Camino de Orellana', 90, ['Música andina', 'Sanjuanito', 'Pasillo']],
        ['Quito', 'Bar La Esquina Andina', 'Bar', 'La Floresta, calle Ruiz de Castilla', 80, ['Música andina', 'Rock en español']],
        ['Quito', 'Jazz Café Carolina', 'Café cultural', 'Av. República y Diego de Almagro', 60, ['Jazz', 'Balada', 'Bolero']],
        ['Quito', 'Rooftop Cumbre', 'Bar', 'La Mariscal, calle Foch', 150, ['Rock en español', 'Pop', 'Salsa']],
        ['Quito', 'Hotel Mirador del Pichincha', 'Hotel', 'Av. 12 de Octubre y Cordero', 300, ['Música andina', 'Bolero', 'Pasillo', 'Jazz']],
        ['Quito', 'Restaurante Los Arrieros', 'Restaurante', 'Cumbayá, Av. Pampite', 120, ['Música andina', 'Mariachi', 'Bolero']],
        ['Quito', 'Salón Jardín Imperial', 'Salón de eventos', 'Tumbaco, vía Interoceánica', 400, ['Bolero', 'Pasillo', 'Balada', 'Mariachi']],
        ['Quito', 'Salsoteca Mitad del Mundo', 'Discoteca', 'La Mariscal, calle Calama', 250, ['Salsa', 'Cumbia']],
        ['Guayaquil', 'Malecón Bar', 'Bar', 'Malecón Simón Bolívar', 150, ['Salsa', 'Balada', 'Pop']],
        ['Guayaquil', 'Salsoteca El Puerto', 'Discoteca', 'Urdesa, Av. Víctor Emilio Estrada', 300, ['Salsa', 'Cumbia']],
        ['Guayaquil', 'Hotel Río Guayas', 'Hotel', 'Av. 9 de Octubre', 350, ['Balada', 'Bolero', 'Jazz']],
        ['Cuenca', 'Peña El Barranco', 'Peña', 'Calle Larga', 100, ['Pasillo', 'Música andina', 'Rock en español']],
        ['Cuenca', 'Café Tomebamba', 'Café cultural', 'Centro histórico, calle Presidente Córdova', 50, ['Jazz', 'Pasillo']],
        ['Loja', 'Teatro Lojano de la Música', 'Teatro', 'Calle Bolívar', 500, ['Jazz', 'Música clásica', 'Pasillo']],
        ['Ambato', 'Bar La Cumbia Ambateña', 'Bar', 'Av. Cevallos', 120, ['Cumbia']],
        ['Manta', 'Hotel Puerto Manta', 'Hotel', 'Malecón de Manta', 200, ['Bolero', 'Balada']],
    ];

    /** Locales donde Andrés nunca ha tocado en la demo: su género tiene demanda ahí y deben aparecer como recomendados. */
    private const SIN_ANDRES = ['Peña El Chagra', 'Hotel Mirador del Pichincha'];

    /** Local de la cuenta principal de dueño en la demo (local@musiconecta.test). */
    private const LOCAL_CON_CUENTA = 'Peña El Chagra';

    /** Tipos de local donde ocurre cada tipo de evento y probabilidad de que el evento sea en un local registrado. */
    private const LOCAL_POR_EVENTO = [
        'Bar / restaurante' => [['Bar', 'Peña', 'Restaurante', 'Café cultural', 'Discoteca'], 100],
        'Corporativo' => [['Hotel', 'Salón de eventos', 'Restaurante', 'Teatro'], 75],
        'Boda' => [['Salón de eventos', 'Hotel', 'Restaurante'], 70],
        'Aniversario' => [['Restaurante', 'Hotel', 'Peña'], 40],
        'Cumpleaños' => [['Restaurante', 'Bar', 'Peña', 'Salón de eventos'], 30],
    ];

    /** @var array<int, array<int, array{modelo: Local, afines: int[]}>> locales por ciudad */
    private array $locales = [];

    private ?int $andresId = null;

    private function crearLocales(): void
    {
        $duenos = ['Patricio Endara', 'Mariana Coronel', 'Jorge Salvador', 'Rocío Benalcázar', 'Esteban Moncayo', 'Lucía Arteaga',
            'Andrés Viteri', 'Carmen Proaño', 'Diego Montúfar', 'Isabel Larrea', 'Fabián Ordóñez', 'Gabriela Peñaherrera',
            'Hugo Cárdenas', 'Silvia Torres', 'Raúl Espinosa', 'Teresa Vallejo', 'Marcelo Andrade'];

        foreach (self::LOCALES as $i => [$ciudad, $nombre, $tipo, $direccion, $capacidad, $generos]) {
            $local = Local::create([
                'ciudad_id' => $this->ciudades[$ciudad],
                'nombre' => $nombre,
                'tipo' => $tipo,
                'direccion' => $direccion,
                'capacidad' => $capacidad,
                'dueno_nombre' => $duenos[$i % count($duenos)],
                'dueno_telefono' => '09'.mt_rand(10000000, 99999999),
                'dueno_email' => $this->slug($nombre).'@locales.test',
            ]);
            // Cada dueño tiene su cuenta (correo del local, contraseña "password"): recibe propuestas y contrata para su local.
            // La Peña El Chagra usa la cuenta principal de la demo: local@musiconecta.test.
            $email = $nombre === self::LOCAL_CON_CUENTA ? 'local@musiconecta.test' : $local->dueno_email;
            $dueno = User::create(['name' => $local->dueno_nombre, 'email' => $email, 'password' => 'password',
                'rol' => 'local', 'telefono' => $local->dueno_telefono]);
            $local->update(['user_id' => $dueno->id, 'dueno_email' => $email]);
            $this->locales[$this->ciudades[$ciudad]][] = [
                'modelo' => $local,
                'afines' => array_map(fn ($g) => $this->generos[$g], $generos),
            ];
        }
    }

    /**
     * Asistentes de una tocada: un local afín al género se llena más (≈ 80 %) que uno que no lo es (≈ 50 %);
     * diciembre suma público y Andrés convoca un poco más que el promedio. Nunca supera la capacidad.
     */
    private function asistencia(Servicio $servicio, Local $local, int $ciudadId, \Carbon\CarbonInterface $fecha): int
    {
        $genero = $servicio->esDeBanda() ? $servicio->banda->genero_id : $servicio->musico->genero_principal_id;
        $afin = collect($this->locales[$ciudadId] ?? [])->first(fn ($l) => $l['modelo']->id === $local->id)['afines'] ?? [];

        $ocupacion = (in_array($genero, $afin, true) ? 0.78 : 0.50) + mt_rand(-20, 18) / 100;
        $ocupacion += $fecha->month === 12 ? 0.06 : 0;
        // Viernes y sábado llenan más; lunes y martes, menos. La noche convoca más que el mediodía.
        $ocupacion += [1 => -0.10, 2 => -0.10, 3 => -0.04, 4 => 0.0, 5 => 0.10, 6 => 0.12, 7 => 0.02][$fecha->dayOfWeekIso];
        $ocupacion += $fecha->hour >= 20 ? 0.05 : ($fecha->hour <= 15 ? -0.08 : 0);
        $ocupacion += ($this->andresId && $servicio->participantes()->has($this->andresId)) ? 0.07 : 0;
        $ocupacion = max(0.15, min(1.0, $ocupacion));

        return (int) round($local->capacidad * $ocupacion);
    }

    /** Elige un local de la ciudad según el tipo de evento, con más peso para los locales afines al género. */
    private function elegirLocal(Servicio $servicio, int $ciudadId, string $evento): ?Local
    {
        [$tipos, $probabilidad] = self::LOCAL_POR_EVENTO[$evento] ?? [[], 0];
        if (! $tipos || mt_rand(1, 100) > $probabilidad) {
            return null;
        }

        $genero = $servicio->esDeBanda() ? $servicio->banda->genero_id : $servicio->musico->genero_principal_id;
        $tocaAndres = $this->andresId && $servicio->participantes()->has($this->andresId);

        $candidatos = collect($this->locales[$ciudadId] ?? [])
            ->filter(fn ($l) => in_array($l['modelo']->tipo, $tipos, true))
            ->reject(fn ($l) => $tocaAndres && in_array($l['modelo']->nombre, self::SIN_ANDRES, true))
            ->values();
        if ($candidatos->isEmpty()) {
            return null;
        }

        $pesos = $candidatos->map(fn ($l) => in_array($genero, $l['afines'], true) ? 12 : 1)->all();
        $tiro = mt_rand(1, array_sum($pesos));
        foreach ($pesos as $i => $peso) {
            if (($tiro -= $peso) <= 0) {
                return $candidatos[$i]['modelo'];
            }
        }

        return $candidatos->last()['modelo'];
    }

    /** Servicios de cada proveedor (para generar pedidos perdidos de cualquiera de sus servicios). */
    private array $serviciosProveedor = [];

    /**
     * Demanda no atendida: mientras el proveedor tocaba, otro cliente quiso contratarlo a la misma hora.
     * Es más frecuente viernes, sábado y en diciembre; Andrés es más buscado.
     */
    private function quizasPerdida(Servicio $servicio, Contratacion $ocupante, \Carbon\CarbonInterface $fecha, bool $tocaAndres): void
    {
        $p = [1 => 4, 2 => 4, 3 => 6, 4 => 9, 5 => 26, 6 => 32, 7 => 12][$fecha->dayOfWeekIso] + ($fecha->month === 12 ? 12 : 0);
        if (mt_rand(1, 100) > ($tocaAndres ? (int) round($p * 1.5) : $p)) {
            return;
        }

        $clave = $servicio->esDeBanda() ? 'b'.$servicio->banda_id : 'm'.$servicio->musico_id;
        $lista = $this->serviciosProveedor[$clave] ??= Servicio::with('tipo')
            ->where($servicio->esDeBanda() ? 'banda_id' : 'musico_id', $servicio->esDeBanda() ? $servicio->banda_id : $servicio->musico_id)
            ->get()->all();
        $otro = $lista[array_rand($lista)];
        $evento = match ($otro->tipo->nombre) {
            'Ceremonia de boda' => 'Boda',
            'Show en vivo' => ['Bar / restaurante', 'Corporativo'][mt_rand(0, 1)],
            'Clase particular' => 'Otro',
            default => ['Cumpleaños', 'Aniversario'][mt_rand(0, 1)],
        };

        \App\Models\SolicitudPerdida::create([
            'servicio_id' => $otro->id,
            'cliente_id' => $this->clientes[mt_rand(0, count($this->clientes) - 1)]->id,
            'tipo_evento_id' => $this->tiposEvento[$evento],
            'fecha_evento' => $fecha->toDateString(),
            'hora_inicio' => $fecha->format('H:i'),
            'horas' => $otro->duracion_horas,
            'monto_estimado' => $otro->precio_base,
            'motivo' => 'contratacion',
            'ocupado_por_contratacion_id' => $ocupante->id,
        ]);
    }

    /** Día del mes con más peso para jueves a domingo, y una hora de inicio típica. */
    private function fechaEnMes(\Carbon\CarbonInterface $mes): \Carbon\CarbonInterface
    {
        $pesos = [1 => 1, 2 => 1, 3 => 2, 4 => 3, 5 => 5, 6 => 6, 7 => 3];
        $dias = [];
        for ($d = 1; $d <= $mes->daysInMonth; $d++) {
            $dias = [...$dias, ...array_fill(0, $pesos[$mes->copy()->day($d)->dayOfWeekIso], $d)];
        }

        return $mes->copy()->day($dias[array_rand($dias)])->setTime([12, 15, 17, 19, 20, 21][mt_rand(0, 5)], [0, 30][mt_rand(0, 1)]);
    }

    /** Estacionalidad: bodas en mayo-junio y diciembre; eventos corporativos en diciembre. */
    private function eventoDeTemporada(array $eventos, int $mes): string
    {
        if (in_array('Boda', $eventos, true) && in_array($mes, [5, 6], true) && mt_rand(1, 100) <= 45) {
            return 'Boda';
        }
        if (in_array('Corporativo', $eventos, true) && $mes === 12 && mt_rand(1, 100) <= 55) {
            return 'Corporativo';
        }
        if (in_array('Cumpleaños', $eventos, true) && in_array($mes, [1, 2], true) && mt_rand(1, 100) <= 30) {
            return 'Cumpleaños';
        }

        return $eventos[array_rand($eventos)];
    }

    /**
     * Crea una contratación del historial. La mayoría termina realizada (con canciones, pagos, reparto y a veces reseña);
     * algunas fueron rechazadas por el músico o canceladas por el cliente. Guarda cuándo se pidió y cuándo se respondió.
     */
    private function realizada(Servicio $servicio, \Carbon\CarbonInterface $fecha, string $evento, float $horas): void
    {
        $monto = $servicio->cotizar($horas);
        $ciudadId = $servicio->esDeBanda() ? $servicio->banda->ciudad_id : $servicio->musico->ciudad_id;
        $tocaAndres = $this->andresId && $servicio->participantes()->has($this->andresId);

        // Cliente: cada proveedor tiene unos pocos clientes fieles (más en el caso de Andrés); el resto, cualquiera.
        $clave = $servicio->esDeBanda() ? 'b'.$servicio->banda_id : 'm'.$servicio->musico_id;
        $this->fieles[$clave] ??= array_rand($this->clientes, $tocaAndres ? 8 : 4);
        $cliente = mt_rand(1, 100) <= ($tocaAndres ? 38 : 22)
            ? $this->clientes[$this->fieles[$clave][array_rand($this->fieles[$clave])]]
            : $this->clientes[mt_rand(0, count($this->clientes) - 1)];

        // Cuándo se pidió y cuánto tardó el músico en responder (Andrés responde más rápido).
        $pedida = $fecha->copy()->subDays(mt_rand(10, 45))->setTime(mt_rand(8, 22), mt_rand(0, 59));
        $respondida = $pedida->copy()->addMinutes($tocaAndres ? mt_rand(30, 20 * 60) : mt_rand(90, 72 * 60));

        // Desenlace: rechazada por el músico o cancelada por el cliente (cancela más si el músico tardó en responder).
        $tardo = $pedida->diffInHours($respondida) >= 24;
        $tiro = mt_rand(1, 100);
        $estado = match (true) {
            $tiro <= ($tocaAndres ? 4 : 10) => Estado::Rechazada,
            $tiro <= ($tocaAndres ? 4 : 10) + ($tardo ? 15 : 4) => Estado::Cancelada,
            default => Estado::Realizada,
        };
        if ($estado !== Estado::Realizada) {
            Contratacion::forceCreate([
                'cliente_id' => $cliente->id, 'servicio_id' => $servicio->id, 'tipo_evento_id' => $this->tiposEvento[$evento],
                'ciudad_id' => $ciudadId, 'fecha_evento' => $fecha->toDateString(), 'hora_inicio' => $fecha->format('H:i'),
                'horas' => $horas, 'direccion' => 'Dirección del evento', 'monto_total' => $monto,
                'comision' => round($monto * config('musiconecta.comision'), 2), 'estado' => $estado,
                // Algunas cancelaciones ocurren antes de que el músico responda.
                'respondida_en' => $estado === Estado::Cancelada && mt_rand(0, 1) ? null : $respondida,
                'created_at' => $pedida, 'updated_at' => $respondida,
            ]);

            return;
        }

        $local = $this->elegirLocal($servicio, $ciudadId, $evento);

        $c = Contratacion::forceCreate([
            'created_at' => $pedida,
            'updated_at' => $fecha,
            'respondida_en' => $respondida,
            'cliente_id' => $cliente->id,
            'servicio_id' => $servicio->id,
            'tipo_evento_id' => $this->tiposEvento[$evento],
            'ciudad_id' => $ciudadId,
            'local_id' => $local?->id,
            'asistentes' => $local ? $this->asistencia($servicio, $local, $ciudadId, $fecha) : null,
            'fecha_evento' => $fecha->toDateString(),
            'hora_inicio' => $fecha->format('H:i'),
            'horas' => $horas,
            'direccion' => $local?->direccion ?? 'Dirección del evento',
            'monto_total' => $monto,
            'comision' => round($monto * config('musiconecta.comision'), 2),
            'estado' => Estado::Realizada,
        ]);
        $c->setRelation('servicio', $servicio);

        // Canciones: las primeras del repertorio son las más pedidas (sesgo cuadrático).
        if ($servicio->tipo->nombre !== 'Clase particular') {
            $repertorio = $this->repertorioCache[$servicio->id] ??= $this->repertorioOrdenado($servicio);
            if ($repertorio->isNotEmpty()) {
                $elegidas = [];
                // Los clientes piden entre las 10 más conocidas: el resto del repertorio queda "sin pedir".
                $tam = min(10, $repertorio->count());
                $cuantas = mt_rand(2, min(5, $tam));
                for ($i = 0; $i < $cuantas * 3 && count($elegidas) < $cuantas; $i++) {
                    $idx = (int) floor(pow(mt_rand() / mt_getrandmax(), 2) * $tam);
                    $elegidas[$repertorio[$idx]] = true;
                }
                $c->canciones()->attach(array_keys($elegidas));
            }
        }

        $c->pagos()->createMany([
            ['tipo' => 'anticipo', 'monto' => $c->montoAnticipo(), 'metodo' => 'tarjeta', 'pagado_en' => $fecha->copy()->subDays(mt_rand(5, 25))],
            ['tipo' => 'saldo', 'monto' => $c->montoSaldo(), 'metodo' => ['tarjeta', 'transferencia', 'efectivo'][mt_rand(0, 2)], 'pagado_en' => $fecha->copy()->addHours(3)],
        ]);

        $this->svc->repartir($c);
        $this->quizasPerdida($servicio, $c, $fecha, $tocaAndres);

        if (mt_rand(1, 100) <= 70) {
            // La calificación sube cuando el local estuvo lleno y en bodas; baja en eventos corporativos y con poco público.
            $nota = 4.0 + mt_rand(-80, 80) / 100 + ($tocaAndres ? 0.2 : 0)
                + ($local && $c->asistentes !== null ? ($c->asistentes / $local->capacidad - 0.75) * 3.2 : 0)
                + match ($evento) { 'Boda' => 0.25, 'Corporativo' => -0.35, default => 0 };
            $puntos = (int) max(3, min(5, round($nota)));
            $comentarios = [5 => ['¡Excelente! Todos quedaron encantados.', 'Muy puntuales y profesionales.', 'Superó nuestras expectativas.'],
                4 => ['Muy buen show, lo recomiendo.', 'Gran repertorio, llegó un poco tarde.'], 3 => ['Cumplió, aunque el sonido pudo ser mejor.']];
            $c->resena()->create(['puntuacion' => $puntos, 'comentario' => $comentarios[$puntos][array_rand($comentarios[$puntos])]]);
        }
    }

    /** Repertorio con un orden fijo de popularidad (Vasija de barro y Bésame mucho primero si están). */
    private function repertorioOrdenado(Servicio $servicio): Collection
    {
        $populares = ['Vasija de barro', 'Bésame mucho', 'Sombras', 'Vivir mi vida', 'El aguacate', 'Perfidia', 'Cuando calienta el sol', 'El cóndor pasa'];
        $ids = $servicio->repertorioDisponible()->pluck('titulo', 'id');

        return $ids->sortBy(fn ($titulo) => ($p = array_search($titulo, $populares)) === false ? 100 + mt_rand(0, 50) : $p)
            ->keys()->values();
    }

    /** Cédula ecuatoriana válida (provincia 17 = Pichincha) con su dígito verificador módulo 10. */
    private function cedula(): string
    {
        do {
            $nueve = '17'.mt_rand(0, 5).str_pad((string) mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
            $cedula = $nueve.\App\Rules\CedulaEcuatoriana::digitoVerificador($nueve);
        } while (Musico::where('cedula', $cedula)->exists());

        return $cedula;
    }

    /** Fecha (Y-m-d) relativa a hoy. */
    private function dia(int $dias): string
    {
        return now()->addDays($dias)->toDateString();
    }

    private function slug(string $texto): string
    {
        return str($texto)->ascii()->lower()->replace(['.', ' '], ['', '.'])->replace('..', '.')->value();
    }
}
