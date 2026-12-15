<?php

namespace Tests\Feature;

use App\Models\Departamento;
use App\Models\Estado;
use App\Models\Partida;
use App\Models\SolicitudMaterial;
use App\Models\TipoServicio;
use App\Models\User;
use App\Services\SolicitudMaterialService;
use Database\Seeders\DepartamentosHelpDeskSeeder;
use Database\Seeders\EstadosHelpDeskSeeder;
use Database\Seeders\PermisosHelpDeskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\MeasuresQueries;
use Tests\TestCase;

class RendimientoMaterialesTest extends TestCase
{
    use MeasuresQueries;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed([
            DepartamentosHelpDeskSeeder::class,
            EstadosHelpDeskSeeder::class,
            PermisosHelpDeskSeeder::class,
        ]);
    }

    public function test_consultas_de_direccion_no_crecen_por_cada_solicitud_enviada(): void
    {
        $departamento = Departamento::where('siglas', 'SG')->firstOrFail();
        $admin = User::factory()->conRol('Administrador')->create();
        $jefe = User::factory()->enDepartamento($departamento)->conRol('Jefe')->create();
        $this->crearSolicitudes(1, $jefe, 'ENVIADA');
        $this->actingAs($admin);

        $unaFila = $this->measureQueries('materiales_direccion_1', function (): void {
            $this->get(route('solicitudes-materiales.index'))->assertOk();
        });

        $this->crearSolicitudes(11, $jefe, 'ENVIADA');

        $doceFilas = $this->measureQueries('materiales_direccion_12', function (): void {
            $this->get(route('solicitudes-materiales.index'))->assertOk();
        });

        $this->assertLessThanOrEqual(
            $unaFila['queries'] + 1,
            $doceFilas['queries'],
            'Las acciones de Dirección deben evaluarse sin consultas adicionales por fila.',
        );
        $this->assertBotonesCoincidenConPolicies($admin);
    }

    public function test_consultas_del_jefe_no_crecen_por_cada_borrador(): void
    {
        $departamento = Departamento::where('siglas', 'SG')->firstOrFail();
        $jefe = User::factory()->enDepartamento($departamento)->conRol('Jefe')->create();
        $this->crearSolicitudes(1, $jefe, 'BORRADOR');
        $this->actingAs($jefe);

        $unaFila = $this->measureQueries('materiales_jefe_1', function (): void {
            $this->get(route('solicitudes-materiales.index'))->assertOk();
        });

        $this->crearSolicitudes(11, $jefe, 'BORRADOR');

        $doceFilas = $this->measureQueries('materiales_jefe_12', function (): void {
            $this->get(route('solicitudes-materiales.index'))->assertOk();
        });

        $this->assertLessThanOrEqual(
            $unaFila['queries'] + 1,
            $doceFilas['queries'],
            'Editar y enviar solicitudes no deben generar consultas por cada borrador.',
        );
        $this->assertBotonesCoincidenConPolicies($jefe);
    }

    public function test_botones_respetan_policies_para_estados_adscripcion_y_roles_combinados(): void
    {
        $sg = Departamento::where('siglas', 'SG')->firstOrFail();
        $rm = Departamento::where('siglas', 'RM')->firstOrFail();
        $admin = User::factory()->conRol('Administrador')->create();
        $jefe = User::factory()->enDepartamento($sg)->conRol('Jefe')->create();
        $otroJefe = User::factory()->enDepartamento($sg)->conRol('Jefe')->create();
        $jefeRm = User::factory()->enDepartamento($rm)->conRol('Jefe')->create();
        $dobleRol = User::factory()->enDepartamento($sg)->conRol(['Administrador', 'Jefe'])->create();

        $this->crearSolicitudes(1, $jefe, 'BORRADOR');
        $this->crearSolicitudes(1, $otroJefe, 'INFORMACION_REQUERIDA');
        $this->crearSolicitudes(1, $jefe, 'ENVIADA');
        $this->crearSolicitudes(1, $dobleRol, 'ENVIADA');
        $this->crearSolicitudes(1, $jefe, 'ENVIADA', 'CONCLUIDO');
        $this->crearSolicitudes(1, $jefe, 'RECHAZADA');
        $this->crearSolicitudes(1, $jefeRm, 'BORRADOR');

        foreach ([$admin, $jefe, $otroJefe, $jefeRm, $dobleRol] as $usuario) {
            $this->assertBotonesCoincidenConPolicies($usuario);
        }
    }

    private function crearSolicitudes(
        int $cantidad,
        User $solicitante,
        string $estado,
        string $estadoPartida = 'EN_ATENCION',
    ): void {
        $estadoPartidaId = Estado::where('clave', $estadoPartida)->value('id');
        $tipoServicio = TipoServicio::firstOrCreate(
            ['descripcion' => 'Servicio para pruebas de rendimiento'],
            ['requiere_cantidad' => false, 'activo' => true],
        );

        for ($i = 0; $i < $cantidad; $i++) {
            $partida = Partida::factory()->create([
                'departamento_id' => $solicitante->departamento_id,
                'estado_id' => $estadoPartidaId,
                'tipo_servicio_id' => $tipoServicio->id,
            ]);

            SolicitudMaterial::factory()->create([
                'partida_id' => $partida->id,
                'usuario_solicitante_id' => $solicitante->id,
                'estado' => $estado,
                'fecha_envio' => $estado === 'ENVIADA' ? now() : null,
            ]);
        }
    }

    private function assertBotonesCoincidenConPolicies(User $usuario): void
    {
        $html = $this->actingAs($usuario)
            ->get(route('solicitudes-materiales.index'))
            ->assertOk()
            ->getContent();
        $solicitudes = app(SolicitudMaterialService::class)
            ->queryVisiblesPara($usuario)
            ->with('partidaOriginal.estado')
            ->orderByDesc('id')
            ->limit(12)
            ->get();
        $metodos = [
            'update' => 'abrirEditar',
            'enviar' => 'abrirEnviar',
            'solicitarInformacion' => 'abrirSolicitarInformacion',
            'autorizar' => 'abrirAutorizar',
            'rechazar' => 'abrirRechazar',
        ];

        $this->assertNotEmpty($solicitudes);

        foreach ($solicitudes as $solicitud) {
            foreach ($metodos as $habilidad => $metodo) {
                $this->assertSame(
                    Gate::forUser($usuario)->allows($habilidad, $solicitud),
                    str_contains($html, 'wire:click="'.$metodo.'('.$solicitud->id.')"'),
                    "La acción {$habilidad} debe respetar su Policy para la solicitud {$solicitud->id}.",
                );
            }
        }
    }
}
