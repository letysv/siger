<?php

namespace Tests\Feature;

use App\Livewire\Partidas\ListadoPartidas;
use App\Models\ConsecutivoFolio;
use App\Models\Departamento;
use App\Models\Estado;
use App\Models\HistorialDevolucion;
use App\Models\HistorialTurnado;
use App\Models\Operativo;
use App\Models\OperativoPartida;
use App\Models\Partida;
use App\Models\RegistroBitacora;
use App\Models\Servicio;
use App\Models\ServicioFolio;
use App\Models\User;
use App\Services\PartidaService;
use Database\Seeders\DepartamentosHelpDeskSeeder;
use Database\Seeders\EstadosHelpDeskSeeder;
use Database\Seeders\PermisosHelpDeskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PartidasTurnadoTest extends TestCase
{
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

    public function test_primer_turnado_genera_folio_anual_por_departamento_y_reutiliza_en_mismo_expediente(): void
    {
        $admin = User::factory()->conRol('Administrador')->create();
        $deptoRm = Departamento::where('siglas', 'RM')->firstOrFail();
        $deptoSg = Departamento::where('siglas', 'SG')->firstOrFail();
        $estadoRegistrado = Estado::where('clave', 'REGISTRADO')->firstOrFail();

        $servicio = Servicio::factory()->create(['estado_id' => $estadoRegistrado->id]);
        $partida1 = Partida::factory()->create([
            'servicio_id' => $servicio->id,
            'numero_partida' => 1,
            'departamento_id' => null,
            'estado_id' => $estadoRegistrado->id,
            'concepto' => 'Primera partida para RM',
        ]);
        $partida2 = Partida::factory()->create([
            'servicio_id' => $servicio->id,
            'numero_partida' => 2,
            'departamento_id' => null,
            'estado_id' => $estadoRegistrado->id,
            'concepto' => 'Segunda partida para RM',
        ]);

        // Turnar partida 1 a RM genera folio RM/MM/0001/YYYY
        Livewire::actingAs($admin)
            ->test(ListadoPartidas::class)
            ->call('abrirTurnar', $partida1->id)
            ->set('departamentoDestinoId', (string) $deptoRm->id)
            ->set('motivoTurnado', 'Atención inicial')
            ->call('ejecutarTurnado')
            ->assertHasNoErrors();

        $partida1->refresh();
        $folioEsperado1 = sprintf('RM/%02d/0001/%s', now()->month, now()->format('y'));
        $this->assertSame('TURNADO', $partida1->estado->clave);
        $this->assertSame($deptoRm->id, $partida1->departamento_id);
        $this->assertSame($folioEsperado1, $partida1->folio?->folio);
        $this->assertSame('TURNADO', $servicio->fresh()->estado->clave);
        $this->assertNull(HistorialTurnado::where('partida_id', $partida1->id)->sole()->departamento_origen_id);

        // Turnar partida 2 del mismo expediente a RM reutiliza exactamente el mismo folio
        Livewire::actingAs($admin)
            ->test(ListadoPartidas::class)
            ->call('abrirTurnar', $partida2->id)
            ->set('departamentoDestinoId', (string) $deptoRm->id)
            ->call('ejecutarTurnado')
            ->assertHasNoErrors();

        $partida2->refresh();
        $this->assertSame($partida1->servicio_folio_id, $partida2->servicio_folio_id);
        $this->assertSame(1, ServicioFolio::where('servicio_id', $servicio->id)->where('departamento_id', $deptoRm->id)->count());
        $this->assertSame(1, ConsecutivoFolio::where('departamento_id', $deptoRm->id)->where('ejercicio', now()->year)->value('ultimo_numero'));

        // Turnar un segundo expediente a SG inicia su propio consecutivo independiente en SG/MM/0001/AA
        $otroServicio = Servicio::factory()->create(['estado_id' => $estadoRegistrado->id]);
        $partidaSg = Partida::factory()->create([
            'servicio_id' => $otroServicio->id,
            'numero_partida' => 1,
            'departamento_id' => null,
            'estado_id' => $estadoRegistrado->id,
        ]);

        app(PartidaService::class)->turnar($partidaSg, $deptoSg, $admin);
        $folioEsperadoSg = sprintf('SG/%02d/0001/%s', now()->month, now()->format('y'));
        $this->assertSame($folioEsperadoSg, $partidaSg->fresh()->folio?->folio);
    }

    public function test_impide_turnar_partida_con_datos_obligatorios_incompletos_rf013_rf014(): void
    {
        $admin = User::factory()->conRol('Administrador')->create();
        $deptoRm = Departamento::where('siglas', 'RM')->firstOrFail();
        $estadoRegistrado = Estado::where('clave', 'REGISTRADO')->firstOrFail();

        $partidaIncompleta = Partida::factory()->create([
            'tipo_servicio_id' => null,
            'concepto' => null,
            'departamento_id' => null,
            'estado_id' => $estadoRegistrado->id,
        ]);

        Livewire::actingAs($admin)
            ->test(ListadoPartidas::class)
            ->call('abrirTurnar', $partidaIncompleta->id)
            ->set('departamentoDestinoId', (string) $deptoRm->id)
            ->call('ejecutarTurnado')
            ->assertHasErrors(['departamentoDestinoId']);

        $this->assertNull($partidaIncompleta->fresh()->servicio_folio_id);
    }

    public function test_jefe_regresa_partida_a_direccion_cierra_asignaciones_y_admin_returna(): void
    {
        $admin = User::factory()->conRol('Administrador')->create();
        $deptoRm = Departamento::where('siglas', 'RM')->firstOrFail();
        $deptoSg = Departamento::where('siglas', 'SG')->firstOrFail();
        $jefeRm = User::factory()->enDepartamento($deptoRm)->conRol('Jefe')->create();
        $estadoRegistrado = Estado::where('clave', 'REGISTRADO')->firstOrFail();

        $servicio = Servicio::factory()->create(['estado_id' => $estadoRegistrado->id]);
        $partida = Partida::factory()->create([
            'servicio_id' => $servicio->id,
            'numero_partida' => 1,
            'departamento_id' => null,
            'estado_id' => $estadoRegistrado->id,
        ]);

        $service = app(PartidaService::class);
        $service->turnar($partida, $deptoRm, $admin);
        $folioRmId = $partida->fresh()->servicio_folio_id;

        $operativo = Operativo::create([
            'nombre' => 'Técnico RM',
            'departamento_id' => $deptoRm->id,
            'activo' => true,
        ]);
        $asignacion = OperativoPartida::create([
            'partida_id' => $partida->id,
            'operativo_id' => $operativo->id,
            'fecha_asignacion' => now()->subMinute(),
            'activo' => true,
        ]);

        // Jefe RM regresa partida a Dirección (EN_REVISION)
        Livewire::actingAs($jefeRm)
            ->test(ListadoPartidas::class)
            ->call('abrirRegresarDireccion', $partida->id)
            ->set('motivoRegresoDireccion', 'Corresponde a Servicios Generales')
            ->call('ejecutarRegresoDireccion')
            ->assertHasNoErrors();

        $partida->refresh();
        $asignacion->refresh();
        $this->assertSame('EN_REVISION', $partida->estado->clave);
        $this->assertSame($folioRmId, $partida->servicio_folio_id);
        $this->assertFalse($asignacion->activo);
        $this->assertNotNull($asignacion->fecha_finalizacion);

        // Administrador la re-turna desde EN_REVISION hacia SG
        Livewire::actingAs($admin)
            ->test(ListadoPartidas::class)
            ->call('abrirReturnar', $partida->id)
            ->set('departamentoDestinoId', (string) $deptoSg->id)
            ->set('motivoTurnado', 'Reasignación confirmada por Dirección')
            ->call('ejecutarTurnado')
            ->assertHasNoErrors();

        $partida->refresh();
        $this->assertSame('TURNADO', $partida->estado->clave);
        $this->assertSame($deptoSg->id, $partida->departamento_id);
        $this->assertNotSame($folioRmId, $partida->servicio_folio_id);
    }

    public function test_returnado_cambia_departamento_y_genera_nuevo_folio_conservando_historial(): void
    {
        $admin = User::factory()->conRol('Administrador')->create();
        $deptoRm = Departamento::where('siglas', 'RM')->firstOrFail();
        $deptoSg = Departamento::where('siglas', 'SG')->firstOrFail();
        $estadoRegistrado = Estado::where('clave', 'REGISTRADO')->firstOrFail();

        $servicio = Servicio::factory()->create(['estado_id' => $estadoRegistrado->id]);
        $partida = Partida::factory()->create([
            'servicio_id' => $servicio->id,
            'numero_partida' => 1,
            'departamento_id' => null,
            'estado_id' => $estadoRegistrado->id,
        ]);

        $service = app(PartidaService::class);
        $service->turnar($partida, $deptoRm, $admin, 'Primer turno');
        $folioRmId = $partida->fresh()->servicio_folio_id;

        // Re-turnar sin motivo falla validación
        Livewire::actingAs($admin)
            ->test(ListadoPartidas::class)
            ->call('abrirReturnar', $partida->id)
            ->set('departamentoDestinoId', (string) $deptoSg->id)
            ->set('motivoTurnado', '')
            ->call('ejecutarTurnado')
            ->assertHasErrors(['motivoTurnado']);

        // Re-turnar con motivo hacia SG genera folio SG y conserva el folio histórico de RM
        Livewire::actingAs($admin)
            ->test(ListadoPartidas::class)
            ->call('abrirReturnar', $partida->id)
            ->set('departamentoDestinoId', (string) $deptoSg->id)
            ->set('motivoTurnado', 'Corresponde a Servicios Generales')
            ->call('ejecutarTurnado')
            ->assertHasNoErrors();

        $partida->refresh();
        $this->assertSame($deptoSg->id, $partida->departamento_id);
        $this->assertNotSame($folioRmId, $partida->servicio_folio_id);
        $this->assertModelExists(ServicioFolio::find($folioRmId));

        $ultimoTurnado = HistorialTurnado::where('partida_id', $partida->id)->latest('id')->firstOrFail();
        $this->assertSame($deptoRm->id, $ultimoTurnado->departamento_origen_id);
        $this->assertSame($deptoSg->id, $ultimoTurnado->departamento_destino_id);
        $this->assertSame($folioRmId, $ultimoTurnado->servicio_folio_origen_id);
        $this->assertSame($partida->servicio_folio_id, $ultimoTurnado->servicio_folio_destino_id);
        $this->assertSame('Corresponde a Servicios Generales', $ultimoTurnado->motivo);
    }

    public function test_recepcion_solo_puede_turnar_via_rapida_en_su_departamento(): void
    {
        $deptoRm = Departamento::where('siglas', 'RM')->firstOrFail();
        $deptoSg = Departamento::where('siglas', 'SG')->firstOrFail();
        $recepcionRm = User::factory()->enDepartamento($deptoRm)->conRol('Recepción/Coordinador')->create();
        $estadoRegistrado = Estado::where('clave', 'REGISTRADO')->firstOrFail();

        $expOrdinario = Servicio::factory()->create(['es_via_rapida' => false, 'estado_id' => $estadoRegistrado->id]);
        $partidaOrdinaria = Partida::factory()->create([
            'servicio_id' => $expOrdinario->id,
            'departamento_id' => $deptoRm->id,
            'estado_id' => $estadoRegistrado->id,
        ]);

        $expViaRapida = Servicio::factory()->viaRapida()->create(['estado_id' => $estadoRegistrado->id]);
        $partidaViaRapida = Partida::factory()->create([
            'servicio_id' => $expViaRapida->id,
            'departamento_id' => $deptoRm->id,
            'estado_id' => $estadoRegistrado->id,
        ]);

        // En ordinario no puede abrir turnar
        Livewire::actingAs($recepcionRm)
            ->test(ListadoPartidas::class)
            ->call('abrirTurnar', $partidaOrdinaria->id)
            ->assertForbidden();

        // En vía rápida de su departamento sí puede turnar a RM
        Livewire::actingAs($recepcionRm)
            ->test(ListadoPartidas::class)
            ->call('abrirTurnar', $partidaViaRapida->id)
            ->set('departamentoDestinoId', (string) $deptoRm->id)
            ->call('ejecutarTurnado')
            ->assertHasNoErrors();

        $this->assertSame('TURNADO', $partidaViaRapida->fresh()->estado->clave);
        $this->assertNotNull($partidaViaRapida->fresh()->servicio_folio_id);
        $this->assertFalse($recepcionRm->can('turnar', [$partidaOrdinaria, $deptoSg]));
    }

    public function test_jefe_puede_cancelar_partida_propia_incluyendo_devolucion_abierta(): void
    {
        $deptoRm = Departamento::where('siglas', 'RM')->firstOrFail();
        $deptoSg = Departamento::where('siglas', 'SG')->firstOrFail();
        $jefeRm = User::factory()->enDepartamento($deptoRm)->conRol('Jefe')->create();
        $estadoDevuelto = Estado::where('clave', 'DEVUELTO_AREA')->firstOrFail();
        $estadoEnAtencion = Estado::where('clave', 'EN_ATENCION')->firstOrFail();

        $servicio = Servicio::factory()->create(['estado_id' => $estadoDevuelto->id]);
        $partidaPropia = Partida::factory()->create([
            'servicio_id' => $servicio->id,
            'numero_partida' => 1,
            'departamento_id' => $deptoRm->id,
            'estado_id' => $estadoDevuelto->id,
            'concepto' => 'Partida devuelta RM',
        ]);
        $devolucion = HistorialDevolucion::create([
            'partida_id' => $partidaPropia->id,
            'usuario_id' => $jefeRm->id,
            'estado_anterior_id' => $estadoEnAtencion->id,
            'observaciones' => 'Falta información del área',
            'fecha_devolucion' => now(),
        ]);

        $partidaAjena = Partida::factory()->create([
            'servicio_id' => $servicio->id,
            'numero_partida' => 2,
            'departamento_id' => $deptoSg->id,
            'estado_id' => $estadoEnAtencion->id,
            'concepto' => 'Partida ajena SG',
        ]);

        // Jefe RM no ve partida de SG ni puede cancelarla
        Livewire::actingAs($jefeRm)
            ->test(ListadoPartidas::class)
            ->assertSee('Partida devuelta RM')
            ->assertDontSee('Partida ajena SG')
            ->call('abrirCancelar', $partidaPropia->id)
            ->set('motivoCancelacion', 'El área solicitante desistió del servicio')
            ->call('ejecutarCancelacion')
            ->assertHasNoErrors();

        $partidaPropia->refresh();
        $devolucion->refresh();
        $this->assertSame('CANCELADO', $partidaPropia->estado->clave);
        $this->assertSame($jefeRm->id, $partidaPropia->cancelado_por);
        $this->assertSame('El área solicitante desistió del servicio', $partidaPropia->motivo_cancelacion);
        $this->assertSame('CANCELADA', $devolucion->resultado_cierre);
        $this->assertSame($jefeRm->id, $devolucion->cerrado_por);

        Livewire::actingAs($jefeRm)
            ->test(ListadoPartidas::class)
            ->call('abrirCancelar', $partidaAjena->id)
            ->assertForbidden();

        $this->assertGreaterThanOrEqual(
            1,
            RegistroBitacora::where('log_name', 'folios')->count() + RegistroBitacora::where('log_name', 'partidas')->count()
        );
    }

    public function test_operativo_solo_consulta_partidas_con_asignacion_activa(): void
    {
        $deptoSg = Departamento::where('siglas', 'SG')->firstOrFail();
        $operativoUser = User::factory()->enDepartamento($deptoSg)->conRol('Operativo')->create();
        $operativo = Operativo::create([
            'nombre' => $operativoUser->name,
            'departamento_id' => $deptoSg->id,
            'user_id' => $operativoUser->id,
            'activo' => true,
        ]);

        $partidaAsignada = Partida::factory()->create([
            'departamento_id' => $deptoSg->id,
            'concepto' => 'Partida asignada al operativo',
        ]);
        $partidaNoAsignada = Partida::factory()->create([
            'departamento_id' => $deptoSg->id,
            'concepto' => 'Partida sin asignar al operativo',
        ]);

        $asignacion = OperativoPartida::create([
            'partida_id' => $partidaAsignada->id,
            'operativo_id' => $operativo->id,
            'fecha_asignacion' => now(),
            'activo' => true,
        ]);

        $this->actingAs($operativoUser)->get(route('partidas.index'))->assertOk();

        Livewire::actingAs($operativoUser)
            ->test(ListadoPartidas::class)
            ->assertSee('Partida asignada al operativo')
            ->assertDontSee('Partida sin asignar al operativo');

        $asignacion->update(['activo' => false, 'fecha_finalizacion' => now()]);

        Livewire::actingAs($operativoUser)
            ->test(ListadoPartidas::class)
            ->assertDontSee('Partida asignada al operativo');
    }
}
