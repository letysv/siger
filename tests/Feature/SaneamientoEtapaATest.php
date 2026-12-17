<?php

namespace Tests\Feature;


use App\Livewire\Expedientes\DetalleExpediente;
use App\Livewire\Materiales\GestionSolicitudesMateriales;
use App\Livewire\Partidas\ListadoPartidas;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Operativo;
use App\Models\Partida;
use App\Models\Servicio;
use App\Models\SolicitudMaterial;
use App\Models\TipoServicio;
use App\Models\User;
use App\Services\CatalogoService;
use App\Services\ExpedienteService;
use App\Services\PartidaService;
use App\Services\SolicitudMaterialService;
use App\Services\UsuarioService;
use Database\Seeders\DepartamentosHelpDeskSeeder;
use Database\Seeders\EstadosHelpDeskSeeder;
use Database\Seeders\PermisosHelpDeskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Jetstream\Jetstream;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;


class SaneamientoEtapaATest extends TestCase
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

    public function test_blindaje_jetstream_fortify_y_proteccion_baja_operativos_activos(): void
    {
        $this->assertFalse(Jetstream::hasAccountDeletionFeatures());
        $this->assertFalse(Route::has('password.request'));

        $admin = User::factory()->conRol('Administrador')->create();
        $deptoSg = Departamento::where('siglas', 'SG')->firstOrFail();
        $opUser = User::factory()->enDepartamento($deptoSg)->conRol('Operativo')->create();
        $operativo = Operativo::create([
            'nombre' => $opUser->name,
            'departamento_id' => $deptoSg->id,
            'user_id' => $opUser->id,
            'activo' => true,
        ]);

        $servicio = Servicio::factory()->create();
        $partida = Partida::factory()->create(['servicio_id' => $servicio->id, 'departamento_id' => null]);
        $partidaService = app(PartidaService::class);
        $partida = $partidaService->turnar($partida, $deptoSg, $admin);
        $asignacion = $partidaService->asignarOperativo($partida, $operativo, $admin);

        // No permite desactivar operativo ni su cuenta mientras mantenga asignaciones activas
        try {
            app(CatalogoService::class)->alternarEstado($operativo);
            $this->fail('Debió impedir desactivar operativo con asignación activa.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('estado', $e->errors());
        }

        try {
            app(UsuarioService::class)->alternarEstado($opUser, $admin);
            $this->fail('Debió impedir desactivar usuario con operativo asignado activo.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('activo', $e->errors());
        }

        // Una vez finalizada la asignación, se permite la desactivación
        $partidaService->finalizarAsignacion($asignacion, $admin);
        $this->assertFalse(app(CatalogoService::class)->alternarEstado($operativo->fresh())->activo);
    }

    public function test_aislamiento_partidas_registradas_sin_folio_y_edicion_preturnado_en_partidas(): void
    {
        $admin = User::factory()->conRol('Administrador')->create();
        $deptoSg = Departamento::where('siglas', 'SG')->firstOrFail();
        $jefeSg = User::factory()->enDepartamento($deptoSg)->conRol('Jefe')->create();
        $recepcionCentral = User::factory()->conRol('Recepción/Coordinador')->create(['departamento_id' => null]);

        $area = Area::create(['clave' => 'AREA-01', 'nombre' => 'Dirección Jurídica', 'tipo_area' => 'Dirección', 'activo' => true]);
        $tipo = TipoServicio::create(['descripcion' => 'Mantenimiento eléctrico', 'requiere_cantidad' => false, 'activo' => true]);

        // Recepción central registra oficio proponiendo SG, pero sin turnar aún (REGISTRADO, sin folio)
        $expediente = app(ExpedienteService::class)->registrar([
            'numero_oficio' => 'DJ/050/2026',
            'fecha_oficio' => '2026-11-25',
            'fecha_recepcion' => '2026-11-25T10:00',
            'area_solicitante_id' => $area->id,
            'nombre_solicitante' => 'Lic. Elena Gómez',
            'dirigido_a' => 'Dirección de RM y SG',
            'asunto' => 'Revisión de tablero eléctrico',
            'es_via_rapida' => false,
            'departamento_id' => $deptoSg->id,
        ], $recepcionCentral);

        $partida = $expediente->partidas()->firstOrFail();

        // Jefe de SG NO ve ni puede cancelar la partida antes de que Dirección la turne
        $this->assertFalse(Gate::forUser($jefeSg)->allows('view', $partida));
        $this->assertFalse(Gate::forUser($jefeSg)->allows('cancelar', $partida));
        $this->assertSame(0, app(PartidaService::class)->queryVisiblesPara($jefeSg)->count());

        // Recepción puede corregir cabecera del oficio mientras no existan folios
        Livewire::actingAs($recepcionCentral)
            ->test(DetalleExpediente::class, ['servicio' => $expediente])
            ->call('abrirEditarExpediente')
            ->set('expedienteForm.numero_oficio', 'DJ/050-BIS/2026')
            ->call('guardarExpediente')
            ->assertHasNoErrors();

        $this->assertSame('DJ/050-BIS/2026', $expediente->fresh()->numero_oficio);

        // Admin completa tipo_servicio_id directamente desde /partidas y la turna sin cambiar de módulo
        Livewire::actingAs($admin)
            ->test(ListadoPartidas::class)
            ->call('abrirEditarPreparacion', $partida->id)
            ->set('preparacionForm.tipo_servicio_id', (string) $tipo->id)
            ->set('preparacionForm.concepto', 'Revisión general de tablero eléctrico')
            ->call('guardarPreparacion')
            ->assertHasNoErrors()
            ->call('abrirTurnar', $partida->id)
            ->set('departamentoDestinoId', (string) $deptoSg->id)
            ->call('ejecutarTurnado')
            ->assertHasNoErrors();

        // Tras el turnado: Recepción ya no puede editar cabecera del oficio y Jefe SG ya ve la partida
        $this->assertFalse(Gate::forUser($recepcionCentral)->allows('update', $expediente->fresh()));
        $this->assertTrue(Gate::forUser($jefeSg)->allows('view', $partida->fresh()));
    }

    public function test_sincronizacion_solicitudes_materiales_rotacion_jefe_y_auditoria_limpia_de_archivos(): void
    {
        Storage::fake('local');

        $admin = User::factory()->conRol('Administrador')->create();
        $deptoRm = Departamento::where('siglas', 'RM')->firstOrFail();
        $jefe1 = User::factory()->enDepartamento($deptoRm)->conRol('Jefe')->create();
        $jefe2 = User::factory()->enDepartamento($deptoRm)->conRol('Jefe')->create();
        $operativo = Operativo::create(['nombre' => 'Técnico RM', 'departamento_id' => $deptoRm->id, 'activo' => true]);

        $servicio = Servicio::factory()->create();
        $partida = Partida::factory()->create(['servicio_id' => $servicio->id, 'departamento_id' => null]);

        // Un archivo adjunto genera exactamente 1 evento en activity_log sin rastro de tmp-*.pdf
        $pdf = UploadedFile::fake()->create('oficio.pdf', 120, 'application/pdf');
        $archivo = app(ExpedienteService::class)->adjuntarArchivo($servicio, $pdf, $admin);
        $logsDoc = Activity::where('subject_type', $archivo::class)->where('subject_id', $archivo->id)->get();
        $this->assertCount(1, $logsDoc);
        $this->assertStringNotContainsString('tmp-', $logsDoc->first()->properties->toJson());

        $partidaService = app(PartidaService::class);
        $partida = $partidaService->turnar($partida, $deptoRm, $admin);
        $partidaService->asignarOperativo($partida, $operativo, $jefe1);
        $partida = $partidaService->iniciarAtencion($partida->fresh(), $jefe1);

        $matService = app(SolicitudMaterialService::class);
        $sol = $matService->crearBorrador($partida, [
            'descripcion' => 'Cerradura de sobreponer',
            'justificacion' => 'Cambio de cerradura principal',
        ], $jefe1);
        $matService->enviar($sol, $jefe1);

        // No permite concluir la partida mientras exista solicitud ENVIADA pendiente
        try {
            $partidaService->concluir($partida->fresh(), [
                'descripcion_trabajo' => 'Intento prematuro',
                'conformidad_recibida' => false,
                'motivo_sin_conformidad' => 'Prueba',
            ], $jefe1, [UploadedFile::fake()->create('ev.pdf', 50, 'application/pdf')]);
            $this->fail('Debió impedir concluir partida con solicitud de materiales pendiente.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('descripcion_trabajo', $e->errors());
        }

        // Dirección pide aclaración -> otro Jefe activo del mismo departamento (jefe2) puede responder
        $matService->solicitarInformacion($sol->fresh(), $admin, 'Indicar si es izquierda o derecha');
        $matService->enviar($sol->fresh(), $jefe2, 'Se requiere cerradura derecha');
        $this->assertSame('ENVIADA', $sol->fresh()->estado);
        
        // Autorizar sin tipo_servicio_id ahora exige validación obligatoria
        Livewire::actingAs($admin)
            ->test(GestionSolicitudesMateriales::class)
            ->call('abrirAutorizar', $sol->id)
            ->set('autorizacionForm.tipo_servicio_id', '')
            ->call('ejecutarAutorizacion')
            ->assertHasErrors(['autorizacionForm.tipo_servicio_id']);

        // Al cancelar la partida origen, la solicitud abierta se cierra administrativamente como RECHAZADA
        $partidaService->cancelar($partida->fresh(), $admin, 'El área desistió de la solicitud');
        $this->assertSame('RECHAZADA', $sol->fresh()->estado);

        // Verificar ausencia de tormenta N+1 en ListadoPartidas (<= 22 queries totales incluyendo layout y contadores)
        DB::enableQueryLog();
        DB::flushQueryLog();

        Livewire::actingAs($admin)->test(ListadoPartidas::class)->assertOk();
        $this->assertLessThanOrEqual(22, count(DB::getQueryLog()));
    }
}