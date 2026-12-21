<?php

namespace App\Livewire\Expedientes;

use App\Models\Area;
use App\Models\Departamento;
use App\Models\Dependencia;
use App\Models\Servicio;
use App\Models\TipoServicio;
use App\Models\User;
use App\Services\ExpedienteService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class RegistrarExpediente extends Component
{
    use WithFileUploads;

    /** @var array<string, mixed> */
    public array $form = [
        'numero_oficio' => '',
        'fecha_oficio' => '',
        'fecha_recepcion' => '',
        'area_solicitante_id' => '',
        'dependencia_id' => '',
        'nombre_solicitante' => '',
        'dirigido_a' => '',
        'asunto' => '',
        'descripcion' => '',
        'lugar_entrega' => '',
        'es_via_rapida' => false,
        'tipo_servicio_id' => '',
        'concepto' => '',
        'cantidad_solicitada' => '',
        'unidad_medida' => '',
        'departamento_id' => '',
        'observaciones' => '',
    ];

    /** @var array<int, array<string, mixed>> */
    public array $partidas = [
        [
            'tipo_servicio_id' => '',
            'concepto' => '',
            'cantidad_solicitada' => '',
            'unidad_medida' => '',
            'departamento_id' => '',
            'observaciones' => '',
            'lugar_entrega' => '',
        ],
    ];

    /** @var array<int, mixed> */
    public array $archivos = [];

    public mixed $acuse = null;

    public function mount(): void
    {
        Gate::authorize('create', Servicio::class);

        $this->form['fecha_oficio'] = now()->toDateString();
        $this->form['fecha_recepcion'] = now()->format('Y-m-d\TH:i');
    }

    public function updatedFormAreaSolicitanteId(): void
    {
        $this->form['dependencia_id'] = '';
    }

    public function updatedFormEsViaRapida(bool $valor): void
    {
        /** @var User $usuario */
        $usuario = Auth::user();

        if ($valor
            && ! $usuario->hasAnyRole(['Super usuario', 'Administrador'])
            && $usuario->hasRole('Recepción/Coordinador')
            && ! $usuario->esRecepcionCentral()
            && $usuario->departamento_id !== null) {
            $this->form['departamento_id'] = (string) $usuario->departamento_id;

            foreach ($this->partidas as $indice => $partida) {
                if (($partida['departamento_id'] ?? '') === '') {
                    $this->partidas[$indice]['departamento_id'] = (string) $usuario->departamento_id;
                }
            }
        }
    }

    public function agregarPartida(): void
    {
        $partida = $this->partidaVacia();
        if ((bool) ($this->form['es_via_rapida'] ?? false)
            && $this->departamentoUsuarioIdParaVista() !== null) {
            $partida['departamento_id'] = (string) $this->departamentoUsuarioIdParaVista();
        }

        $this->partidas[] = $partida;
    }

    public function eliminarPartida(int $indice): void
    {
        if (count($this->partidas) <= 1 || ! array_key_exists($indice, $this->partidas)) {
            return;
        }

        unset($this->partidas[$indice]);
        $this->partidas = array_values($this->partidas);
        $this->resetValidation();
    }

    public function guardar(ExpedienteService $expedienteService): mixed
    {
        Gate::authorize('create', Servicio::class);
        $this->resetValidation();

        /** @var User $usuario */
        $usuario = Auth::user();

        $datos = $this->form;
        $datos['partidas'] = $this->partidasParaGuardar();

        try {
            $servicio = $expedienteService->registrar(
                $datos,
                $usuario,
                $this->archivos,
                $this->acuse,
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $campo => $mensajes) {
                $prefijo = str_starts_with($campo, 'archivos') || $campo === 'acuse' || str_starts_with($campo, 'partidas.')
                    ? $campo
                    : "form.{$campo}";

                foreach ($mensajes as $mensaje) {
                    $this->addError($prefijo, $mensaje);

                    if (in_array($campo, ['tipo_servicio_id', 'concepto', 'cantidad_solicitada', 'unidad_medida', 'departamento_id', 'observaciones'], true)) {
                        $this->addError("partidas.0.{$campo}", $mensaje);
                    }

                    // Compatibilidad con integraciones existentes que todavía
                    // envían los campos de la primera partida bajo form.*.
                    if (preg_match('/^partidas\\.0\\.(.+)$/', $campo, $coincidencia) === 1) {
                        $this->addError("form.{$coincidencia[1]}", $mensaje);
                    }
                }
            }

            return null;
        }

        $cantidadPartidas = $servicio->partidas()->count();
        session()->flash('expediente_status', "Expediente #{$servicio->id} registrado correctamente con {$cantidadPartidas} partida(s).");

        if (Gate::allows('view', $servicio)) {
            return $this->redirectRoute('expedientes.show', $servicio);
        }

        return $this->redirectRoute('expedientes.index');
    }

    public function render(ExpedienteService $expedienteService): View
    {
        Gate::authorize('create', Servicio::class);

        /** @var User $usuario */
        $usuario = Auth::user();
        $esGeneral = $usuario->hasAnyRole(['Super usuario', 'Administrador']);

        $ejercicio = null;
        if (! empty($this->form['fecha_recepcion'])) {
            try {
                $ejercicio = (int) Carbon::parse((string) $this->form['fecha_recepcion'])->year;
            } catch (\Throwable) {
                $ejercicio = null;
            }
        }

        $areaId = is_numeric($this->form['area_solicitante_id']) ? (int) $this->form['area_solicitante_id'] : null;
        $posiblesDuplicados = $expedienteService->buscarPosiblesDuplicados(
            $areaId,
            $ejercicio,
            (string) ($this->form['numero_oficio'] ?? ''),
        );

        $tiposServicio = TipoServicio::where('activo', true)->orderBy('descripcion')->get();
        $tipoSeleccionado = is_numeric($this->form['tipo_servicio_id'])
            ? $tiposServicio->firstWhere('id', (int) $this->form['tipo_servicio_id'])
            : null;

        $dependencias = $areaId !== null
            ? Dependencia::where('area_id', $areaId)->where('activo', true)->orderBy('nombre')->get()
            : collect();

        return view('livewire.expedientes.registrar-expediente', [
            'areas' => Area::where('activo', true)->orderBy('nombre')->get(),
            'dependencias' => $dependencias,
            'departamentos' => Departamento::where('activo', true)
                ->where('siglas', '!=', Departamento::SIGLAS_DIRECCION)
                ->orderBy('nombre')
                ->get(),
            'tiposServicio' => $tiposServicio,
            'requiereCantidad' => $tipoSeleccionado?->requiere_cantidad ?? false,
            'posiblesDuplicados' => $posiblesDuplicados,
            'esGeneral' => $esGeneral,
            'departamentoUsuarioId' => $usuario->esRecepcionCentral()
                ? null
                : $usuario->departamento_id,
        ]);
    }

    /** @return array<string, mixed> */
    private function partidaVacia(): array
    {
        return [
            'tipo_servicio_id' => '',
            'concepto' => '',
            'cantidad_solicitada' => '',
            'unidad_medida' => '',
            'departamento_id' => '',
            'observaciones' => '',
            'lugar_entrega' => '',
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function partidasParaGuardar(): array
    {
        $partidas = array_values($this->partidas);
        if ($partidas === []) {
            $partidas[] = $this->partidaVacia();
        }

        // Mantiene compatibilidad con llamadas existentes mientras la interfaz
        // migra al arreglo explícito de partidas.
        foreach (['tipo_servicio_id', 'concepto', 'cantidad_solicitada', 'unidad_medida', 'departamento_id', 'observaciones'] as $campo) {
            if (($this->form[$campo] ?? '') !== '') {
                $partidas[0][$campo] = $this->form[$campo];
            }
        }

        return $partidas;
    }

    private function departamentoUsuarioIdParaVista(): ?int
    {
        /** @var User|null $usuario */
        $usuario = Auth::user();

        if ($usuario === null
            || $usuario->hasAnyRole(['Super usuario', 'Administrador'])
            || $usuario->esRecepcionCentral()) {
            return null;
        }

        return $usuario->departamento_id;
    }
}
