# Convenciones de desarrollo de SIGER

## 1. Autorización (rutas, menú y Livewire)

- **Rutas (`routes/web.php`):** proteger con `->can('viewAny', Modelo::class)` (o `view`/`create` según corresponda), usando Policies en `app/Policies/`.
- **Livewire:** invocar `Gate::authorize(...)` en `mount()`, `render()` y en cada acción que modifique estado.
- **Menú (`config/siger.php`):** todos los módulos usan `'permisos' => ['<modulo>.ver']` alineados con `PermisosHelpDeskSeeder`.

## 2. Paginación

- Usar `App\Support\WindowedPaginator::paginate($query, (int) config('siger.paginacion.por_pagina', 12))` en todos los listados.
- El tamaño de página estándar se centraliza en `config/siger.php` (`paginacion.por_pagina`).

## 3. Formato de fechas y componentes Blade de UI

- Fechas sin hora: `\App\Support\Formato::fecha($valor)` (`d/m/Y`).
- Fechas con hora (general): `\App\Support\Formato::fechaHora($valor)` (`d/m/Y H:i`).
- Fechas de auditoría (con segundos): `\App\Support\Formato::fechaHoraAuditoria($valor)` (`d/m/Y H:i:s`).
- Componentes reutilizables en `resources/views/components/siger/`:
  - Alertas de retroalimentación: `<x-siger.mensajes :exito="$mensajeExito" :error="$mensajeError" />`
  - Paginación: `<x-siger.paginacion :items="$registros" />`
  - Indicadores KPI: `<x-siger.kpi-card label="..." :value="$total" color="siger|emerald|cyan|amber|slate|siger-accent" />`
  - Etiquetas de estado: `<x-siger.estado-badge :clave="$clave" :etiqueta="$nombre" />`
  - Campos de formulario: `<x-siger.select>` y `<x-siger.textarea>` (centralizan estilos y estado deshabilitado).

## 4. Auditoría

- El modelo oficial de `activity_log` es `App\Models\RegistroBitacora` (configurado en `config/activitylog.php`).
- Los registros de bitácora son inalterables; las pruebas consultan `RegistroBitacora::where(...)`.

## 5. Validación, normalización y pruebas

- Reglas y validaciones reutilizables de dominio se ubican en `app/Support/Reglas/` (por ejemplo `ReglasPartida::base()` y `ReglasPartida::validarTipoServicioYCantidad()`).
- Los helpers compartidos de normalización (`textoOpcional`, `enteroOpcional`) viven en el trait `App\Services\Concerns\NormalizaEntrada`.
- Ejecutar estilo y pruebas dentro de Docker:
  - `./vendor/bin/pint --test`
  - `composer test` (suite principal en SQLite `:memory:`)
  - `composer test:policies` (`tests/phpunit-policies.xml` en MySQL)
  - `composer test:all` (ambas suites)
