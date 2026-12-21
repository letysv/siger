<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Departamento;
use App\Models\Dependencia;
use App\Models\Estado;
use App\Models\Partida;
use App\Models\Servicio;
use App\Models\ServicioAcuse;
use App\Models\ServicioArchivo;
use App\Models\TipoServicio;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Lógica de negocio y consultas acotadas para expedientes y sus documentos (RF-007, RF-008, RF-009, RF-012, RF-013).
 */
class ExpedienteService
{
    private const DISCO_DOCUMENTOS = 'local';

    public function __construct(
        private readonly PartidaService $partidaService,
    ) {}

    /**
     * Consulta de expedientes filtrada estrictamente según el alcance de la Policy.
     *
     * @return Builder<Servicio>
     */
    public function queryVisiblesPara(User $usuario): Builder
    {
        if (! $usuario->activo || ! $usuario->checkPermissionTo('servicios.ver', 'web')) {
            return Servicio::query()->whereRaw('1 = 0');
        }

        if ($usuario->hasAnyRole(['Super usuario', 'Administrador'])) {
            return Servicio::query();
        }

        if ($usuario->esRecepcionCentral()) {
            return Servicio::query()->where(function (Builder $query) use ($usuario): void {
                $query->where('usuario_id', $usuario->id)
                    ->orWhereHas('partidas', fn (Builder $partidas) => $partidas->whereNull('departamento_id'));
            });
        }

        return Servicio::query()->whereHas('partidas', function (Builder $query) use ($usuario): void {
            $query->whereRaw('1 = 0');

            if ($usuario->departamento_id !== null
                && $usuario->hasAnyRole(['Jefe', 'Recepción/Coordinador'])) {
                $query->orWhere(function (Builder $deptQuery) use ($usuario): void {
                    $deptQuery->where('departamento_id', $usuario->departamento_id)
                        ->where(function (Builder $visibilidad) use ($usuario): void {
                            $visibilidad->whereNotNull('servicio_folio_id')
                                ->orWhereHas('estado', fn (Builder $e) => $e->where('clave', '!=', 'REGISTRADO'));

                            if ($usuario->hasRole('Recepción/Coordinador')) {
                                $visibilidad->orWhereHas('servicio', fn (Builder $s) => $s->where('es_via_rapida', true));
                            }
                        });
                });
            }

            if ($usuario->hasRole('Operativo')) {
                $query->orWhereHas('asignaciones', function (Builder $asignaciones) use ($usuario): void {
                    $asignaciones->where('activo', true)
                        ->whereNull('fecha_finalizacion')
                        ->whereHas('operativo', fn (Builder $op) => $op->where('user_id', $usuario->id));
                });
            }
        });
    }

    /**
     * Busca posibles duplicados por área solicitante, ejercicio y número de oficio (RF-012).
     *
     * @return Collection<int, Servicio>
     */
    public function buscarPosiblesDuplicados(?int $areaSolicitanteId, ?int $ejercicio, ?string $numeroOficio): Collection
    {
        $oficio = trim((string) ($numeroOficio ?? ''));
        if ($areaSolicitanteId === null || $ejercicio === null || $oficio === '') {
            return new Collection;
        }

        return Servicio::query()
            ->with(['areaSolicitante', 'estado'])
            ->where('area_solicitante_id', $areaSolicitanteId)
            ->where('ejercicio', $ejercicio)
            ->where('numero_oficio', $oficio)
            ->latest('fecha_recepcion')
            ->limit(5)
            ->get();
    }

    /**
     * Registra un expediente (servicios), su partida inicial (numero_partida = 1) y adjuntos PDF opcionales.
     * No genera folio departamental durante la recepción (RF-007 / RF-010).
     *
     * @param  array<int, UploadedFile>  $archivos
     */
    public function registrar(array $datos, User $usuario, array $archivos = [], ?UploadedFile $acuse = null): Servicio
    {
        Gate::forUser($usuario)->authorize('create', Servicio::class);

        $normalizados = $this->normalizarDatosExpediente($datos);
        $validados = $this->validarDatosExpediente($normalizados, $usuario);
        $this->validarArchivosAdjuntos($archivos, $acuse);

        $rutasGuardadas = [];

        try {
            return DB::transaction(function () use ($validados, $usuario, $archivos, $acuse, &$rutasGuardadas): Servicio {
                $estadoRegistrado = Estado::where('clave', 'REGISTRADO')->firstOrFail();
                $fechaRecepcion = Carbon::parse($validados['fecha_recepcion']);
                $ejercicio = (int) $fechaRecepcion->year;

                $servicio = Servicio::create([
                    'numero_oficio' => $validados['numero_oficio'],
                    'fecha_oficio' => $validados['fecha_oficio'],
                    'fecha_recepcion' => $fechaRecepcion,
                    'ejercicio' => $ejercicio,
                    'area_solicitante_id' => $validados['area_solicitante_id'],
                    'dependencia_id' => $validados['dependencia_id'],
                    'nombre_solicitante' => $validados['nombre_solicitante'],
                    'dirigido_a' => $validados['dirigido_a'],
                    'asunto' => $validados['asunto'],
                    'descripcion' => $validados['descripcion'],
                    'lugar_entrega' => $validados['lugar_entrega'],
                    'es_via_rapida' => $validados['es_via_rapida'],
                    'estado_id' => $estadoRegistrado->id,
                    'usuario_id' => $usuario->id,
                ]);

                foreach ($validados['partidas'] as $indice => $datosPartida) {
                    Partida::create([
                        'servicio_id' => $servicio->id,
                        'partida_origen_id' => null,
                        'numero_partida' => $indice + 1,
                        'servicio_folio_id' => null,
                        'tipo_servicio_id' => $datosPartida['tipo_servicio_id'],
                        'concepto' => $datosPartida['concepto'],
                        'cantidad_solicitada' => $datosPartida['cantidad_solicitada'],
                        'cantidad_atendida' => null,
                        'unidad_medida' => $datosPartida['unidad_medida'],
                        'departamento_id' => $datosPartida['departamento_id'],
                        'observaciones' => $datosPartida['observaciones'],
                        'lugar_entrega' => $datosPartida['lugar_entrega'] ?? $validados['lugar_entrega'],
                        'estado_id' => $estadoRegistrado->id,
                    ]);
                }

                foreach ($archivos as $archivo) {
                    $registro = $this->crearArchivoConNomenclatura($servicio, $archivo, $rutasGuardadas, $usuario);
                    unset($registro);
                }

                if ($acuse !== null) {
                    $this->crearAcuseConNomenclatura($servicio, $acuse, null, null, null, $rutasGuardadas, $usuario);
                }

                return $servicio->load(['areaSolicitante', 'dependencia', 'estado', 'partidas.departamento', 'partidas.tipoServicio', 'archivos', 'acuses']);
            });
        } catch (Throwable $exception) {
            foreach ($rutasGuardadas as $ruta) {
                Storage::disk(self::DISCO_DOCUMENTOS)->delete($ruta);
            }

            throw $exception;
        }
    }

    /**
     * Corrige metadatos de cabecera del oficio (servicios) por usuario autorizado, conservando auditoría (RF-007 / RF-020).
     */
    public function actualizarExpediente(Servicio $servicio, array $datos, User $usuario): Servicio
    {
        Gate::forUser($usuario)->authorize('update', $servicio);

        $normalizados = [
            'numero_oficio' => $this->textoOpcional($datos['numero_oficio'] ?? null),
            'fecha_oficio' => $this->textoOpcional($datos['fecha_oficio'] ?? null),
            'fecha_recepcion' => trim((string) ($datos['fecha_recepcion'] ?? '')),
            'area_solicitante_id' => $this->enteroOpcional($datos['area_solicitante_id'] ?? null),
            'dependencia_id' => $this->enteroOpcional($datos['dependencia_id'] ?? null),
            'nombre_solicitante' => trim((string) ($datos['nombre_solicitante'] ?? '')),
            'dirigido_a' => trim((string) ($datos['dirigido_a'] ?? '')),
            'asunto' => trim((string) ($datos['asunto'] ?? '')),
            'descripcion' => $this->textoOpcional($datos['descripcion'] ?? null),
            'lugar_entrega' => $this->textoOpcional($datos['lugar_entrega'] ?? null),
        ];

        $validados = Validator::make($normalizados, [
            'numero_oficio' => ['nullable', 'string', 'max:100'],
            'fecha_oficio' => ['nullable', 'date'],
            'fecha_recepcion' => ['required', 'date'],
            'area_solicitante_id' => ['required', 'integer', 'exists:cat_areas,id'],
            'dependencia_id' => ['nullable', 'integer', 'exists:cat_dependencias,id'],
            'nombre_solicitante' => ['required', 'string', 'max:255'],
            'dirigido_a' => ['required', 'string', 'max:255'],
            'asunto' => ['required', 'string', 'max:500'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
            'lugar_entrega' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $cambioArea = (int) $servicio->area_solicitante_id !== (int) $validados['area_solicitante_id'];
        if ($cambioArea) {
            $area = Area::findOrFail($validados['area_solicitante_id']);
            if (! $area->activo) {
                throw ValidationException::withMessages([
                    'area_solicitante_id' => 'El área solicitante seleccionada está inactiva.',
                ]);
            }
        }

        $this->validarDependenciaParaArea(
            $validados['area_solicitante_id'],
            $validados['dependencia_id'],
            (int) ($servicio->dependencia_id ?? 0) !== (int) ($validados['dependencia_id'] ?? 0)
        );

        return DB::transaction(function () use ($servicio, $validados, $usuario): Servicio {
            $bloqueado = Servicio::whereKey($servicio->getKey())->lockForUpdate()->firstOrFail();
            Gate::forUser($usuario)->authorize('update', $bloqueado);

            $fechaRecepcion = Carbon::parse($validados['fecha_recepcion']);

            $bloqueado->update([
                'numero_oficio' => $validados['numero_oficio'],
                'fecha_oficio' => $validados['fecha_oficio'],
                'fecha_recepcion' => $fechaRecepcion,
                'ejercicio' => (int) $fechaRecepcion->year,
                'area_solicitante_id' => $validados['area_solicitante_id'],
                'dependencia_id' => $validados['dependencia_id'],
                'nombre_solicitante' => $validados['nombre_solicitante'],
                'dirigido_a' => $validados['dirigido_a'],
                'asunto' => $validados['asunto'],
                'descripcion' => $validados['descripcion'],
                'lugar_entrega' => $validados['lugar_entrega'],
            ]);

            return $bloqueado->fresh(['areaSolicitante', 'dependencia', 'estado', 'usuario']);
        });
    }

    /**
     * Agrega una partida adicional a un expediente existente con bloqueo pesimista y recálculo RF-015.
     */
    public function agregarPartida(Servicio $servicio, array $datos, User $usuario): Partida
    {
        Gate::forUser($usuario)->authorize('create', [Partida::class, $servicio]);

        $validados = $this->validarDatosPartida($datos);

        return DB::transaction(function () use ($servicio, $validados): Partida {
            $expedienteBloqueado = Servicio::whereKey($servicio->getKey())->lockForUpdate()->firstOrFail();
            $estadoRegistrado = Estado::where('clave', 'REGISTRADO')->firstOrFail();
            $siguienteNumero = ((int) $expedienteBloqueado->partidas()->max('numero_partida')) + 1;

            $partida = Partida::create([
                'servicio_id' => $expedienteBloqueado->id,
                'partida_origen_id' => null,
                'numero_partida' => $siguienteNumero,
                'servicio_folio_id' => null,
                'tipo_servicio_id' => $validados['tipo_servicio_id'],
                'concepto' => $validados['concepto'],
                'cantidad_solicitada' => $validados['cantidad_solicitada'],
                'unidad_medida' => $validados['unidad_medida'],
                'departamento_id' => $validados['departamento_id'],
                'observaciones' => $validados['observaciones'],
                'lugar_entrega' => $validados['lugar_entrega'] ?? $expedienteBloqueado->lugar_entrega,
                'estado_id' => $estadoRegistrado->id,
            ]);

            $this->partidaService->recalcularEstadoExpediente($expedienteBloqueado);

            return $partida;
        });
    }

    /**
     * Permite completar o corregir una partida que todavía no ha sido turnada (RF-013 / RF-014).
     */
    public function actualizarPartidaPreparacion(Partida $partida, array $datos, User $usuario): Partida
    {
        Gate::forUser($usuario)->authorize('update', $partida);

        $validados = $this->validarDatosPartida($datos);

        if (! $usuario->hasAnyRole(['Super usuario', 'Administrador'])
            && $usuario->hasRole('Recepción/Coordinador')
            && ! $usuario->esRecepcionCentral()
            && $usuario->departamento_id !== null
            && $validados['departamento_id'] !== null
            && (int) $validados['departamento_id'] !== (int) $usuario->departamento_id) {
            throw ValidationException::withMessages([
                'departamento_id' => 'Solo puedes proponer tu departamento de adscripción.',
            ]);
        }

        return DB::transaction(function () use ($partida, $validados, $usuario): Partida {
            $partidaBloqueada = Partida::whereKey($partida->getKey())->lockForUpdate()->firstOrFail();
            Gate::forUser($usuario)->authorize('update', $partidaBloqueada);

            $partidaBloqueada->update([
                'tipo_servicio_id' => $validados['tipo_servicio_id'],
                'concepto' => $validados['concepto'],
                'cantidad_solicitada' => $validados['cantidad_solicitada'],
                'unidad_medida' => $validados['unidad_medida'],
                'departamento_id' => $validados['departamento_id'],
                'observaciones' => $validados['observaciones'],
                'lugar_entrega' => $validados['lugar_entrega'],
            ]);

            return $partidaBloqueada->fresh(['tipoServicio', 'departamento', 'estado']);
        });
    }

    public function adjuntarArchivo(Servicio $servicio, UploadedFile $archivo, User $usuario): ServicioArchivo
    {
        Gate::forUser($usuario)->authorize('adjuntarDocumento', $servicio);
        $this->validarArchivosAdjuntos([$archivo], null);

        $rutasGuardadas = [];

        try {
            return DB::transaction(fn (): ServicioArchivo => $this->crearArchivoConNomenclatura($servicio, $archivo, $rutasGuardadas, $usuario));
        } catch (Throwable $exception) {
            foreach ($rutasGuardadas as $ruta) {
                Storage::disk(self::DISCO_DOCUMENTOS)->delete($ruta);
            }

            throw $exception;
        }
    }

    public function registrarAcuse(
        Servicio $servicio,
        UploadedFile $archivo,
        User $usuario,
        ?ServicioAcuse $acuseOriginal = null,
        ?string $motivoSustitucion = null,
    ): ServicioAcuse {
        Gate::forUser($usuario)->authorize('adjuntarDocumento', $servicio);
        $this->validarArchivosAdjuntos([], $archivo);

        $motivo = $this->textoOpcional($motivoSustitucion);

        if ($acuseOriginal !== null) {
            if ((int) $acuseOriginal->servicio_id !== (int) $servicio->id) {
                throw ValidationException::withMessages([
                    'acuse_original_id' => 'El acuse seleccionado no pertenece a este expediente.',
                ]);
            }

            if ($motivo === null) {
                throw ValidationException::withMessages([
                    'motivo_sustitucion' => 'Debes indicar el motivo de sustitución del acuse.',
                ]);
            }
        }

        $rutasGuardadas = [];

        try {
            return DB::transaction(function () use ($servicio, $archivo, $usuario, $acuseOriginal, $motivo, &$rutasGuardadas): ServicioAcuse {
                if ($acuseOriginal !== null) {
                    $originalBloqueado = ServicioAcuse::whereKey($acuseOriginal->getKey())->lockForUpdate()->firstOrFail();

                    if ($originalBloqueado->sustituto()->exists()) {
                        throw ValidationException::withMessages([
                            'acuse_original_id' => 'Este acuse ya fue sustituido previamente.',
                        ]);
                    }
                }

                return $this->crearAcuseConNomenclatura(
                    $servicio,
                    $archivo,
                    $acuseOriginal?->id,
                    $acuseOriginal !== null ? $motivo : null,
                    $acuseOriginal !== null ? $usuario->id : null,
                    $rutasGuardadas,
                    $usuario,
                );
            });
        } catch (Throwable $exception) {
            foreach ($rutasGuardadas as $ruta) {
                Storage::disk(self::DISCO_DOCUMENTOS)->delete($ruta);
            }

            throw $exception;
        }
    }

    /**
     * @param  array<int, string>  $rutasGuardadas
     */
    private function crearArchivoConNomenclatura(
        Servicio $servicio,
        UploadedFile $archivo,
        array &$rutasGuardadas,
        ?User $actor = null,
    ): ServicioArchivo {
        $registro = activity()->withoutLogs(function () use ($servicio, $archivo, &$rutasGuardadas): ServicioArchivo {
            $temporal = 'tmp-'.Str::uuid().'.pdf';
            $nuevo = ServicioArchivo::create([
                'servicio_id' => $servicio->id,
                'nombre' => $temporal,
                'ruta' => $temporal,
            ]);

            // RF-008: SERVICIO_[servicio_id]_[identificador_archivo].pdf en servicios/[servicio_id]/archivos/
            $nombreFinal = "SERVICIO_{$servicio->id}_{$nuevo->id}.pdf";
            $rutaFinal = $archivo->storeAs("servicios/{$servicio->id}/archivos", $nombreFinal, self::DISCO_DOCUMENTOS);
            $rutasGuardadas[] = $rutaFinal;

            $nuevo->update([
                'nombre' => $nombreFinal,
                'ruta' => $rutaFinal,
            ]);

            return $nuevo;
        });

        activity('documentos')
            ->causedBy($actor)
            ->performedOn($registro)
            ->event('created')
            ->withProperties(['attributes' => $registro->only(['nombre', 'ruta', 'servicio_id'])])
            ->log('Archivo digital del oficio registrado');

        return $registro;
    }

    /**
     * @param  array<int, string>  $rutasGuardadas
     */
    private function crearAcuseConNomenclatura(
        Servicio $servicio,
        UploadedFile $archivo,
        ?int $acuseOriginalId,
        ?string $motivoSustitucion,
        ?int $sustituidoPor,
        array &$rutasGuardadas,
        ?User $actor = null,
    ): ServicioAcuse {
        $registro = activity()->withoutLogs(function () use (
            $servicio,
            $archivo,
            $acuseOriginalId,
            $motivoSustitucion,
            $sustituidoPor,
            &$rutasGuardadas
        ): ServicioAcuse {
            $temporal = 'tmp-'.Str::uuid().'.pdf';
            $nuevo = ServicioAcuse::create([
                'servicio_id' => $servicio->id,
                'nombre' => $temporal,
                'ruta' => $temporal,
                'acuse_original_id' => $acuseOriginalId,
                'motivo_sustitucion' => $motivoSustitucion,
                'sustituido_por' => $sustituidoPor,
            ]);

            // RF-009: ACUSE_[servicio_id]_[identificador_acuse].pdf en servicios/[servicio_id]/acuses/
            $nombreFinal = "ACUSE_{$servicio->id}_{$nuevo->id}.pdf";
            $rutaFinal = $archivo->storeAs("servicios/{$servicio->id}/acuses", $nombreFinal, self::DISCO_DOCUMENTOS);
            $rutasGuardadas[] = $rutaFinal;

            $nuevo->update([
                'nombre' => $nombreFinal,
                'ruta' => $rutaFinal,
            ]);

            return $nuevo;
        });

        activity('documentos')
            ->causedBy($actor)
            ->performedOn($registro)
            ->event('created')
            ->withProperties([
                'attributes' => $registro->only([
                    'nombre',
                    'ruta',
                    'servicio_id',
                    'acuse_original_id',
                    'motivo_sustitucion',
                    'sustituido_por',
                ]),
            ])
            ->log($acuseOriginalId !== null ? 'Acuse sustituido' : 'Acuse de recibo registrado');

        return $registro;
    }

    /**
     * @return array<string, mixed>
     */
    private function validarDatosPartida(array $datos): array
    {
        $normalizados = [
            'tipo_servicio_id' => $this->enteroOpcional($datos['tipo_servicio_id'] ?? null),
            'concepto' => trim((string) ($datos['concepto'] ?? '')),
            'cantidad_solicitada' => ($datos['cantidad_solicitada'] ?? '') !== '' ? $datos['cantidad_solicitada'] : null,
            'unidad_medida' => $this->textoOpcional($datos['unidad_medida'] ?? null),
            'departamento_id' => $this->enteroOpcional($datos['departamento_id'] ?? null),
            'observaciones' => $this->textoOpcional($datos['observaciones'] ?? null),
            'lugar_entrega' => $this->textoOpcional($datos['lugar_entrega'] ?? null),
        ];

        $validados = Validator::make($normalizados, [
            'tipo_servicio_id' => ['nullable', 'integer', 'exists:cat_tipo_servicios,id'],
            'concepto' => ['required', 'string', 'max:2000'],
            'cantidad_solicitada' => ['nullable', 'integer', 'min:1', 'max:99999999'],
            'unidad_medida' => ['nullable', 'string', 'max:100'],
            'departamento_id' => ['required', 'integer', 'exists:cat_departamentos,id'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'lugar_entrega' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $this->validarTipoServicioYCantidad(
            $validados['tipo_servicio_id'],
            $validados['cantidad_solicitada'],
            $validados['unidad_medida'],
        );
        $this->validarDepartamentoActivo($validados['departamento_id']);

        return $validados;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizarDatosExpediente(array $datos): array
    {
        $partidas = $datos['partidas'] ?? [];
        if (! is_array($partidas) || $partidas === []) {
            $partidas = [$datos];
        }

        $primeraPartida = is_array($partidas[0] ?? null) ? $partidas[0] : [];

        return [
            'numero_oficio' => $this->textoOpcional($datos['numero_oficio'] ?? null),
            'fecha_oficio' => $this->textoOpcional($datos['fecha_oficio'] ?? null),
            'fecha_recepcion' => trim((string) ($datos['fecha_recepcion'] ?? '')),
            'area_solicitante_id' => $this->enteroOpcional($datos['area_solicitante_id'] ?? null),
            'dependencia_id' => $this->enteroOpcional($datos['dependencia_id'] ?? null),
            'nombre_solicitante' => trim((string) ($datos['nombre_solicitante'] ?? '')),
            'dirigido_a' => trim((string) ($datos['dirigido_a'] ?? '')),
            'asunto' => trim((string) ($datos['asunto'] ?? '')),
            'descripcion' => $this->textoOpcional($datos['descripcion'] ?? null),
            'lugar_entrega' => $this->textoOpcional($datos['lugar_entrega'] ?? null),
            'es_via_rapida' => (bool) ($datos['es_via_rapida'] ?? false),
            'tipo_servicio_id' => $this->enteroOpcional(($datos['tipo_servicio_id'] ?? '') !== ''
                ? $datos['tipo_servicio_id']
                : ($primeraPartida['tipo_servicio_id'] ?? null)),
            'concepto' => $this->textoOpcional(($datos['concepto'] ?? '') !== ''
                ? $datos['concepto']
                : ($primeraPartida['concepto'] ?? null)),
            'cantidad_solicitada' => ($datos['cantidad_solicitada'] ?? '') !== ''
                ? $datos['cantidad_solicitada']
                : (($primeraPartida['cantidad_solicitada'] ?? '') !== '' ? $primeraPartida['cantidad_solicitada'] : null),
            'unidad_medida' => $this->textoOpcional(($datos['unidad_medida'] ?? '') !== ''
                ? $datos['unidad_medida']
                : ($primeraPartida['unidad_medida'] ?? null)),
            'departamento_id' => $this->enteroOpcional(($datos['departamento_id'] ?? '') !== ''
                ? $datos['departamento_id']
                : ($primeraPartida['departamento_id'] ?? null)),
            'observaciones' => $this->textoOpcional(($datos['observaciones'] ?? '') !== ''
                ? $datos['observaciones']
                : ($primeraPartida['observaciones'] ?? null)),
            'lugar_entrega' => $this->textoOpcional(($datos['lugar_entrega'] ?? '') !== ''
                ? $datos['lugar_entrega']
                : ($primeraPartida['lugar_entrega'] ?? null)),
            'partidas' => array_values($partidas),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validarDatosExpediente(array $normalizados, User $usuario): array
    {
        $validados = Validator::make($normalizados, [
            'numero_oficio' => ['nullable', 'string', 'max:100'],
            'fecha_oficio' => ['nullable', 'date'],
            'fecha_recepcion' => ['required', 'date'],
            'area_solicitante_id' => ['required', 'integer', 'exists:cat_areas,id'],
            'dependencia_id' => ['nullable', 'integer', 'exists:cat_dependencias,id'],
            'nombre_solicitante' => ['required', 'string', 'max:255'],
            'dirigido_a' => ['required', 'string', 'max:255'],
            'asunto' => ['required', 'string', 'max:500'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
            'lugar_entrega' => ['nullable', 'string', 'max:255'],
            'es_via_rapida' => ['required', 'boolean'],
            'partidas' => ['required', 'array', 'min:1', 'max:50'],
            'partidas.*' => ['required', 'array'],
            'tipo_servicio_id' => ['nullable', 'integer', 'exists:cat_tipo_servicios,id'],
            'concepto' => ['nullable', 'string', 'max:2000'],
            'cantidad_solicitada' => ['nullable', 'integer', 'min:1', 'max:99999999'],
            'unidad_medida' => ['nullable', 'string', 'max:100'],
            'departamento_id' => ['required', 'integer', 'exists:cat_departamentos,id'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
        ])->validate();

        $area = Area::findOrFail($validados['area_solicitante_id']);
        if (! $area->activo) {
            throw ValidationException::withMessages([
                'area_solicitante_id' => 'El área solicitante seleccionada está inactiva.',
            ]);
        }

        $this->validarDependenciaParaArea($validados['area_solicitante_id'], $validados['dependencia_id']);

        $this->validarTipoServicioYCantidad(
            $validados['tipo_servicio_id'],
            $validados['cantidad_solicitada'],
            $validados['unidad_medida'],
        );
        $this->validarDepartamentoActivo($validados['departamento_id']);

        if ($validados['es_via_rapida']) {
            if ($validados['departamento_id'] === null) {
                throw ValidationException::withMessages([
                    'departamento_id' => 'Para un expediente de vía rápida debes seleccionar el departamento propuesto.',
                ]);
            }

            if (! $usuario->hasAnyRole(['Super usuario', 'Administrador'])
                && $usuario->hasRole('Recepción/Coordinador')
                && ($usuario->esRecepcionCentral()
                    || (int) $usuario->departamento_id !== (int) $validados['departamento_id'])) {
                throw ValidationException::withMessages([
                    'departamento_id' => 'En vía rápida solo puedes proponer tu departamento de adscripción.',
                ]);
            }
        }

        if ($validados['concepto'] === null) {
            $validados['concepto'] = $validados['asunto'];
        }

        $validados['partidas'] = $this->validarPartidasDelExpediente(
            $validados['partidas'],
            $validados['asunto'],
            $validados['es_via_rapida'],
            $usuario,
        );

        return $validados;
    }

    /**
     * @param  array<int, mixed>  $partidas
     * @return array<int, array<string, mixed>>
     */
    private function validarPartidasDelExpediente(array $partidas, string $asunto, bool $viaRapida, User $usuario): array
    {
        $validadas = [];

        foreach ($partidas as $indice => $datos) {
            $datos = is_array($datos) ? $datos : [];
            if (($datos['concepto'] ?? '') === '') {
                $datos['concepto'] = $asunto;
            }

            try {
                $partida = $this->validarDatosPartida($datos);

                if ($viaRapida) {
                    if ($partida['departamento_id'] === null) {
                        throw ValidationException::withMessages([
                            'departamento_id' => 'Para un expediente de vía rápida debes seleccionar el departamento asignado.',
                        ]);
                    }

                    if (! $usuario->hasAnyRole(['Super usuario', 'Administrador'])
                        && $usuario->hasRole('Recepción/Coordinador')
                        && ($usuario->esRecepcionCentral()
                            || (int) $usuario->departamento_id !== (int) $partida['departamento_id'])) {
                        throw ValidationException::withMessages([
                            'departamento_id' => 'En vía rápida solo puedes proponer tu departamento de adscripción.',
                        ]);
                    }
                }

                $validadas[] = $partida;
            } catch (ValidationException $e) {
                $errores = [];
                foreach ($e->errors() as $campo => $mensajes) {
                    $errores["partidas.{$indice}.{$campo}"] = $mensajes;
                }

                throw ValidationException::withMessages($errores);
            }
        }

        return $validadas;
    }

    private function validarTipoServicioYCantidad(?int $tipoServicioId, mixed $cantidadSolicitada, ?string $unidadMedida): void
    {
        if ($tipoServicioId === null) {
            return;
        }

        $tipo = TipoServicio::findOrFail($tipoServicioId);
        if (! $tipo->activo) {
            throw ValidationException::withMessages([
                'tipo_servicio_id' => 'El tipo de servicio seleccionado está inactivo.',
            ]);
        }

        if ($tipo->requiere_cantidad) {
            if ($cantidadSolicitada === null || (float) $cantidadSolicitada <= 0) {
                throw ValidationException::withMessages([
                    'cantidad_solicitada' => 'Este tipo de servicio requiere capturar una cantidad solicitada mayor a cero.',
                ]);
            }
        }
    }

    private function validarDependenciaParaArea(int $areaId, ?int $dependenciaId, bool $verificarActiva = true): void
    {
        if ($dependenciaId === null) {
            return;
        }

        $dependencia = Dependencia::findOrFail($dependenciaId);
        if ((int) $dependencia->area_id !== $areaId) {
            throw ValidationException::withMessages([
                'dependencia_id' => 'La dependencia seleccionada no pertenece al área solicitante.',
            ]);
        }

        if ($verificarActiva && ! $dependencia->activo) {
            throw ValidationException::withMessages([
                'dependencia_id' => 'La dependencia seleccionada está inactiva.',
            ]);
        }
    }

    private function validarDepartamentoActivo(?int $departamentoId): void
    {
        if ($departamentoId === null) {
            return;
        }

        $departamento = Departamento::findOrFail($departamentoId);
        if (! $departamento->activo) {
            throw ValidationException::withMessages([
                'departamento_id' => 'El departamento seleccionado está inactivo.',
            ]);
        }

        if ($departamento->esDireccion()) {
            throw ValidationException::withMessages([
                'departamento_id' => 'Dirección no está habilitada como departamento operativo responsable de partidas.',
            ]);
        }
    }

    /**
     * RF-008 y RF-009: los archivos del oficio y acuses de recepción deben ser únicamente PDF de hasta 10 MB.
     *
     * @param  array<int, UploadedFile>  $archivos
     */
    private function validarArchivosAdjuntos(array $archivos, ?UploadedFile $acuse): void
    {
        Validator::make(
            ['archivos' => $archivos, 'acuse' => $acuse],
            [
                'archivos' => ['array', 'max:10'],
                'archivos.*' => ['file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:10240'],
                'acuse' => ['nullable', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:10240'],
            ],
            [
                'archivos.*.mimes' => 'Los archivos del oficio deben ser únicamente en formato PDF.',
                'archivos.*.mimetypes' => 'Los archivos del oficio deben ser únicamente en formato PDF válido.',
                'archivos.*.max' => 'Cada archivo adjunto no debe superar los 10 MB.',
                'acuse.mimes' => 'El acuse de recepción debe ser únicamente en formato PDF.',
                'acuse.mimetypes' => 'El acuse de recepción debe ser únicamente en formato PDF válido.',
                'acuse.max' => 'El acuse no debe superar los 10 MB.',
            ]
        )->validate();
    }

    private function textoOpcional(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }

    private function enteroOpcional(mixed $valor): ?int
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return (int) $valor;
    }
}
