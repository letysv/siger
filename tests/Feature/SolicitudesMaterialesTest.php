<?php

namespace Tests\Feature;


use App\Livewire\Materiales\GestionSolicitudesMateriales;
use App\Models\Departamento;
use App\Models\HistorialSolicitudMaterial;
use App\Models\Operativo;
use App\Models\OperativoPartida;
use App\Models\Partida;
use App\Models\Servicio;
use App\Models\SolicitudMaterial;
use App\Models\TipoServicio;
use App\Models\User;
use App\Services\PartidaService;
use App\Services\SolicitudMaterialService;
use Database\Seeders\DepartamentosHelpDeskSeeder;
use Database\Seeders\EstadosHelpDeskSeeder;
use Database\Seeders\PermisosHelpDeskSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SolicitudesMaterialesTest extends TestCase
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

    public function test_control_de_acceso_por_rol_y_visibilidad_de_borradores_rf017(): void
    {
        $deptoSg = Departamento::where('siglas', 'SG')->firstOrFail();
        $deptoRm = Departamento::where('siglas', 'RM')->firstOrFail();

        $admin = User::factory()->conRol('Administrador')->create();
        $jefeSg = User::factory()->enDepartamento($deptoSg)->conRol('Jefe')->create();
        $jefeRm = User::factory()->enDepartamento($deptoRm)->conRol('Jefe')->create();
        $coordinadorSg = User::factory()->enDepartamento($deptoSg)->conRol('Recepción/Coordinador')->create();
        $operativoSg = User::factory()->enDepartamento($deptoSg)->conRol('Operativo')->create();

        // Operativo y Recepción/Coordinador no tienen solicitudes_materiales.ver
        $this->actingAs($operativoSg)->get(route('solicitudes-materiales.index'))->assertForbidden();
        $this->actingAs($coordinadorSg)->get(route('solicitudes-materiales.index'))->assertForbidden();

        // Partida SG en EN_ATENCION
        $partidaSg = $this->crearPartidaEnAtencion($deptoSg, $admin, $jefeSg);

        // Jefe SG crea borrador
        $borrador = app(SolicitudMaterialService::class)->crearBorrador($partidaSg, [
            'descripcion' => 'Cable calibre 12 THW rollo 100m',
            'cantidad' => 2,
            'unidad_medida' => 'rollos',
            'justificacion' => 'Sustitución de línea eléctrica en planta alta',
        ], $jefeSg);

        // Jefe SG ve su borrador; Administrador NO ve borradores; Jefe RM NO ve solicitudes de SG
        $this->actingAs($jefeSg)->get(route('solicitudes-materiales.index'))
            ->assertOk()
            ->assertSee('Cable calibre 12 THW rollo 100m');

        $this->actingAs($admin)->get(route('solicitudes-materiales.index'))
            ->assertOk()
            ->assertDontSee('Cable calibre 12 THW rollo 100m');

        $this->actingAs($jefeRm)->get(route('solicitudes-materiales.index'))
            ->assertOk()
            ->assertDontSee('Cable calibre 12 THW rollo 100m');

        $this->assertDatabaseHas('historial_solicitudes_materiales', [
            'solicitud_material_id' => $borrador->id,
            'accion' => 'CREACION',
            'estado_nuevo' => 'BORRADOR',
        ]);
    }

    public function test_ciclo_completo_aclaracion_autorizacion_creacion_partida_adq_y_seguimiento_jefe_rf017(): void
    {
        $deptoSg = Departamento::where('siglas', 'SG')->firstOrFail();
        $deptoAdq = Departamento::where('siglas', 'ADQ')->firstOrFail();

        $admin = User::factory()->conRol('Administrador')->create();
        $jefeSg = User::factory()->enDepartamento($deptoSg)->conRol('Jefe')->create();
        $jefeAdq = User::factory()->enDepartamento($deptoAdq)->conRol('Jefe')->create();
        $opSg = Operativo::create(['nombre' => 'Técnico SG', 'departamento_id' => $deptoSg->id, 'activo' => true]);
        $tipo = TipoServicio::create(['descripcion' => 'Suministro de consumibles', 'requiere_cantidad' => true, 'activo' => true]);

        $partidaSg = $this->crearPartidaEnAtencion($deptoSg, $admin, $jefeSg, $opSg);
        $folioOriginalId = $partidaSg->servicio_folio_id;

        // 1. Jefe SG intenta crear con cantidad sin unidad_medida -> error de validación
        Livewire::actingAs($jefeSg)
            ->test(GestionSolicitudesMateriales::class)
            ->call('abrirCrear')
            ->set('partidaOriginalId', (string) $partidaSg->id)
            ->set('form.descripcion', 'Contactos dobles polarizados')
            ->set('form.cantidad', '10')
            ->set('form.unidad_medida', '')
            ->set('form.justificacion', 'Reemplazo de contactos dañados')
            ->call('guardarSolicitud')
            ->assertHasErrors(['form.unidad_medida']);

        // 2. Jefe SG guarda borrador válido y lo envía a Dirección
        Livewire::actingAs($jefeSg)
            ->test(GestionSolicitudesMateriales::class)
            ->call('abrirCrear')
            ->set('partidaOriginalId', (string) $partidaSg->id)
            ->set('form.descripcion', 'Contactos dobles polarizados')
            ->set('form.cantidad', '10')
            ->set('form.unidad_medida', 'piezas')
            ->set('form.justificacion', 'Reemplazo de contactos dañados')
            ->call('guardarSolicitud')
            ->assertHasNoErrors();

        $solicitud = SolicitudMaterial::firstOrFail();
        $this->assertSame('BORRADOR', $solicitud->estado);

        Livewire::actingAs($jefeSg)
            ->test(GestionSolicitudesMateriales::class)
            ->call('abrirEnviar', $solicitud->id)
            ->call('ejecutarEnvio')
            ->assertHasNoErrors();

        $solicitud->refresh();
        $this->assertSame('ENVIADA', $solicitud->estado);
        $this->assertNotNull($solicitud->fecha_envio);

        // 3. Dirección solicita información complementaria
        Livewire::actingAs($admin)
            ->test(GestionSolicitudesMateriales::class)
            ->call('abrirSolicitarInformacion', $solicitud->id)
            ->set('observacionesDireccion', 'Especificar amperaje y color de placas')
            ->call('ejecutarSolicitudInformacion')
            ->assertHasNoErrors();

        $solicitud->refresh();
        $this->assertSame('INFORMACION_REQUERIDA', $solicitud->estado);

        // 4. Jefe SG edita solicitud y responde con aclaración obligatoria
        Livewire::actingAs($jefeSg)
            ->test(GestionSolicitudesMateriales::class)
            ->call('abrirEditar', $solicitud->id)
            ->set('form.descripcion', 'Contactos dobles polarizados 15A color marfil')
            ->call('guardarSolicitud')
            ->assertHasNoErrors();

        Livewire::actingAs($jefeSg)
            ->test(GestionSolicitudesMateriales::class)
            ->call('abrirEnviar', $solicitud->id)
            ->set('respuestaAclaracion', '')
            ->call('ejecutarEnvio')
            ->assertHasErrors(['respuestaAclaracion'])
            ->set('respuestaAclaracion', 'Se requieren 15A color marfil con placa incluida')
            ->call('ejecutarEnvio')
            ->assertHasNoErrors();

        $solicitud->refresh();
        $this->assertSame('ENVIADA', $solicitud->estado);

        // 5. Dirección autoriza y genera partida ADQ en la misma transacción
        Livewire::actingAs($admin)
            ->test(GestionSolicitudesMateriales::class)
            ->call('abrirAutorizar', $solicitud->id)
            ->set('autorizacionForm.tipo_servicio_id', (string) $tipo->id)
            ->set('autorizacionForm.observaciones_direccion', 'Autorizado para adquisición inmediata')
            ->call('ejecutarAutorizacion')
            ->assertHasNoErrors();

        $solicitud->refresh();
        $this->assertSame('AUTORIZADA', $solicitud->estado);
        $this->assertSame($admin->id, $solicitud->usuario_resolucion_id);
        $this->assertNotNull($solicitud->fecha_resolucion);
        $this->assertNotNull($solicitud->partida_generada_id);

        // Verificar partida generada ADQ
        $partidaAdq = Partida::with(['estado', 'departamento'])->findOrFail($solicitud->partida_generada_id);
        $this->assertSame($partidaSg->servicio_id, $partidaAdq->servicio_id);
        $this->assertSame($partidaSg->id, $partidaAdq->partida_origen_id);
        $this->assertSame(2, (int) $partidaAdq->numero_partida);
        $this->assertSame($deptoAdq->id, $partidaAdq->departamento_id);
        $this->assertNull($partidaAdq->servicio_folio_id);
        $this->assertSame('REGISTRADO', $partidaAdq->estado->clave);
        $this->assertSame($tipo->id, $partidaAdq->tipo_servicio_id);

        // Verificar que la partida original NO se alteró (sigue EN_ATENCION, mismo folio y operativo activo)
        $partidaSg->refresh();
        $this->assertSame('EN_ATENCION', $partidaSg->estado->clave);
        $this->assertSame($deptoSg->id, $partidaSg->departamento_id);
        $this->assertSame($folioOriginalId, $partidaSg->servicio_folio_id);
        $this->assertTrue(OperativoPartida::where('partida_id', $partidaSg->id)->where('activo', true)->exists());

        // Verificar historial funcional completo (CREACION, ENVIO, SOLICITUD_INFORMACION, RESPUESTA, AUTORIZACION)
        $acciones = HistorialSolicitudMaterial::where('solicitud_material_id', $solicitud->id)
            ->orderBy('id')
            ->pluck('accion')
            ->all();
        $this->assertSame(['CREACION', 'ENVIO', 'SOLICITUD_INFORMACION', 'RESPUESTA', 'AUTORIZACION'], $acciones);

        // 6. Dirección turna formalmente la partida ADQ y ADQ inicia atención y registra entrega sin cerrar partida original
        $partidaService = app(PartidaService::class);
        $turnadaAdq = $partidaService->turnar($partidaAdq, $deptoAdq, $admin, 'Turnado a Adquisiciones');
        $this->assertStringStartsWith('ADQ/', $turnadaAdq->folio->folio);
        $enAtencionAdq = $partidaService->iniciarAtencion($turnadaAdq->fresh(), $jefeAdq);

        $registroEntrega = $partidaService->concluir($enAtencionAdq, [
            'nombre_quien_recibe_material' => 'Jefe de Servicios Generales',
            'descripcion_trabajo' => 'Se entregaron los 10 contactos dobles 15A color marfil.',
        ], $jefeAdq);

        $this->assertNotNull($registroEntrega->id);
        $this->assertSame('CONCLUIDO', $enAtencionAdq->fresh()->estado->clave);
        $this->assertSame('EN_ATENCION', $partidaSg->fresh()->estado->clave);

        // 7. Jefe SG ve el resumen de seguimiento ADQ dentro del detalle de su solicitud (Punto 4 acordado)
        Livewire::actingAs($jefeSg)
            ->test(GestionSolicitudesMateriales::class)
            ->call('abrirDetalle', $solicitud->id)
            ->assertSee($turnadaAdq->folio->folio)
            ->assertSee('Concluido')
            ->assertSee('Jefe de Servicios Generales');
    }

    public function test_rechazo_requiere_motivo_y_bloqueo_de_autoautorizacion_rf017(): void
    {
        $deptoRm = Departamento::where('siglas', 'RM')->firstOrFail();
        $admin = User::factory()->conRol('Administrador')->create();
        $jefeRm = User::factory()->enDepartamento($deptoRm)->conRol('Jefe')->create();

        $partidaRm = $this->crearPartidaEnAtencion($deptoRm, $admin, $jefeRm);

        $service = app(SolicitudMaterialService::class);
        $sol = $service->crearBorrador($partidaRm, [
            'descripcion' => 'Pintura vinílica blanca',
            'cantidad' => 5,
            'unidad_medida' => 'cubetas',
            'justificacion' => 'Mantenimiento de pasillos',
        ], $jefeRm);
        $service->enviar($sol, $jefeRm);

        // Rechazar sin motivo falla validación; con motivo cambia a RECHAZADA sin crear partida ADQ
        Livewire::actingAs($admin)
            ->test(GestionSolicitudesMateriales::class)
            ->call('abrirRechazar', $sol->id)
            ->set('motivoRechazo', '')
            ->call('ejecutarRechazo')
            ->assertHasErrors(['motivoRechazo'])
            ->set('motivoRechazo', 'Existe inventario disponible en almacén general')
            ->call('ejecutarRechazo')
            ->assertHasNoErrors();

        $sol->refresh();
        $this->assertSame('RECHAZADA', $sol->estado);
        $this->assertNull($sol->partida_generada_id);
        $this->assertSame('EN_ATENCION', $partidaRm->fresh()->estado->clave);

        // Usuario con doble rol Jefe + Administrador no puede autoautorizar su propia solicitud
        $dobleRol = User::factory()->enDepartamento($deptoRm)->conRol('Jefe')->create();
        $dobleRol->assignRole('Administrador');

        $solPropia = $service->crearBorrador($partidaRm, [
            'descripcion' => 'Brochas de 4 pulgadas',
            'justificacion' => 'Aplicación de pintura',
        ], $dobleRol);
        $service->enviar($solPropia, $dobleRol);

        $this->expectException(AuthorizationException::class);
        $service->autorizar($solPropia->fresh(), ['concepto' => 'Brochas de 4 pulgadas'], $dobleRol);
    }

    public function test_no_permite_crear_solicitud_si_partida_no_esta_en_atencion(): void
    {
        $deptoSg = Departamento::where('siglas', 'SG')->firstOrFail();
        $admin = User::factory()->conRol('Administrador')->create();
        $jefeSg = User::factory()->enDepartamento($deptoSg)->conRol('Jefe')->create();

        $servicio = Servicio::factory()->create();
        $partidaTurnada = Partida::factory()->create(['servicio_id' => $servicio->id, 'departamento_id' => null]);
        app(PartidaService::class)->turnar($partidaTurnada, $deptoSg, $admin);

        $this->expectException(AuthorizationException::class);
        app(SolicitudMaterialService::class)->crearBorrador($partidaTurnada->fresh(), [
            'descripcion' => 'Tornillería variada',
            'justificacion' => 'Reparación de puertas',
        ], $jefeSg);
    }

    private function crearPartidaEnAtencion(
        Departamento $depto,
        User $admin,
        User $jefe,
        ?Operativo $operativo = null,
    ): Partida {
        $servicio = Servicio::factory()->create();
        $partida = Partida::factory()->create(['servicio_id' => $servicio->id, 'departamento_id' => null]);

        $partidaService = app(PartidaService::class);
        $partida = $partidaService->turnar($partida, $depto, $admin);
        if ($operativo !== null) {
            $partidaService->asignarOperativo($partida, $operativo, $jefe);
        }

        return $partidaService->iniciarAtencion($partida->fresh(), $jefe);
    }
}
