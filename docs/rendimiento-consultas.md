# Medición y optimización de consultas

Medición del 15 de diciembre de 2026 en PHP 8.4.28 dentro de Docker.

MySQL tenía 55 usuarios y ningún expediente, partida ni solicitud de materiales.
Por eso la comparación usa datos sintéticos en SQLite `:memory:`. No representa
los tiempos de MySQL con carga institucional; no se modificaron sus datos.

## Resultados

Cada valor es la mediana de cinco ejecuciones después de un calentamiento. SQL es
la suma de los tiempos registrados por Laravel; PHP incluye la ejecución de la
prueba y el render, sin navegador ni red. Las aserciones comprueban cantidad de
consultas y resultados, no umbrales de tiempo dependientes del equipo.

| Escenario | Consultas antes → después | SQL antes → después (ms) | PHP antes → después (ms) |
| --- | ---: | ---: | ---: |
| Detalle: Jefe RM, 2 partidas visibles y 25 SG ocultas | 44 → 15 | 3.09 → 0.65 | 313.40 → 230.97 |
| Materiales: Dirección, 12 solicitudes enviadas | 45 → 8 | 2.30 → 0.67 | 346.56 → 325.96 |
| Materiales: Jefe, 12 borradores propios | 56 → 7 | 3.80 → 0.68 | 468.07 → 359.13 |

El detalle se mide con `Livewire::test`; materiales, con solicitudes HTTP de prueba.
La comparación válida es antes/después dentro de cada escenario.

## Cambios

- El detalle filtra las partidas autorizadas en SQL con `PartidaService`, en lugar
  de cargar todas y consultar su visibilidad una por una. Con 2 partidas visibles
  ejecuta las mismas 15 consultas al agregar 25 partidas ocultas.
- Materiales prepara los botones con permisos y relaciones ya cargadas. El
  listado mantiene 8 consultas para Dirección y 7 para Jefe tanto con 1 como con
  12 solicitudes. Las operaciones siguen autorizándose con Gates y Policies en
  el servidor. Las pruebas comparan los botones con las Policies.
- Los listados omiten relaciones innecesarias. Usuarios consulta únicamente las
  columnas utilizadas; catálogos carga las opciones de usuarios al abrir el
  modal. En la prueba de datos del catálogo operativo, cerrar el modal evita
  dos consultas (3 frente a 5 con el modal abierto).
- Los resúmenes de los listados agrupan sus contadores y reutilizan los estados
  cargados en lugar de consultar cada indicador por separado.
- La paginación conserva el total correcto al solicitar una página fuera de
  rango y mantiene la consulta original sin `LIMIT` ni `OFFSET` añadidos.

No se añadieron paquetes ni se cambiaron índices, migraciones, estados o reglas
de operación. El benchmark del detalle usa partidas turnadas: los botones de
edición de partidas visibles sin folio todavía pasan por su Policy por fila.

## Archivos

Actualizados:

- `app/Livewire/Expedientes/DetalleExpediente.php`
- `app/Livewire/Expedientes/ListadoExpedientes.php`
- `app/Livewire/Materiales/GestionSolicitudesMateriales.php`
- `app/Livewire/Partidas/ListadoPartidas.php`
- `app/Livewire/Catalogos/GestionCatalogos.php`
- `app/Livewire/Usuarios/GestionUsuarios.php`
- `resources/views/livewire/materiales/gestion-solicitudes-materiales.blade.php`
- `app/Support/WindowedPaginator.php`
- `tests/Feature/CatalogosTest.php`
- `tests/Feature/UsuariosTest.php`
- `tests/Feature/WindowedPaginatorTest.php`

Creados:

- `tests/Concerns/MeasuresQueries.php`
- `tests/Feature/RendimientoExpedientesTest.php`
- `tests/Feature/RendimientoMaterialesTest.php`
- `docs/rendimiento-consultas.md`

## Verificación

- Rendimiento y paginación: 8 pruebas y 360 aserciones, sin fallos.
- Flujos relacionados: 52 pruebas y 410 aserciones, sin fallos; 14 pruebas de
  Policies se omitieron porque requieren MySQL y la ejecución usó SQLite.
- Sintaxis PHP 8.4 y revisión de formato Pint: correctas en los 12 archivos PHP
  de esta optimización revisados.
- MySQL conservó los mismos conteos de registros al terminar las pruebas.

## Repetir las mediciones

Desde la raíz del proyecto, con Docker activo:

```powershell
docker compose exec -T -e APP_ENV=testing -e APP_CONFIG_CACHE=/tmp/siger-queries-no-config-cache.php -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e DB_URL= -e CACHE_STORE=array -e SESSION_DRIVER=array -e HELPDESK_BENCHMARK=1 app php vendor/bin/phpunit --do-not-cache-result --filter 'RendimientoExpedientesTest|RendimientoMaterialesTest|WindowedPaginatorTest'
```

Las variables aplican solo al proceso de pruebas. El esquema y los datos se
generan exclusivamente en memoria. `APP_CONFIG_CACHE` apunta a una ruta
inexistente para evitar reutilizar la configuración cacheada de MySQL.
La salida JSON incluye `queries`, `sql_ms`, `elapsed_ms` y el motor utilizado.

La siguiente medición con datos reales deberá usar MySQL, los mismos filtros,
roles y volumen de registros, y revisar los planes de ejecución antes de decidir
si hacen falta índices adicionales.
