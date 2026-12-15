<?php

namespace Tests\Feature;

use App\Livewire\Partidas\ListadoPartidas;
use App\Models\Departamento;
use App\Models\Estado;
use App\Models\HistorialDevolucion;
use App\Models\Operativo;
use App\Models\OperativoPartida;
use App\Models\Partida;
use App\Models\RegistroOperativo;
use App\Models\Servicio;
use App\Models\User;
use App\Services\PartidaService;
use Database\Seeders\DepartamentosHelpDeskSeeder;
use Database\Seeders\EstadosHelpDeskSeeder;
use Database\Seeders\PermisosHelpDeskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PartidasOperacionTest extends TestCase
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

    public function test_asignacion_sustitucion_atomica_e_inicio_de_atencion_rf016(): void
    {
        $admin = User::factory()->conRol('Administrador')->create();
        $deptoSg = Departamento::where('siglas', 'SG')->firstOrFail();
        $coordinadorSg = User::factory()->enDepartamento($deptoSg)->conRol('Recepción/Coordinador')->create();

        $op1 = Operativo::create(['nombre' => 'Rafael Suárez', 'departamento_id' => $deptoSg->id, 'activo' => true]);
        $op2 = Operativo::create(['nombre' => 'Jaime Libreros', 'departamento_id' => $deptoSg->id, 'activo' => true]);

        $servicio = Servicio::factory()->create();
        $partida = Partida::factory()->create(['servicio_id' => $servicio->id, 'departamento_id' => null]);
        app(PartidaService::class)->turnar($partida, $deptoSg, $admin);

        // Asignar operativo NO cambia automáticamente el estado a EN_ATENCION (RF-016)
        Livewire::actingAs($coordinadorSg)
            ->test(ListadoPartidas::class)
            ->call('abrirOperativos', $partida->id)
            ->set('operativoAsignarId', (string) $op1->id)
            ->call('asignarOperativo')
            ->assertHasNoErrors();

        $asig1 = OperativoPartida::where('partida_id', $partida->id)->where('operativo_id', $op1->id)->firstOrFail();
        $this->assertTrue($asig1->activo);
        $this->assertSame('TURNADO', $partida->fresh()->estado->clave);

        // Sustitución atómica de op1 -> op2
        Livewire::actingAs($coordinadorSg)
            ->test(ListadoPartidas::class)
            ->call('abrirOperativos', $partida->id)
            ->call('iniciarSustitucion', $asig1->id)
            ->set('operativoSustitutoId', (string) $op2->id)
            ->call('ejecutarSustitucion')
            ->assertHasNoErrors();

        $this->assertFalse($asig1->fresh()->activo);
        $this->assertNotNull($asig1->fresh()->fecha_finalizacion);
        $this->assertDatabaseHas('operativos_partida', [
            'partida_id' => $partida->id,
            'operativo_id' => $op2->id,
            'activo' => true,
        ]);

        // Iniciar atención explícitamente cambia partida y expediente a EN_ATENCION
        Livewire::actingAs($coordinadorSg)
            ->test(ListadoPartidas::class)
            ->call('iniciarAtencion', $partida->id);

        $partida->refresh();
        $this->assertSame('EN_ATENCION', $partida->estado->clave);
        $this->assertNotNull($partida->fecha_inicio);
        $this->assertSame('EN_ATENCION', $servicio->fresh()->estado->clave);
    }

    public function test_devolucion_y_subsanacion_conservan_asignaciones_y_recalculan_rf015_rf018(): void
    {
        $admin = User::factory()->conRol('Administrador')->create();
        $deptoRm = Departamento::where('siglas', 'RM')->firstOrFail();
        $coordinadorRm = User::factory()->enDepartamento($deptoRm)->conRol('Recepción/Coordinador')->create();
        $opUser = User::factory()->enDepartamento($deptoRm)->conRol('Operativo')->create();
        $operativo = Operativo::create(['nombre' => $opUser->name, 'departamento_id' => $deptoRm->id, 'user_id' => $opUser->id, 'activo' => true]);

        $servicio = Servicio::factory()->create();
        $partida = Partida::factory()->create(['servicio_id' => $servicio->id, 'departamento_id' => null]);

        $service = app(PartidaService::class);
        $service->turnar($partida, $deptoRm, $admin);
        $asignacion = $service->asignarOperativo($partida->fresh(), $operativo, $coordinadorRm);
        $service->iniciarAtencion($partida->fresh(), $coordinadorRm);

        // Devolver al área conserva asignación activa en suspensión operativa
        Livewire::actingAs($coordinadorRm)
            ->test(ListadoPartidas::class)
            ->call('abrirDevolver', $partida->id)
            ->set('observacionesDevolucion', 'Falta especificar el piso y oficina exacta')
            ->call('ejecutarDevolucion')
            ->assertHasNoErrors();

        $partida->refresh();
        $this->assertSame('DEVUELTO_AREA', $partida->estado->clave);
        $this->assertSame('DEVUELTO_AREA', $servicio->fresh()->estado->clave);
        $this->assertTrue($asignacion->fresh()->activo);
        $this->assertNull($asignacion->fresh()->fecha_finalizacion);

        $devolucion = HistorialDevolucion::where('partida_id', $partida->id)->sole();
        $this->assertNull($devolucion->resultado_cierre);

        // Subsanar y reanudar recupera EN_ATENCION y cierra devolución con SUBSANADA
        Livewire::actingAs($coordinadorRm)
            ->test(ListadoPartidas::class)
            ->call('abrirReanudar', $partida->id)
            ->set('respuestaSubsanacion', 'Se confirmó edificio B, segundo piso')
            ->call('ejecutarReanudacion')
            ->assertHasNoErrors();

        $partida->refresh();
        $devolucion->refresh();
        $this->assertSame('EN_ATENCION', $partida->estado->clave);
        $this->assertSame('EN_ATENCION', $servicio->fresh()->estado->clave);
        $this->assertSame('SUBSANADA', $devolucion->resultado_cierre);
        $this->assertSame($coordinadorRm->id, $devolucion->reanudado_por);
        $this->assertNull($devolucion->cerrado_por);
    }

    public function test_conclusion_con_y_sin_conformidad_cierra_asignaciones_y_revoca_acceso_operativo_rf019(): void
    {
        Storage::fake('local');

        $admin = User::factory()->conRol('Administrador')->create();
        $deptoSg = Departamento::where('siglas', 'SG')->firstOrFail();
        $jefeSg = User::factory()->enDepartamento($deptoSg)->conRol('Jefe')->create();
        $opUser = User::factory()->enDepartamento($deptoSg)->conRol('Operativo')->create();
        $operativo = Operativo::create(['nombre' => $opUser->name, 'departamento_id' => $deptoSg->id, 'user_id' => $opUser->id, 'activo' => true]);

        $servicio = Servicio::factory()->create();
        $partidaCon = Partida::factory()->create(['servicio_id' => $servicio->id, 'numero_partida' => 1, 'departamento_id' => null]);
        $partidaSin = Partida::factory()->create(['servicio_id' => $servicio->id, 'numero_partida' => 2, 'departamento_id' => null]);

        $service = app(PartidaService::class);
        $service->turnar($partidaCon, $deptoSg, $admin);
        $service->turnar($partidaSin, $deptoSg, $admin);
        $asigCon = $service->asignarOperativo($partidaCon->fresh(), $operativo, $jefeSg);
        $service->asignarOperativo($partidaSin->fresh(), $operativo, $jefeSg);
        $service->iniciarAtencion($partidaCon->fresh(), $opUser);
        $service->iniciarAtencion($partidaSin->fresh(), $opUser);

        // Concluir SIN conformidad exige motivo + al menos una evidencia
        Livewire::actingAs($opUser)
            ->test(ListadoPartidas::class)
            ->call('abrirConcluir', $partidaSin->id)
            ->set('conclusionForm.descripcion_trabajo', 'Se reparó el contacto eléctrico')
            ->set('conclusionForm.conformidad_recibida', false)
            ->set('conclusionForm.motivo_sin_conformidad', 'Oficina cerrada al finalizar')
            ->call('ejecutarConclusion')
            ->assertHasErrors(['evidenciasConclusion']);

        $evidenciaPdf = UploadedFile::fake()->create('evidencia.pdf', 100, 'application/pdf');
        Livewire::actingAs($opUser)
            ->test(ListadoPartidas::class)
            ->call('abrirConcluir', $partidaSin->id)
            ->set('conclusionForm.descripcion_trabajo', 'Se reparó el contacto eléctrico')
            ->set('conclusionForm.conformidad_recibida', false)
            ->set('conclusionForm.motivo_sin_conformidad', 'Oficina cerrada al finalizar')
            ->set('evidenciasConclusion', [$evidenciaPdf])
            ->call('ejecutarConclusion')
            ->assertHasNoErrors();

        $regSin = RegistroOperativo::where('partida_id', $partidaSin->id)->firstOrFail();
        $this->assertFalse($regSin->conformidad_recibida);
        $this->assertCount(1, $regSin->evidencias);
        Storage::disk('local')->assertExists($regSin->evidencias[0]['ruta']);

        // Concluir CON conformidad exige recibe_nombre, recibe_cargo y archivo_conformidad
        $confPdf = UploadedFile::fake()->create('conformidad.pdf', 90, 'application/pdf');
        Livewire::actingAs($opUser)
            ->test(ListadoPartidas::class)
            ->call('abrirConcluir', $partidaCon->id)
            ->set('conclusionForm.descripcion_trabajo', 'Se instalaron 4 lámparas LED')
            ->set('conclusionForm.conformidad_recibida', true)
            ->set('conclusionForm.recibe_nombre', 'Lic. Mario Pérez')
            ->set('conclusionForm.recibe_cargo', 'Jefe de Oficina')
            ->set('archivoConformidad', $confPdf)
            ->call('ejecutarConclusion')
            ->assertHasNoErrors();

        $regCon = RegistroOperativo::where('partida_id', $partidaCon->id)->firstOrFail();
        $this->assertTrue($regCon->conformidad_recibida);
        $this->assertFalse($asigCon->fresh()->activo);
        $this->assertSame('CONCLUIDO', $servicio->fresh()->estado->clave);
        Storage::disk('local')->assertExists($regCon->archivo_conformidad);

        // Jefe SG puede descargar conformidad/evidencia; Operativo pierde acceso al cerrarse sus asignaciones
        $this->actingAs($jefeSg)->get(route('partidas.conformidad.descargar', $regCon))->assertOk();
        $this->actingAs($jefeSg)->get(route('partidas.evidencias.ver', [$regSin, 0]))->assertOk();
        $this->actingAs($opUser)->get(route('partidas.conformidad.descargar', $regCon))->assertForbidden();
    }

    public function test_entrega_de_materiales_adq_concluye_sin_operativos_ni_conformidad_sin_cerrar_partida_origen(): void
    {
        $admin = User::factory()->conRol('Administrador')->create();
        $deptoSg = Departamento::where('siglas', 'SG')->firstOrFail();
        $deptoAdq = Departamento::where('siglas', 'ADQ')->firstOrFail();
        $jefeAdq = User::factory()->enDepartamento($deptoAdq)->conRol('Jefe')->create();

        $servicio = Servicio::factory()->create();
        $partidaOriginal = Partida::factory()->create([
            'servicio_id' => $servicio->id,
            'numero_partida' => 1,
            'departamento_id' => null,
        ]);

        $service = app(PartidaService::class);
        $service->turnar($partidaOriginal, $deptoSg, $admin);
        $service->iniciarAtencion($partidaOriginal->fresh(), $admin);

        // Partida derivada para ADQ (sin operativos asignados)
        $partidaAdq = Partida::factory()->create([
            'servicio_id' => $servicio->id,
            'partida_origen_id' => $partidaOriginal->id,
            'numero_partida' => 2,
            'departamento_id' => null,
            'concepto' => 'Compra de cable calibre 12',
        ]);

        $service->turnar($partidaAdq, $deptoAdq, $admin);
        $service->iniciarAtencion($partidaAdq->fresh(), $jefeAdq);

        Livewire::actingAs($jefeAdq)
            ->test(ListadoPartidas::class)
            ->call('abrirConcluir', $partidaAdq->id)
            ->set('conclusionForm.nombre_quien_recibe_material', 'Héctor López Alba')
            ->set('conclusionForm.descripcion_trabajo', 'Se entregó rollo de cable calibre 12 al departamento de SG')
            ->call('ejecutarConclusion')
            ->assertHasNoErrors();

        $partidaAdq->refresh();
        $this->assertSame('CONCLUIDO', $partidaAdq->estado->clave);
        $this->assertSame('Héctor López Alba', $partidaAdq->nombre_quien_recibe_material);
        $this->assertNotNull($partidaAdq->fecha_conclusion);
        $this->assertSame(0, $partidaAdq->asignaciones()->count());

        // La partida original NO concluye automáticamente y permanece en EN_ATENCION
        $this->assertSame('EN_ATENCION', $partidaOriginal->fresh()->estado->clave);
        $this->assertSame('EN_ATENCION', $servicio->fresh()->estado->clave);
    }
}
