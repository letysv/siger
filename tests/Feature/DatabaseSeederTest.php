<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_repetir_seeder_conserva_cuentas_y_credenciales_sin_duplicar_datos(): void
    {
        $usuario = User::factory()->inactivo()->create([
            'email' => 'test@example.com',
            'username' => 'jmorales',
            'name' => 'Cuenta administrativa existente',
            'password' => 'ClavePersonalConservada123!',
        ]);
        $atributosOriginales = $usuario->only(['name', 'username', 'email', 'password', 'activo']);

        $this->seed(DatabaseSeeder::class);

        $idsOriginales = User::orderBy('id')->pluck('id', 'username')->all();
        $contrasenasOriginales = User::orderBy('id')->pluck('password', 'id')->all();

        $this->seed(DatabaseSeeder::class);

        $actualizado = User::where('email', 'test@example.com')->firstOrFail();
        $this->assertSame($usuario->id, $actualizado->id);
        $this->assertSame($atributosOriginales, $actualizado->only(array_keys($atributosOriginales)));
        $this->assertSame($idsOriginales, User::orderBy('id')->pluck('id', 'username')->all());
        $this->assertSame($contrasenasOriginales, User::orderBy('id')->pluck('password', 'id')->all());
        $this->assertEqualsCanonicalizing(
            ['Super usuario', 'Administrador'],
            $actualizado->getRoleNames()->all(),
        );
        $this->assertDatabaseCount('users', 54);
        $this->assertDatabaseCount('cat_departamentos', 4);
        $this->assertDatabaseCount('cat_estados', 7);
        $this->assertDatabaseCount('roles', 5);
        $this->assertDatabaseCount('permissions', 29);
        $this->assertDatabaseCount('cat_operativos', 39);
        $this->assertDatabaseCount('cat_areas', 25);
        $this->assertSame(53, User::whereNull('email')->count());
        $this->assertDatabaseHas('cat_departamentos', ['siglas' => 'DRMSG', 'activo' => true]);
    }
}
