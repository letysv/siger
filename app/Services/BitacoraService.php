<?php

namespace App\Services;

use App\Models\Area;
use App\Models\ConsecutivoFolio;
use App\Models\Departamento;
use App\Models\Estado;
use App\Models\HistorialDevolucion;
use App\Models\HistorialSolicitudMaterial;
use App\Models\HistorialTurnado;
use App\Models\Operativo;
use App\Models\OperativoPartida;
use App\Models\Partida;
use App\Models\RegistroBitacora;
use App\Models\RegistroOperativo;
use App\Models\Servicio;
use App\Models\ServicioAcuse;
use App\Models\ServicioArchivo;
use App\Models\ServicioFolio;
use App\Models\SolicitudMaterial;
use App\Models\TipoServicio;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Throwable;

/**
 * Consulta y formateo de la bitácora inalterable de auditoría (RF-020).
 */
class BitacoraService
{
    /** @var list<string> */
    private const CLAVES_OCULTAS = [
        'ruta',
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
    ];

    /** @var array<int, string>|null */
    private ?array $estadosPorId = null;

    /** @var array<int, string>|null */
    private ?array $departamentosPorId = null;

    /** @var array<int, string>|null */
    private ?array $areasPorId = null;

    /**
     * @param  array{buscar?: string, log_name?: string, event?: string, causer_id?: string|int|null, fecha_desde?: string, fecha_hasta?: string}  $filtros
     * @return Builder<RegistroBitacora>
     */
    public function queryFiltrada(array $filtros = []): Builder
    {
        $buscar = trim((string) ($filtros['buscar'] ?? ''));
        $logName = trim((string) ($filtros['log_name'] ?? ''));
        $event = trim((string) ($filtros['event'] ?? ''));
        $causerId = $filtros['causer_id'] ?? null;
        $fechaDesde = trim((string) ($filtros['fecha_desde'] ?? ''));
        $fechaHasta = trim((string) ($filtros['fecha_hasta'] ?? ''));

        return RegistroBitacora::query()
            ->with(['causer'])
            ->when($buscar !== '', function (Builder $query) use ($buscar): void {
                $query->where(function (Builder $sub) use ($buscar): void {
                    $sub->where('description', 'like', "%{$buscar}%")
                        ->orWhereHasMorph('causer', [User::class], function (Builder $causer) use ($buscar): void {
                            $causer->where('name', 'like', "%{$buscar}%")
                                ->orWhere('username', 'like', "%{$buscar}%");
                        });
                });
            })
            ->when($logName !== '', fn (Builder $q) => $q->where('log_name', $logName))
            ->when($event === 'manual', fn (Builder $q) => $q->whereNull('event'))
            ->when($event !== '' && $event !== 'manual', fn (Builder $q) => $q->where('event', $event))
            ->when(is_numeric($causerId), function (Builder $q) use ($causerId): void {
                $q->where('causer_type', User::class)
                    ->where('causer_id', (int) $causerId);
            })
            ->when($fechaDesde !== '', function (Builder $q) use ($fechaDesde): void {
                $desde = $this->parsearFecha($fechaDesde)?->startOfDay();
                if ($desde !== null) {
                    $q->where('created_at', '>=', $desde);
                }
            })
            ->when($fechaHasta !== '', function (Builder $q) use ($fechaHasta): void {
                $hasta = $this->parsearFecha($fechaHasta)?->endOfDay();
                if ($hasta !== null) {
                    $q->where('created_at', '<=', $hasta);
                }
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function detalle(int $id): ?RegistroBitacora
    {
        return RegistroBitacora::with(['causer', 'subject'])->find($id);
    }

    /**
     * @return array<string, string>
     */
    public function etiquetasModulos(): array
    {
        return [
            'autenticacion' => 'Autenticación',
            'expedientes' => 'Expedientes',
            'partidas' => 'Partidas',
            'folios' => 'Folios',
            'documentos' => 'Documentos',
            'asignaciones' => 'Asignaciones',
            'devoluciones' => 'Devoluciones',
            'conclusiones' => 'Conclusiones',
            'solicitudes_materiales' => 'Solicitudes de materiales',
            'catalogos' => 'Catálogos',
            'usuarios' => 'Usuarios',
            'default' => 'General',
        ];
    }

    public function etiquetaModulo(?string $logName): string
    {
        if ($logName === null || $logName === '') {
            return 'General';
        }

        return $this->etiquetasModulos()[$logName] ?? Str::headline($logName);
    }

    /**
     * @return array<string, string>
     */
    public function etiquetasEventos(): array
    {
        return [
            'created' => 'Alta',
            'updated' => 'Modificación',
            'deleted' => 'Eliminación',
            'manual' => 'Operación registrada',
        ];
    }

    public function etiquetaEvento(?string $event, string $description = ''): string
    {
        if ($event === null || $event === '') {
            return $description !== '' ? 'Operación registrada' : 'Sin evento';
        }

        return $this->etiquetasEventos()[$event] ?? Str::headline($event);
    }

    public function etiquetaEntidad(?string $subjectType): string
    {
        if ($subjectType === null || $subjectType === '') {
            return 'Sistema';
        }

        return match ($subjectType) {
            Servicio::class => 'Expediente',
            Partida::class => 'Partida',
            ServicioAcuse::class => 'Acuse',
            ServicioArchivo::class => 'Archivo',
            ServicioFolio::class => 'Folio',
            ConsecutivoFolio::class => 'Consecutivo de folio',
            OperativoPartida::class => 'Asignación operativa',
            HistorialTurnado::class => 'Turnado',
            HistorialDevolucion::class => 'Devolución',
            RegistroOperativo::class => 'Conclusión operativa',
            SolicitudMaterial::class => 'Solicitud de material',
            HistorialSolicitudMaterial::class => 'Historial de material',
            Area::class => 'Área',
            Departamento::class => 'Departamento',
            TipoServicio::class => 'Tipo de servicio',
            Operativo::class => 'Operativo',
            User::class => 'Usuario',
            default => class_basename($subjectType),
        };
    }

    /**
     * Extrae el diff legible (anterior vs nuevo) y propiedades adicionales, ocultando claves sensibles o internas.
     *
     * @return array{cambios: list<array{campo: string, anterior: string, nuevo: string}>, propiedades: array<string, string>}
     */
    public function formatearDetalle(RegistroBitacora $registro): array
    {
        $props = $registro->properties?->toArray() ?? [];
        $attributes = is_array($props['attributes'] ?? null) ? $props['attributes'] : [];
        $old = is_array($props['old'] ?? null) ? $props['old'] : [];

        $clavesCampos = array_values(array_unique(array_merge(array_keys($old), array_keys($attributes))));
        $cambios = [];

        foreach ($clavesCampos as $clave) {
            if (in_array((string) $clave, self::CLAVES_OCULTAS, true)) {
                continue;
            }

            $valorAnterior = array_key_exists($clave, $old) ? $this->formatearValor((string) $clave, $old[$clave]) : '—';
            $valorNuevo = array_key_exists($clave, $attributes) ? $this->formatearValor((string) $clave, $attributes[$clave]) : '—';

            $cambios[] = [
                'campo' => $this->etiquetaCampo((string) $clave),
                'anterior' => $valorAnterior,
                'nuevo' => $valorNuevo,
            ];
        }

        $extras = [];
        foreach ($props as $clave => $valor) {
            if (in_array((string) $clave, ['attributes', 'old'], true)
                || in_array((string) $clave, self::CLAVES_OCULTAS, true)) {
                continue;
            }

            $extras[$this->etiquetaCampo((string) $clave)] = $this->formatearValor((string) $clave, $valor);
        }

        return [
            'cambios' => $cambios,
            'propiedades' => $extras,
        ];
    }

    private function etiquetaCampo(string $clave): string
    {
        return match ($clave) {
            'estado_id' => 'Estado',
            'departamento_id' => 'Departamento',
            'area_solicitante_id' => 'Área solicitante',
            'ip' => 'Dirección IP',
            'user_agent' => 'Navegador',
            'guard' => 'Guard',
            'descarga' => 'Descarga',
            default => Str::headline($clave),
        };
    }

    private function formatearValor(string $clave, mixed $valor): string
    {
        if ($valor === null || $valor === '') {
            return '—';
        }

        if (is_bool($valor)) {
            return $valor ? 'Sí' : 'No';
        }

        if (is_numeric($valor)) {
            $id = (int) $valor;

            if ($clave === 'estado_id') {
                return $this->resolverEstado($id);
            }

            if ($clave === 'departamento_id') {
                return $this->resolverDepartamento($id);
            }

            if ($clave === 'area_solicitante_id') {
                return $this->resolverArea($id);
            }
        }

        if (is_array($valor)) {
            return json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '—';
        }

        return (string) $valor;
    }

    private function resolverEstado(int $id): string
    {
        if ($this->estadosPorId === null) {
            $this->estadosPorId = Estado::pluck('nombre', 'id')->all();
        }

        return $this->estadosPorId[$id] ?? "Estado #{$id}";
    }

    private function resolverDepartamento(int $id): string
    {
        if ($this->departamentosPorId === null) {
            $this->departamentosPorId = Departamento::pluck('nombre', 'id')->all();
        }

        return $this->departamentosPorId[$id] ?? "Departamento #{$id}";
    }

    private function resolverArea(int $id): string
    {
        if ($this->areasPorId === null) {
            $this->areasPorId = Area::pluck('nombre', 'id')->all();
        }

        return $this->areasPorId[$id] ?? "Área #{$id}";
    }

    private function parsearFecha(string $valor): ?Carbon
    {
        try {
            return Carbon::createFromFormat('Y-m-d', $valor) ?: null;
        } catch (Throwable) {
            return null;
        }
    }
}
