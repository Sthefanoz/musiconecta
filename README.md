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
7. [Apartado del local: propuestas y contrataciones](#apartado-del-local-propuestas-y-contrataciones)
8. [Notificaciones](#notificaciones)
9. [Arquitectura MVC](#arquitectura-mvc)
10. [Modelo de datos](#modelo-de-datos)
11. [Pruebas](#pruebas)
---

## Cuentas de prueba

Contraseña de todas: `password`

| Rol | Correo | Qué ver |
|---|---|---|
| Administrador | `admin@musiconecta.test` | Músicos, canciones, ciudades, catálogos, comisión por mes |
| Músico | `andres@musiconecta.test` | **Mi panel** (Core), solicitudes, agenda, bandas, repertorio |
| Cliente | `maria@musiconecta.test` | Buscar músicos, solicitar, pagar anticipo/saldo, reseñar |
| Dueño de local | `local@musiconecta.test` | **Mi local** (Peña El Chagra): aceptar o rechazar propuestas de músicos, contratar músicos para su local |

Cada local de la demo tiene además su propia cuenta de dueño: el correo que aparece como contacto (por ejemplo `pena.el.barranco@locales.test`), con la misma contraseña.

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
  - exactamente **10 dígitos numéricos** (ni letras ni más o menos dígitos).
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
| s | Ingresos por día de la semana | Por día d (lunes … domingo): contrataciones n_d, ingreso I_d = Σ parte neta, promedio P_d = I_d ÷ n_d, **ingreso por hora** H_d = I_d ÷ Σ horas y participación Part_d = I_d ÷ I_total × 100. Se compara su Part_d con la de los músicos de **su género y ciudad**: cuánto de su trabajo cae de viernes a domingo frente a su grupo y el día entre semana donde el grupo trabaja ≥ 5 puntos más que él (**oportunidad**) |

Cada comparativa termina con una **conclusión en lenguaje natural**.

**Comparar locales** (`/musico/locales`, `app/Services/ReporteLocalesService.php`): página aparte con el **% de match** del músico con cada local: su perfil sale de sus **últimas 20 tocadas** (P = % de cada género); afinidad = Σ min(P_g, Q_g) con la mezcla de géneros del local (Q); éxito = ocupación del local con esos géneros (asistentes ÷ aforo); **match = 70 % · afinidad + 30 % · éxito**. Recomienda los locales con match ≥ 50 % donde aún no ha tocado, con aforo y **contacto del dueño**. Además el músico elige el **género a comparar** (por defecto el suyo; para ese género se muestran contrataciones, presencia, ocupación y pago en cada local), una ciudad (Provincia → Ciudad), un rango de fechas y hasta 5 locales para verlos **lado a lado**: contrataciones, ocupación (asistentes ÷ capacidad), asistentes promedio, % de llenos, pago promedio por evento, género que más suena, presencia de su género y veces que tocó ahí. Incluye contrataciones y ocupación por mes, pago por local, mezcla de géneros, ranking de todos los locales de la ciudad y una conclusión (el más activo, el que más se llena, el que mejor paga y el mejor para su género). El flujo de contratación (`ContratacionService`) y la disponibilidad (`AgendaService`) generan los datos que el Core analiza.

## Apartado del local: propuestas y contrataciones

El dueño de un local tiene su propio rol (`local`) y su panel en `/local`. Se registra en **Registrarse → Tengo un local** y da de alta su local: nombre, tipo, Provincia → Ciudad, dirección y aforo, validados en el servidor. Su nombre y correo de contacto salen de su cuenta.

La relación funciona **en los dos sentidos**:

| Quién inicia | Cómo | Qué pasa |
|---|---|---|
| **El músico** propone tocar en un local | En **Locales** (comparativa "Dónde tocar"), botón **Proponer tocar aquí** en cada local (si el local aún no tiene cuenta, se indica el contacto del dueño). Elige servicio (suyo o de una banda que lidera), tipo de evento, fecha, hora, horas y un mensaje. | El servidor verifica que el servicio sea suyo, que la fecha sea futura y que su agenda esté libre. La propuesta queda **pendiente** y el músico la sigue en **Solicitudes → Propuestas a locales** (puede retirarla). |
| **El local** responde | En **Mi local**, botones **Aceptar / Rechazar**. | Al aceptar se crea la **contratación ya aceptada**: el local es el cliente y el lugar del evento, y se bloquea la agenda del músico. Luego el local paga el anticipo y sigue el flujo normal (saldo, realizada con asistencia, reparto). Al rechazar puede dejar un motivo. |
| **El local** contrata a un músico | Desde la búsqueda o el perfil del músico, botón **Contratar para mi local**. | Es el flujo de contratación normal, pero el servidor **fija el local, la ciudad y la dirección** del dueño aunque el formulario envíe otros valores. |

Las tocadas en el local entran al Core como cualquier contratación (`local_id`, asistencia y aforo), así que alimentan "Dónde tocar" y "Éxito de las tocadas". Código: `app/Services/PropuestaLocalService.php`, `app/Http/Controllers/Local/*`, `Musico\PropuestaController` y la tabla `propuestas_local`.

## Módulo: mis instrumentos

Cada músico registra en **Mi perfil ▸ Instrumentos** (`/musico/instrumentos`) los instrumentos que toca, su nivel (básico, intermedio o avanzado) y los años que lleva tocándolos; se muestran en su **perfil público**. El servidor valida el nombre (normalizado, único **por músico**), que el nivel sea uno de los permitidos y los años entre 0 y 80; solo el dueño puede eliminar un instrumento (403 para los demás). Código: migración `create_instrumentos_table`, modelo `Instrumento` (relación `Musico::instrumentos()`), `Musico\InstrumentoController` y la vista `musico/instrumentos.blade.php`.

## Búsqueda, filtros y exportación a Excel y PDF

- **Administrador → Contrataciones** (`/admin/contrataciones`): todas las contrataciones con **búsqueda** (cliente, correo, músico, banda o servicio), **filtros** por estado, Provincia → Ciudad (el mismo dropdown dependiente) y rango de fechas, **orden** (fecha o monto) y **paginación** de 20 en 20 que conserva los filtros. Muestra los totales del conjunto filtrado (cantidad, monto, comisión, neto y conteo por estado). Los filtros se validan en el servidor (la ciudad debe pertenecer a la provincia, el estado debe existir, "hasta" ≥ "desde"). Botones **⬇ Excel (CSV)** y **⬇ PDF** que exportan exactamente lo filtrado.
- **Músico → Mi panel**: **⬇ Mis ingresos (Excel)** (una fila por contratación realizada del rango con lo que recibió) y **⬇ Reporte PDF** (indicadores, ingresos por mes, servicio, tipo de evento y día de la semana, y la conclusión de las 16 comparativas).
- El CSV va en UTF-8 con BOM y separado por `;` con coma decimal, para que Excel en español lo abra directo con tildes (`app/Support/Csv.php`). El PDF se genera con `barryvdh/laravel-dompdf` desde vistas Blade (`resources/views/pdf/`); el del admin incluye hasta 300 filas (los totales sí cubren todo) y para el listado completo está el Excel.

## Notificaciones

Cada usuario tiene una **campana** en la barra superior con el número de avisos sin leer y la página `/notificaciones`. Al abrir un aviso se marca como leído y lleva a la contratación o a la propuesta. Se guardan con las notificaciones de Laravel (canal `database`, tabla `notifications`; clase `app/Notifications/Aviso.php`). Quién recibe cada aviso lo decide `app/Services/Notificador.php`:

| Evento | Recibe el aviso |
|---|---|
| Nueva solicitud de contratación | El músico (o todos los integrantes de la banda) |
| Solicitud aceptada / rechazada | El cliente (o el local que contrató) |
| Anticipo pagado, saldo pagado, contratación cancelada | Los músicos |
| Contratación realizada | El cliente (para reseñar) y cada músico, con el monto de su reparto |
| Nueva reseña | Los músicos |
| Propuesta enviada / retirada | El dueño del local |
| Propuesta aceptada / rechazada | El músico |

## Arquitectura MVC

```
app/
├── Models/            Modelo: Musico, Banda, Servicio, Contratacion, Reparto, Pago, Resena,
│                      BloqueoAgenda, Cancion, Genero, Provincia, Ciudad, TipoServicio, TipoEvento
├── Enums/             Rol, EstadoContratacion (transiciones permitidas)
├── Services/          Lógica del Core: ContratacionService, AgendaService, ReporteMusicoService, PropuestaLocalService
├── Rules/             CedulaEcuatoriana
├── Support/           Ubicacion (reglas Provincia → Ciudad)
├── Http/Controllers/  Controlador: público, Musico/*, Local/*, Admin/*
├── Http/Requests/     SolicitarContratacionRequest
└── Http/Middleware/   VerificarRol, PerfilMusicoCompleto
resources/views/       Vista: Blade + Tailwind (utilidades)
resources/scss/        Estilos Sass: _variables (tokens), _mixins, _componentes (card, btn, tabla, input, tab...)
database/              Migraciones y seeders
```

## Modelo de datos

![Diagrama entidad-relación](docs/diagrama-base-de-datos.png)

_Diagrama completo (23 tablas, columnas, PK/FK y relaciones): [`docs/diagrama-base-de-datos.png`](docs/diagrama-base-de-datos.png) · versión vectorial [`.svg`](docs/diagrama-base-de-datos.svg)._

`users` · `musicos` (con `cedula` única) · `musico_genero` · `bandas` · `banda_musico` (instrumento, porcentaje) · `canciones` · `repertorio` · `servicios` · `contrataciones` · `contratacion_cancion` · `repartos` · `pagos` · `resenas` · `bloqueos_agenda` · `solicitudes_perdidas` (demanda no atendida: servicio, cliente, fecha, monto y qué ocupaba la agenda) · `locales` (→ ciudad y → cuenta del dueño `user_id`; las contrataciones tienen `local_id` opcional) · `propuestas_local` (músico → local: servicio, fecha, hora, horas, mensaje, estado y la contratación creada al aceptar) · catálogos `generos`, `provincias`, `ciudades` (→ provincia), `tipos_servicio`, `tipos_evento`.

Reglas de negocio: comisión 5 %, anticipo 30 % (`config/musiconecta.php`); flujo solicitada → aceptada → confirmada → realizada; la solicitud solo se registra si todos los integrantes están disponibles; los porcentajes de una banda deben sumar 100 %; pagos simulados.

## Pruebas

```bash
php artisan test
```

62 pruebas / 517 aserciones: reparto de banda, disponibilidad, transiciones, fórmulas del Core, percentil, cédula (10 dígitos, duplicada, sin JS), Provincia → Ciudad, CRUD del admin, propuestas músico ↔ local (aceptar, rechazar, retirar, permisos y agenda), notificaciones de cada paso, módulo de instrumentos (validación, duplicados, permisos), ingresos por día de la semana, filtros/paginación del listado de contrataciones, exportación CSV y PDF (contenido, filtros y permisos) y recorrido de todas las pantallas por rol.
