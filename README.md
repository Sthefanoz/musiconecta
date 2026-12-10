# 🎸 MusiConecta

Plataforma web para contratar músicos solistas y bandas, con un **panel de análisis comparativo** que le muestra a cada músico cuánto gana, con qué servicios, en qué forma de trabajo (solista o banda), con qué repertorio, en qué tipo de evento y cómo se ubica frente a los músicos de su género.

> Proyecto de **ISWZ3101 – Ingeniería Web (UDLA)** · Sthefano Zambrano
> Laravel 13 (MVC) · PHP 8.3 · SQLite · Blade · Sass (SCSS) · Tailwind CSS 4 · Chart.js

**Demo en línea:** https://musiconecta.onrender.com
_(plan gratuito de Render: si el servicio estaba dormido, la primera carga tarda ~50 s)_

---

## Contenido

1. [Cuentas de prueba](#cuentas-de-prueba)
2. [Instalación local](#instalación-local)
3. [La administración que alimenta el Core](#la-administración-que-alimenta-el-core)
4. [Validación en back-end de un dato sensible: la cédula](#validación-en-back-end-de-un-dato-sensible-la-cédula)
5. [Dropdown dependiente Provincia → Ciudad](#dropdown-dependiente-provincia--ciudad)
6. [El Core: comparativas](#el-core-comparativas)
7. [Arquitectura MVC](#arquitectura-mvc)
8. [Modelo de datos](#modelo-de-datos)
9. [Pruebas](#pruebas)
---

## Cuentas de prueba

Contraseña de todas: `password`

| Rol | Correo | Qué ver |
|---|---|---|
| Administrador | `admin@musiconecta.test` | Músicos, canciones, ciudades, catálogos, comisión por mes |
| Músico | `andres@musiconecta.test` | **Mi panel** (Core), solicitudes, agenda, bandas, repertorio |
| Cliente | `maria@musiconecta.test` | Buscar músicos, solicitar, pagar anticipo/saldo, reseñar |

El seeder genera 14 meses de historial (≈2.500 contrataciones, 32 músicos, 2 bandas) con fechas relativas al día en que se ejecuta.

## Instalación local

Requisitos: PHP 8.3 (extensiones `pdo_sqlite`, `mbstring`, `intl`), Composer 2, Node 20+.

```bash
git clone https://github.com/Sthefanoz/musiconecta.git
cd musiconecta
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed   # crea database/database.sqlite con datos de demostración
npm run build
php artisan serve                  # http://127.0.0.1:8000
```

## La administración que alimenta el Core

El Core compara a cada músico con **los músicos de su mismo género principal y ciudad**, y reparte el ingreso de cada contratación **entre los estilos de las canciones pedidas**. Por eso el administrador gestiona exactamente esos datos:

| Módulo (rol administrador) | Ruta | Cómo alimenta al Core |
|---|---|---|
| **Músicos** (CRUD + verificación; solo se eliminan si no tienen historial) | `/admin/musicos` | Género principal + ciudad definen el grupo de comparación (comparativa *g*). La cédula identifica a quién se le paga cada reparto. |
| **Locales** (CRUD, con Provincia → Ciudad) | `/admin/locales` | Cada contratación registra el local donde se tocó; su **aforo** (obligatorio) permite medir la ocupación y guarda los **datos del dueño** (nombre, teléfono y correo, validados en el servidor) que el músico ve en sus recomendaciones. Alimenta las comparativas *Dónde tocar* (*h*) y *Éxito de las tocadas* (*i*). |
| **Canciones** (CRUD) | `/admin/canciones` | El estilo de cada canción reparte el ingreso en la comparativa *Repertorio solicitado* (*e*). Muestra cuántas veces se pidió cada una. |
| **Ciudades** (CRUD, ligadas a provincia) | `/admin/ciudades` | Segmentan la comparación con el género. |
| **Catálogos**: géneros, provincias, tipos de servicio, tipos de evento | `/admin/catalogos/{catálogo}` | Agrupan las comparativas *c* (servicio) y *f* (tipo de evento). |
| **Resumen** | `/admin` | Comisión ganada por la plataforma por mes y músicos con más contrataciones. |

Todas las rutas están protegidas por el middleware `rol:admin` (`app/Http/Middleware/VerificarRol.php`).

## Validación en back-end de un dato sensible: la cédula

La **cédula** del músico es el dato sensible del Core: identifica a la persona que recibe su parte del pago en cada contratación (`repartos`). Se valida **en el servidor, antes de grabar**, aunque el navegador no ejecute JavaScript (el formulario usa `novalidate`):

- Regla propia `app/Rules/CedulaEcuatoriana.php`:
  - exactamente 10 dígitos;
  - código de provincia 01–24 (o 30);
  - tercer dígito menor que 6 (persona natural);
  - **dígito verificador** con el algoritmo **módulo 10** (coeficientes 2,1,2,1,…; si el producto es > 9 se resta 9).
- Debe ser **única** (`Rule::unique('musicos','cedula')`) y la columna tiene índice `UNIQUE` en la base.
- Se normaliza (sin espacios ni guiones) antes de validar.
- Se aplica en `Admin\MusicoController` y en el perfil del propio músico (`Musico\PerfilController`).

Otro dato validado en el servidor: la **asistencia** de una tocada (`Musico\SolicitudController` y `ContratacionService::marcarRealizada`). Es obligatoria si la tocada fue en un local registrado y no puede ser negativa ni superar la capacidad del local.

Pruebas: `tests/Feature/AdminTest.php` envía cédulas inválidas directamente al servidor y comprueba que **no se graba nada**.

## Dropdown dependiente Provincia → Ciudad

Ninguna clave foránea se escribe a mano. Para la ciudad (que depende de la provincia):

1. El formulario muestra un `<select>` de **provincias**.
2. Al elegir una, `resources/js/app.js` (`iniciarUbicacion`) llama a
   `GET /ubicacion/provincias/{provincia}/ciudades` (`UbicacionController`) y recarga el `<select>` de **ciudades** solo con las de esa provincia.
3. En el servidor, `app/Support/Ubicacion.php` vuelve a comprobar que la ciudad **pertenezca** a la provincia (`Rule::exists('ciudades')->where('provincia_id', …)`), por si alguien manipula el formulario.

En la solicitud de contratación hay además un segundo nivel, **Ciudad → Local**: al cambiar la ciudad se cargan sus locales (`GET /ubicacion/ciudades/{ciudad}/locales`) y el servidor rechaza un local de otra ciudad.

El componente (`resources/views/partials/ubicacion.blade.php`) se reutiliza en: alta/edición de músicos (admin), perfil del músico, bandas y solicitud de contratación. El resto de relaciones (género, estilo, tipo de servicio, tipo de evento, provincia de una ciudad) también se eligen con dropdowns.

## El Core: comparativas

`app/Services/ReporteMusicoService.php` — sobre las contrataciones **realizadas** dentro del rango de fechas:

| | Comparativa | Cálculo |
|---|---|---|
| a | Filtrado | Solo estado `realizada` en el rango |
| b | Ingreso neto | IN = M − c·M (c = 5 %); solista 100 %, banda IN·qᵢ/100 (Σqᵢ = 100) |
| c | Ingresos por mes y servicio | Suma por mes/servicio y variación (Iₘ − Iₘ₋₁)/Iₘ₋₁·100 |
| d | Solista vs. banda | Total, n_f, P_f = total/n_f, H_f = total/Σhoras |
| e | Repertorio solicitado | Ingreso del estilo = IN·s_{k,e}/s_k; ranking, canciones pedidas que faltan en el repertorio y canciones del repertorio que nadie pide |
| f | Tipo de evento | Cantidad, ingreso, promedio y participación |
| g | Comparación con su género | Promedio del grupo, diferencia %, posición (% que ganó menos) y percentil 75 |
| h | Dónde has tocado | Locales de su ciudad donde tocó en el período: veces, aforo, géneros que suenan, % de su género, pago y tendencia; géneros por mes y mezcla por local |
| i | Éxito de las tocadas | Ocupación = asistentes ÷ capacidad del local × 100. Tus tocadas vs. tu género vs. todos los géneros, por mes y por local; % de llenos (≥ 90 %) y género que más llena cada local |
| j | Tu precio vs. el mercado | Precio por hora de cada servicio vs. servicios del mismo tipo, forma (solista/banda), género y ciudad: promedio, rango, diferencia %, posición y demanda; recomendación (subir, bajar, justificado, en línea) |
| k | Temporada alta y baja | Índice estacional por tipo de evento = contrataciones del mes ÷ promedio mensual (alta ≥ 1,25, baja ≤ 0,75), vs. tu propio índice; meses flojos y oportunidades |
| l | Tasa de aceptación | Cómo terminan las solicitudes (realizadas, en curso, rechazadas, canceladas, por responder) y tiempo de respuesta (`respondida_en` − `created_at`) vs. tu género; cancelaciones según se responda en menos o más de 24 h |
| m | Mejor día y horario (página Locales) | Ocupación (asistentes ÷ aforo), tocadas y pago por día de la semana × franja horaria para el género elegido; mejores momentos |
| n | Clientes que repiten | Tasa de recontratación (clientes con ≥ 2 contrataciones) vs. tu género, contrataciones e ingreso por cliente, % de ingresos de clientes fieles, concentración de los 3 mejores y top 5 |
| o | Reputación | Calificación promedio vs. tu género, distribución de estrellas, por tipo de evento, servicio y local; ocupación de las tocadas de 5 ★ vs. las de menos |
| p | Proyección de ingresos | Próximos 3 meses: confirmado (aceptadas/confirmadas) vs. estimado = promedio mensual de 12 meses × índice del mismo mes del año anterior; cuánto falta y ≈ cuántas tocadas |
| q | Demanda no atendida y precio dinámico | Dato nuevo `solicitudes_perdidas` (el cliente intenta contratar en una fecha ocupada o pulsa *Registrar mi interés*). Ingreso perdido, saturación por día = perdidos ÷ (realizadas + perdidos), costo de oportunidad (pedidos mejor pagados que lo que ocupaba la agenda) y **precio dinámico**: ajuste = 1 + saturación × 0,6 (máx. +30 %, con ≥ 10 pedidos) o −10 % en días flojos; próximas fechas calientes libres |
| r | ¿Qué formación rinde más? | Solista / dúo / trío / cuarteto en la ciudad: precio por hora del conjunto e **ingreso por integrante por hora** (neto ÷ horas ÷ integrantes), público, calificación y matriz evento × formación (celdas con ≥ 3 contrataciones). **Regresión log-lineal** ln(precio/h) = a + b·integrantes (mínimos cuadrados, con R²): cuánto sube el precio con cada integrante extra. Compara lo que el músico recibe por hora en cada una de sus formaciones con el mercado |

Cada comparativa termina con una **conclusión en lenguaje natural**.

**Comparar locales** (`/musico/locales`, `app/Services/ReporteLocalesService.php`): página aparte con el **% de match** del músico con cada local: su perfil sale de sus **últimas 20 tocadas** (P = % de cada género); afinidad = Σ min(P_g, Q_g) con la mezcla de géneros del local (Q); éxito = ocupación del local con esos géneros (asistentes ÷ aforo); **match = 70 % · afinidad + 30 % · éxito**. Recomienda los locales con match ≥ 50 % donde aún no ha tocado, con aforo y **contacto del dueño**. Además el músico elige el **género a comparar** (por defecto el suyo; para ese género se muestran contrataciones, presencia, ocupación y pago en cada local), una ciudad (Provincia → Ciudad), un rango de fechas y hasta 5 locales para verlos **lado a lado**: contrataciones, ocupación (asistentes ÷ capacidad), asistentes promedio, % de llenos, pago promedio por evento, género que más suena, presencia de su género y veces que tocó ahí. Incluye contrataciones y ocupación por mes, pago por local, mezcla de géneros, ranking de todos los locales de la ciudad y una conclusión (el más activo, el que más se llena, el que mejor paga y el mejor para su género). El flujo de contratación (`ContratacionService`) y la disponibilidad (`AgendaService`) generan los datos que el Core analiza.

## Arquitectura MVC

```
app/
├── Models/            Modelo: Musico, Banda, Servicio, Contratacion, Reparto, Pago, Resena,
│                      BloqueoAgenda, Cancion, Genero, Provincia, Ciudad, TipoServicio, TipoEvento
├── Enums/             Rol, EstadoContratacion (transiciones permitidas)
├── Services/          Lógica del Core: ContratacionService, AgendaService, ReporteMusicoService
├── Rules/             CedulaEcuatoriana
├── Support/           Ubicacion (reglas Provincia → Ciudad)
├── Http/Controllers/  Controlador: público, Musico/*, Admin/*
├── Http/Requests/     SolicitarContratacionRequest
└── Http/Middleware/   VerificarRol, PerfilMusicoCompleto
resources/views/       Vista: Blade + Tailwind (utilidades)
resources/scss/        Estilos Sass: _variables (tokens), _mixins, _componentes (card, btn, tabla, input, tab...)
database/              Migraciones y seeders
```

## Modelo de datos

`users` · `musicos` (con `cedula` única) · `musico_genero` · `bandas` · `banda_musico` (instrumento, porcentaje) · `canciones` · `repertorio` · `servicios` · `contrataciones` · `contratacion_cancion` · `repartos` · `pagos` · `resenas` · `bloqueos_agenda` · `solicitudes_perdidas` (demanda no atendida: servicio, cliente, fecha, monto y qué ocupaba la agenda) · `locales` (→ ciudad; las contrataciones tienen `local_id` opcional) · catálogos `generos`, `provincias`, `ciudades` (→ provincia), `tipos_servicio`, `tipos_evento`.

Reglas de negocio: comisión 5 %, anticipo 30 % (`config/musiconecta.php`); flujo solicitada → aceptada → confirmada → realizada; la solicitud solo se registra si todos los integrantes están disponibles; los porcentajes de una banda deben sumar 100 %; pagos simulados.

## Pruebas

```bash
php artisan test
```

42 pruebas / 315 aserciones: reparto de banda, disponibilidad, transiciones, fórmulas del Core, percentil, cédula (módulo 10, duplicada, sin JS), Provincia → Ciudad, CRUD del admin y recorrido de todas las pantallas por rol.
