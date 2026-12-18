<?php

namespace Tests\Feature;

use App\Models\Departamento;
use App\Models\User;
use Database\Seeders\DepartamentosHelpDeskSeeder;
use Database\Seeders\EstadosHelpDeskSeeder;
use Database\Seeders\PermisosHelpDeskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RutasAutorizacionTest extends TestCase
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

    public function test_rutas_principales_respetan_policies_y_permisos_homologados(): void
    {
        $deptoRm = Departamento::where('siglas', 'RM')->firstOrFail();

        $super = User::factory()->conRol('Super usuario')->create();
        $admin = User::factory()->conRol('Administrador')->create();
        $jefe = User::factory()->enDepartamento($deptoRm)->conRol('Jefe')->create();
        $recepcion = User::factory()->enDepartamento($deptoRm)->conRol('Recepción/Coordinador')->create();
        $operativo = User::factory()->enDepartamento($deptoRm)->conRol('Operativo')->create();

        foreach ([$super, $admin] as $general) {
            $this->actingAs($general)->get(route('catalogos.index'))->assertOk();
            $this->actingAs($general)->get(route('usuarios.index'))->assertOk();
            $this->actingAs($general)->get(route('auditoria.index'))->assertOk();
            $this->actingAs($general)->get(route('expedientes.index'))->assertOk();
            $this->actingAs($general)->get(route('partidas.index'))->assertOk();
            $this->actingAs($general)->get(route('solicitudes-materiales.index'))->assertOk();
        }

        $this->actingAs($jefe)->get(route('catalogos.index'))->assertForbidden();
        $this->actingAs($jefe)->get(route('usuarios.index'))->assertForbidden();
        $this->actingAs($jefe)->get(route('auditoria.index'))->assertForbidden();
        $this->actingAs($jefe)->get(route('expedientes.index'))->assertOk();
        $this->actingAs($jefe)->get(route('partidas.index'))->assertOk();
        $this->actingAs($jefe)->get(route('solicitudes-materiales.index'))->assertOk();

        foreach ([$recepcion, $operativo] as $usuarioOperacion) {
            $this->actingAs($usuarioOperacion)->get(route('catalogos.index'))->assertForbidden();
            $this->actingAs($usuarioOperacion)->get(route('usuarios.index'))->assertForbidden();
            $this->actingAs($usuarioOperacion)->get(route('auditoria.index'))->assertForbidden();
            $this->actingAs($usuarioOperacion)->get(route('expedientes.index'))->assertOk();
            $this->actingAs($usuarioOperacion)->get(route('partidas.index'))->assertOk();
            $this->actingAs($usuarioOperacion)->get(route('solicitudes-materiales.index'))->assertForbidden();
        }
    }
}
