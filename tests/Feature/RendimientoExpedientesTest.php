<?php

namespace Tests\Feature;

use App\Livewire\Expedientes\DetalleExpediente;
use App\Models\Departamento;
use App\Models\Estado;
use App\Models\Operativo;
use App\Models\OperativoPartida;
use App\Models\Partida;
use App\Models\Servicio;
use App\Models\ServicioFolio;
use App\Models\TipoServicio;
use App\Models\User;
use Database\Seeders\DepartamentosHelpDeskSeeder;
use Database\Seeders\EstadosHelpDeskSeeder;
use Database\Seeders\PermisosHelpDeskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\MeasuresQueries;
use Tests\TestCase;

class RendimientoExpedientesTest extends TestCase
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

    public function test_el_detalle_no_agrega_consultas_por_partidas_de_otro_departamento(): void
    {
        $rm = Departamento::where('siglas', 'RM')->firstOrFail();
        $sg = Departamento::where('siglas', 'SG')->firstOrFail();
        $turnado = Estado::where('clave', 'TURNADO')->firstOrFail();
        $jefe = User::factory()->enDepartamento($rm)->conRol('Jefe')->create();
        $expediente = Servicio::factory()->create(['estado_id' => $turnado->id]);
        $tipo = TipoServicio::factory()->create();

        $folioRm = $this->crearFolio($expediente, $rm);

        foreach (range(1, 2) as $numero) {
            Partida::factory()->create([
                'servicio_id' => $expediente->id,
                'numero_partida' => $numero,
                'servicio_folio_id' => $folioRm->id,
                'tipo_servicio_id' => $tipo->id,
                'departamento_id' => $rm->id,
                'estado_id' => $turnado->id,
                'concepto' => "Partida visible RM {$numero}",
            ]);
        }

        Livewire::actingAs($jefe);

        $renderizar = fn () => Livewire::test(DetalleExpediente::class, ['servicio' => $expediente])
            ->assertOk()
            ->assertSee('Partida visible RM 1')
            ->assertSee('Partida visible RM 2')
            ->assertDontSee('Partida reservada SG');

        $sinOcultas = $this->measureQueries('detalle_expediente_2_rm', $renderizar);

        $folioSg = $this->crearFolio($expediente, $sg);

        foreach (range(3, 27) as $numero) {
            Partida::factory()->create([
                'servicio_id' => $expediente->id,
                'numero_partida' => $numero,
                'servicio_folio_id' => $folioSg->id,
                'tipo_servicio_id' => $tipo->id,
                'departamento_id' => $sg->id,
                'estado_id' => $turnado->id,
                'concepto' => "Partida reservada SG {$numero}",
            ]);
        }

        $conOcultas = $this->measureQueries('detalle_expediente_2_rm_25_sg', $renderizar);

        $this->assertSame(
            $sinOcultas['queries'],
            $conOcultas['queries'],
            'Las partidas ajenas deben filtrarse en SQL sin ejecutar una consulta de autorización por cada una.',
        );
    }

    public function test_el_detalle_solo_muestra_asignaciones_activas_y_sin_finalizar_al_operativo(): void
    {
        $rm = Departamento::where('siglas', 'RM')->firstOrFail();
        $sg = Departamento::where('siglas', 'SG')->firstOrFail();
        $turnado = Estado::where('clave', 'TURNADO')->firstOrFail();
        $usuario = User::factory()->enDepartamento($rm)->conRol('Operativo')->create();
        $operativo = Operativo::create([
            'nombre' => $usuario->name,
            'departamento_id' => $rm->id,
            'user_id' => $usuario->id,
            'activo' => true,
        ]);
        $expediente = Servicio::factory()->create(['estado_id' => $turnado->id]);
        $tipo = TipoServicio::factory()->create();
        $folioRm = $this->crearFolio($expediente, $rm);
        $folioSg = $this->crearFolio($expediente, $sg);
        $conceptos = [
            'Asignacion vigente visible',
            'Asignacion inactiva oculta',
            'Asignacion finalizada oculta',
            'Partida sin asignacion oculta',
        ];

        foreach ($conceptos as $indice => $concepto) {
            $partida = Partida::factory()->create([
                'servicio_id' => $expediente->id,
                'numero_partida' => $indice + 1,
                'servicio_folio_id' => $indice === 3 ? $folioSg->id : $folioRm->id,
                'tipo_servicio_id' => $tipo->id,
                'departamento_id' => $indice === 3 ? $sg->id : $rm->id,
                'estado_id' => $turnado->id,
                'concepto' => $concepto,
            ]);

            if ($indice < 3) {
                OperativoPartida::create([
                    'partida_id' => $partida->id,
                    'operativo_id' => $operativo->id,
                    'fecha_asignacion' => now()->subDay(),
                    'activo' => $indice !== 1,
                    'fecha_finalizacion' => $indice === 2 ? now() : null,
                ]);
            }
        }

        Livewire::actingAs($usuario)
            ->test(DetalleExpediente::class, ['servicio' => $expediente])
            ->assertOk()
            ->assertSee($conceptos[0])
            ->assertDontSee($conceptos[1])
            ->assertDontSee($conceptos[2])
            ->assertDontSee($conceptos[3]);
    }

    private function crearFolio(Servicio $expediente, Departamento $departamento): ServicioFolio
    {
        return ServicioFolio::create([
            'servicio_id' => $expediente->id,
            'departamento_id' => $departamento->id,
            'ejercicio' => $expediente->ejercicio,
            'mes' => 1,
            'consecutivo' => 1,
            'folio' => "{$departamento->siglas}/01/1/{$expediente->ejercicio}",
            'fecha_asignacion' => now(),
        ]);
    }
}
