<?php

namespace Tests\Feature;

use App\Livewire\Auditoria\BitacoraAuditoria;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Estado;
use App\Models\RegistroBitacora;
use App\Models\User;
use Database\Seeders\DepartamentosHelpDeskSeeder;
use Database\Seeders\EstadosHelpDeskSeeder;
use Database\Seeders\PermisosHelpDeskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use LogicException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\MeasuresQueries;
use Tests\TestCase;

class BitacoraAuditoriaTest extends TestCase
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

    public function test_solo_super_usuario_y_administrador_activos_acceden_a_bitacora(): void
    {
        $deptoRm = Departamento::where('siglas', 'RM')->firstOrFail();

        $super = User::factory()->conRol('Super usuario')->create();
        $admin = User::factory()->conRol('Administrador')->create();
        $adminInactivo = User::factory()->conRol('Administrador')->create(['activo' => false]);
        $jefe = User::factory()->enDepartamento($deptoRm)->conRol('Jefe')->create();
        $recepcion = User::factory()->enDepartamento($deptoRm)->conRol('Recepción/Coordinador')->create();
        $operativo = User::factory()->enDepartamento($deptoRm)->conRol('Operativo')->create();

        $this->actingAs($super)->get(route('auditoria.index'))->assertOk();
        $this->actingAs($admin)->get(route('auditoria.index'))->assertOk();

        $this->actingAs($jefe)->get(route('auditoria.index'))->assertForbidden();
        $this->actingAs($recepcion)->get(route('auditoria.index'))->assertForbidden();
        $this->actingAs($operativo)->get(route('auditoria.index'))->assertForbidden();

        $this->assertFalse(Gate::forUser($adminInactivo)->allows('viewAny', RegistroBitacora::class));
        $this->actingAs($adminInactivo)->get(route('auditoria.index'))->assertRedirect(route('login'));
    }

    public function test_filtros_por_ventana_30_dias_modulo_evento_usuario_y_texto(): void
    {
        $admin = User::factory()->conRol('Administrador')->create(['name' => 'Ana Auditora', 'username' => 'aauditora']);
        $otro = User::factory()->conRol('Super usuario')->create(['name' => 'Luis Soporte', 'username' => 'lsoporte']);

        $reciente = RegistroBitacora::create([
            'log_name' => 'catalogos',
            'description' => 'Alta de área legislativa',
            'event' => 'created',
            'causer_type' => User::class,
            'causer_id' => $admin->id,
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(2),
        ]);

        $antiguo = RegistroBitacora::create([
            'log_name' => 'expedientes',
            'description' => 'Registro antiguo fuera de ventana',
            'event' => 'created',
            'causer_type' => User::class,
            'causer_id' => $otro->id,
            'created_at' => now()->subDays(45),
            'updated_at' => now()->subDays(45),
        ]);

        $manual = RegistroBitacora::create([
            'log_name' => 'autenticacion',
            'description' => 'Inicio de sesión',
            'event' => null,
            'causer_type' => User::class,
            'causer_id' => $otro->id,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        Livewire::actingAs($admin)
            ->test(BitacoraAuditoria::class)
            ->assertSee($reciente->description)
            ->assertSee($manual->description)
            ->assertDontSee($antiguo->description)
            ->set('moduloFiltro', 'catalogos')
            ->assertSee($reciente->description)
            ->assertDontSee($manual->description)
            ->set('moduloFiltro', '')
            ->set('eventoFiltro', 'manual')
            ->assertSee($manual->description)
            ->assertDontSee($reciente->description)
            ->set('eventoFiltro', '')
            ->set('usuarioFiltro', (string) $admin->id)
            ->assertSee($reciente->description)
            ->assertDontSee($manual->description)
            ->set('usuarioFiltro', '')
            ->set('buscar', 'legislativa')
            ->assertSee($reciente->description)
            ->assertDontSee($manual->description)
            ->set('buscar', '')
            ->set('fechaDesde', now()->subDays(60)->format('Y-m-d'))
            ->assertSee($antiguo->description);
    }

    public function test_detalle_muestra_cambios_y_oculta_ruta_y_sensibles(): void
    {
        $admin = User::factory()->conRol('Administrador')->create();
        $registrado = Estado::where('clave', 'REGISTRADO')->firstOrFail();
        $enAtencion = Estado::where('clave', 'EN_ATENCION')->firstOrFail();

        $registro = RegistroBitacora::create([
            'log_name' => 'partidas',
            'description' => 'Actualización de partida',
            'event' => 'updated',
            'causer_type' => User::class,
            'causer_id' => $admin->id,
            'properties' => [
                'old' => [
                    'estado_id' => $registrado->id,
                    'ruta' => 'privado/secretos/doc-anterior.pdf',
                    'password' => 'hash-anterior',
                ],
                'attributes' => [
                    'estado_id' => $enAtencion->id,
                    'ruta' => 'privado/secretos/doc-nuevo.pdf',
                    'password' => 'hash-nuevo',
                ],
                'ruta' => 'privado/secretos/extra.pdf',
                'observacion' => 'Cambio validado',
            ],
        ]);

        Livewire::actingAs($admin)
            ->test(BitacoraAuditoria::class)
            ->call('verDetalle', $registro->id)
            ->assertSet('modalDetalleAbierto', true)
            ->assertSee($registrado->nombre)
            ->assertSee($enAtencion->nombre)
            ->assertSee('Cambio validado')
            ->assertDontSee('privado/secretos/')
            ->assertDontSee('hash-anterior')
            ->assertDontSee('hash-nuevo');
    }

    public function test_registros_bitacora_son_inalterables_y_activitylog_clean_falla(): void
    {
        $registro = RegistroBitacora::create([
            'log_name' => 'catalogos',
            'description' => 'Registro original inmutable',
            'event' => 'created',
            'created_at' => now()->subDays(400),
            'updated_at' => now()->subDays(400),
        ]);

        try {
            $registro->description = 'Intento de alteración';
            $registro->save();
            $this->fail('Se esperaba LogicException al intentar actualizar un registro de bitácora.');
        } catch (LogicException) {
        }

        try {
            $registro->delete();
            $this->fail('Se esperaba LogicException al intentar eliminar un registro de bitácora.');
        } catch (LogicException) {
        }

        try {
            RegistroBitacora::query()->where('id', $registro->id)->update(['description' => 'Masivo']);
            $this->fail('Se esperaba LogicException en update masivo.');
        } catch (LogicException) {
        }

        try {
            RegistroBitacora::query()->where('id', $registro->id)->delete();
            $this->fail('Se esperaba LogicException en delete masivo.');
        } catch (LogicException) {
        }

        try {
            Artisan::call('activitylog:clean');
            $this->fail('Se esperaba LogicException al ejecutar activitylog:clean.');
        } catch (LogicException) {
        }

        $this->assertDatabaseHas('activity_log', [
            'id' => $registro->id,
            'description' => 'Registro original inmutable',
        ]);
    }

    public function test_login_registra_ip_y_user_agent(): void
    {
        $admin = User::factory()->conRol('Administrador')->create([
            'username' => 'admin.bitacora',
            'password' => bcrypt('Secret123!'),
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])
            ->withHeader('User-Agent', 'Mozilla/5.0 TestBrowser')
            ->post('/login', [
                'email' => 'admin.bitacora',
                'password' => 'Secret123!',
            ])
            ->assertRedirect(route('dashboard'));

        $registro = RegistroBitacora::query()
            ->where('log_name', 'autenticacion')
            ->where('causer_id', $admin->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($registro);
        $this->assertSame('10.20.30.40', $registro->getExtraProperty('ip'));
        $this->assertSame('Mozilla/5.0 TestBrowser', $registro->getExtraProperty('user_agent'));
    }

    public function test_consultas_de_bitacora_no_crecen_con_mas_registros(): void
    {
        $admin = User::factory()->conRol('Administrador')->create();
        $this->actingAs($admin);

        Area::create([
            'clave' => 'AREA-01',
            'nombre' => 'Área Inicial',
            'tipo_area' => 'Dirección',
            'activo' => true,
        ]);

        $componenteBase = Livewire::actingAs($admin)->test(BitacoraAuditoria::class);
        $medicionBase = $this->measureQueries('bitacora_base', function () use ($componenteBase): void {
            $componenteBase->call('$refresh');
        });

        for ($i = 2; $i <= 12; $i++) {
            Area::create([
                'clave' => sprintf('AREA-%02d', $i),
                'nombre' => "Área {$i}",
                'tipo_area' => 'Dirección',
                'activo' => true,
            ]);
        }

        $componenteConMas = Livewire::actingAs($admin)->test(BitacoraAuditoria::class);
        $medicionConMas = $this->measureQueries('bitacora_con_mas', function () use ($componenteConMas): void {
            $componenteConMas->call('$refresh');
        });

        $this->assertSame($medicionBase['queries'], $medicionConMas['queries']);
    }
}
