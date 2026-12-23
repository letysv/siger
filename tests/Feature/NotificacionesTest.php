<?php

namespace Tests\Feature;

use App\Livewire\Notificaciones\BandejaNotificaciones;
use App\Livewire\Notificaciones\CampanaNotificaciones;
use App\Livewire\Partidas\ListadoPartidas;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Operativo;
use App\Models\Partida;
use App\Models\Servicio;
use App\Models\TipoServicio;
use App\Models\User;
use App\Services\ExpedienteService;
use App\Services\NotificacionService;
use App\Services\PartidaService;
use App\Services\SolicitudMaterialService;
use Database\Seeders\DepartamentosHelpDeskSeeder;
use Database\Seeders\EstadosHelpDeskSeeder;
use Database\Seeders\PermisosHelpDeskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class NotificacionesTest extends TestCase
{
    use RefreshDatabase;

    private Departamento $rm;

    private Departamento $sg;

    private Departamento $adq;

    private Area $area;

    private TipoServicio $tipo;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed([
            DepartamentosHelpDeskSeeder::class,
            EstadosHelpDeskSeeder::class,
            PermisosHelpDeskSeeder::class,
        ]);

        $this->rm = Departamento::where('siglas', 'RM')->firstOrFail();
        $this->sg = Departamento::where('siglas', 'SG')->firstOrFail();
        $this->adq = Departamento::where('siglas', 'ADQ')->firstOrFail();
        $this->area = Area::factory()->create(['activo' => true]);
        $this->tipo = TipoServicio::factory()->create(['requiere_cantidad' => false, 'activo' => true]);
    }

    public function test_turnar_y_returnar_emiten_notificaciones_distintas_con_expediente_partida_y_enlace_especifico(): void
    {
        $admin = User::factory()->conRol('Administrador')->create();
        $jefeRm = User::factory()->enDepartamento($this->rm)->conRol('Jefe')->create();
        $jefeRmInactivo = User::factory()->enDepartamento($this->rm)->conRol('Jefe')->create(['activo' => false]);
        $jefeSg = User::factory()->enDepartamento($this->sg)->conRol('Jefe')->create();

        [$servicio, $partida] = $this->crearExpedienteConPartida($admin);

        $partidaService = app(PartidaService::class);
        $turnada = $partidaService->turnar($partida, $this->rm, $admin, 'Turnado inicial');

        $this->assertSame(0, $admin->notifications()->count());
        $this->assertSame(0, $jefeRmInactivo->notifications()->count());

        $notifTurnado = $jefeRm->notifications()->first();
        $this->assertNotNull($notifTurnado);
        $this->assertSame('partida_turnada', $notifTurnado->data['tipo']);
        $this->assertSame('Partida turnada', $notifTurnado->data['titulo']);
        $this->assertStringContainsString("partida #{$turnada->numero_partida} del expediente #{$servicio->id}", $notifTurnado->data['mensaje']);
        $this->assertSame(route('partidas.index', ['expediente' => $servicio->id, 'partida' => $turnada->id]), $notifTurnado->data['url']);

        $returnada = $partidaService->returnar($turnada, $this->sg, $admin, 'Corresponde a SG');

        $notifReturnado = $jefeSg->notifications()->first();
        $this->assertNotNull($notifReturnado);
        $this->assertSame('partida_returnada', $notifReturnado->data['tipo']);
        $this->assertSame('Partida re-turnada', $notifReturnado->data['titulo']);
        $this->assertStringContainsString('re-turnada', $notifReturnado->data['mensaje']);
        $this->assertStringContainsString("expediente #{$servicio->id}", $notifReturnado->data['mensaje']);
        $this->assertStringContainsString("partida #{$returnada->numero_partida}", $notifReturnado->data['mensaje']);
        $this->assertSame(route('partidas.index', ['expediente' => $servicio->id, 'partida' => $returnada->id]), $notifReturnado->data['url']);
    }

    public function test_asignacion_devolucion_reanudacion_conclusion_y_cancelacion_notifican(): void
    {
        Storage::fake('local');
        $admin = User::factory()->conRol('Administrador')->create();
        $jefeRm = User::factory()->enDepartamento($this->rm)->conRol('Jefe')->create();
        $userOp = User::factory()->enDepartamento($this->rm)->conRol('Operativo')->create();
        $operativo = Operativo::create([
            'nombre' => 'Operativo Uno',
            'departamento_id' => $this->rm->id,
            'user_id' => $userOp->id,
            'activo' => true,
        ]);

        [$servicio, $partida] = $this->crearExpedienteConPartida($admin);
        $partidaService = app(PartidaService::class);
        $turnada = $partidaService->turnar($partida, $this->rm, $admin, 'Inicial');

        $partidaService->asignarOperativo($turnada, $operativo, $jefeRm);
        $this->assertSame(1, $userOp->notifications()->where('data->tipo', 'operativo_asignado')->count());

        $partidaService->devolverAlArea($turnada, $jefeRm, 'Falta acceso');
        $this->assertSame(1, $admin->notifications()->where('data->tipo', 'partida_devuelta')->count());

        $reanudada = $partidaService->reanudarDesdeDevolucion($turnada->fresh(), $jefeRm, 'Acceso habilitado');
        $this->assertSame(1, $userOp->notifications()->where('data->tipo', 'partida_reanudada')->count());

        $enAtencion = $partidaService->iniciarAtencion($reanudada, $jefeRm);
        $partidaService->concluir($enAtencion, [
            'descripcion_trabajo' => 'Trabajo completado',
            'conformidad_recibida' => false,
            'motivo_sin_conformidad' => 'No se encontraba el titular',
        ], $jefeRm, [UploadedFile::fake()->create('evidencia.pdf', 50, 'application/pdf')]);
        $this->assertSame(1, $admin->notifications()->where('data->tipo', 'partida_concluida')->count());

        // Cancelación en otra partida
        [$servicio2, $partida2] = $this->crearExpedienteConPartida($admin);
        $turnada2 = $partidaService->turnar($partida2, $this->rm, $admin, 'Para cancelar');
        $partidaService->cancelar($turnada2, $admin, 'Duplicado');
        $this->assertSame(1, $jefeRm->notifications()->where('data->tipo', 'partida_cancelada')->count());
    }

    public function test_solicitudes_materiales_notifican_con_enlace_especifico(): void
    {
        $admin = User::factory()->conRol('Administrador')->create();
        $jefeRm = User::factory()->enDepartamento($this->rm)->conRol('Jefe')->create();
        $jefeAdq = User::factory()->enDepartamento($this->adq)->conRol('Jefe')->create();

        [$servicio, $partida] = $this->crearExpedienteConPartida($admin);
        $partidaService = app(PartidaService::class);
        $turnada = $partidaService->turnar($partida, $this->rm, $admin, 'Turno RM');
        $enAtencion = $partidaService->iniciarAtencion($turnada, $jefeRm);

        $materialService = app(SolicitudMaterialService::class);
        $borrador = $materialService->crearBorrador($enAtencion, [
            'descripcion' => 'Cinta aislante',
            'cantidad' => 2,
            'unidad_medida' => 'Pieza',
            'justificacion' => 'Reparación eléctrica',
        ], $jefeRm);

        $enviada = $materialService->enviar($borrador, $jefeRm);
        $notifEnvio = $admin->notifications()->where('data->tipo', 'material_enviado')->first();
        $this->assertNotNull($notifEnvio);
        $this->assertSame(route('solicitudes-materiales.index', ['solicitud' => $enviada->id]), $notifEnvio->data['url']);

        $materialService->solicitarInformacion($enviada, $admin, 'Especificar marca');
        $this->assertSame(1, $jefeRm->notifications()->where('data->tipo', 'material_aclaracion')->count());

        $reenviada = $materialService->enviar($enviada->fresh(), $jefeRm, 'Marca estándar');
        $autorizada = $materialService->autorizar($reenviada, [
            'tipo_servicio_id' => $this->tipo->id,
            'concepto' => 'Entrega de cinta aislante',
        ], $admin);

        $this->assertSame(1, $jefeRm->notifications()->where('data->tipo', 'material_autorizado')->count());
        $notifAdq = $jefeAdq->notifications()->where('data->tipo', 'material_autorizado')->first();
        $this->assertNotNull($notifAdq);
        $this->assertSame(
            route('partidas.index', ['expediente' => $servicio->id, 'partida' => $autorizada->partida_generada_id]),
            $notifAdq->data['url']
        );
    }

    public function test_bandeja_aisla_usuarios_marca_leidas_y_revalida_permisos_al_abrir(): void
    {
        $admin = User::factory()->conRol('Administrador')->create();
        $jefeRm = User::factory()->enDepartamento($this->rm)->conRol('Jefe')->create();
        $userOp = User::factory()->enDepartamento($this->rm)->conRol('Operativo')->create();
        $operativo = Operativo::create([
            'nombre' => 'Operativo Dos',
            'departamento_id' => $this->rm->id,
            'user_id' => $userOp->id,
            'activo' => true,
        ]);

        [$servicio, $partida] = $this->crearExpedienteConPartida($admin);
        $partidaService = app(PartidaService::class);
        $turnada = $partidaService->turnar($partida, $this->rm, $admin, 'Para operativo');
        $asignacion = $partidaService->asignarOperativo($turnada, $operativo, $jefeRm);

        // Jefe solo ve sus notificaciones, no las del operativo
        Livewire::actingAs($jefeRm)
            ->test(BandejaNotificaciones::class)
            ->assertSee('Partida turnada')
            ->assertDontSee('Asignación operativa');

        // Campana muestra contador y permite abrir/marcar como leída
        Livewire::actingAs($userOp)
            ->test(CampanaNotificaciones::class)
            ->assertSee('1 pendiente(s)');

        // Con asignación activa el enlace abre el modal de la partida específica
        Livewire::actingAs($userOp)
            ->withQueryParams(['expediente' => $servicio->id, 'partida' => $turnada->id])
            ->test(ListadoPartidas::class)
            ->assertSet('modalDetalleAbierto', true)
            ->assertSet('partidaSeleccionadaId', $turnada->id);

        // Marcar todas como leídas
        $notifOp = $userOp->unreadNotifications()->firstOrFail();
        Livewire::actingAs($userOp)
            ->test(BandejaNotificaciones::class)
            ->call('marcarComoLeida', $notifOp->id);
        $this->assertSame(0, $userOp->fresh()->unreadNotifications()->count());

        // Seguridad RF-021: al perder la asignación, el enlace devuelve 403
        $partidaService->finalizarAsignacion($asignacion, $jefeRm);
        $this->actingAs($userOp)
            ->get($notifOp->data['url'])
            ->assertForbidden();
    }

    public function test_transaccion_revertida_no_emite_notificaciones(): void
    {
        $admin = User::factory()->conRol('Administrador')->create();
        $jefeRm = User::factory()->enDepartamento($this->rm)->conRol('Jefe')->create();
        [$servicio, $partida] = $this->crearExpedienteConPartida($admin);

        try {
            DB::transaction(function () use ($partida, $servicio, $admin): void {
                app(NotificacionService::class)->notificarPartidaTurnada(
                    $partida,
                    $servicio,
                    $this->rm,
                    $admin,
                    esReturnado: false,
                );
                throw new RuntimeException('Fallo simulado para rollback');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, $jefeRm->fresh()->notifications()->count());
    }

    /**
     * @return array{0: Servicio, 1: Partida}
     */
    private function crearExpedienteConPartida(User $usuario): array
    {
        $servicio = app(ExpedienteService::class)->registrar([
            'numero_oficio' => 'OF-NOTIF-'.uniqid(),
            'fecha_oficio' => now()->format('Y-m-d'),
            'fecha_recepcion' => now()->format('Y-m-d\TH:i'),
            'area_solicitante_id' => $this->area->id,
            'nombre_solicitante' => 'Solicitante Prueba',
            'dirigido_a' => 'Dirección General',
            'asunto' => 'Asunto de prueba',
            'es_via_rapida' => false,
            'tipo_servicio_id' => $this->tipo->id,
            'departamento_id' => $this->rm->id,
            'concepto' => 'Servicio de mantenimiento',
        ], $usuario);

        return [$servicio, $servicio->partidas()->firstOrFail()];
    }
}
