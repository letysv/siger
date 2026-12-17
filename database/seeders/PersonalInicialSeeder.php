<?php

namespace Database\Seeders;

use App\Models\Departamento;
use App\Models\Operativo;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Carga inicial de personal operativo, recepción, jefaturas y administración (Subentrega 1C).
 */
class PersonalInicialSeeder extends Seeder
{
    public function run(): void
    {
        $credencialesNuevas = [];

        DB::transaction(function () use (&$credencialesNuevas): void {
            $departamentos = Departamento::whereIn('siglas', ['RM', 'SG', 'ADQ', Departamento::SIGLAS_DIRECCION])
                ->get()
                ->keyBy('siglas');

            $titulares = [
                'RM' => 'Nazly Jazmín Delfín González',
                'SG' => 'Héctor López Alba',
                'ADQ' => 'Antonino Jarquín Merino',
            ];

            foreach ($titulares as $siglas => $titular) {
                if (isset($departamentos[$siglas])) {
                    $departamentos[$siglas]->update(['titular_responsable' => $titular]);
                }
            }

            foreach ($this->registros() as $registro) {
                $departamentoId = $registro['department'] !== null
                    ? $departamentos->get($registro['department'])?->id
                    : null;

                $usuario = User::where('username', $registro['user_data']['username'])->first();

                if ($usuario === null) {
                    $userData = $registro['user_data'];
                    $password = $userData['password'];
                    $userData['password'] = Hash::make($password);
                    $userData['email'] = null;
                    $userData['email_verified_at'] = now();
                    $userData['departamento_id'] = $departamentoId;
                    $userData['activo'] = true;

                    $usuario = User::create($userData);

                    if (app()->environment('local')) {
                        $credencialesNuevas[] = [
                            'username' => $userData['username'],
                            'password' => $password,
                        ];
                    }
                } else {
                    $usuario->update([
                        'name' => $registro['user_data']['name'],
                        'departamento_id' => $departamentoId,
                    ]);
                }

                $usuario->syncRoles([$registro['role']]);

                if ($registro['role'] === 'Operativo' && $departamentoId !== null) {
                    Operativo::updateOrCreate(
                        ['user_id' => $usuario->id],
                        [
                            'nombre' => $registro['user_data']['name'],
                            'departamento_id' => $departamentoId,
                            'activo' => true,
                        ]
                    );
                }
            }
        });

        if ($credencialesNuevas !== [] && app()->environment('local') && $this->command !== null) {
            $this->command->warn('Credenciales generadas para cuentas nuevas (guárdalas ahora; no se volverán a mostrar):');

            foreach ($credencialesNuevas as $credencial) {
                $this->command->line($credencial['username'].' : '.$credencial['password']);
            }
        }
    }

    /**
     * @return list<array{
     *     user_data: array{name: string, username: string, password: string},
     *     role: string,
     *     department: ?string
     * }>
     */
    private function registros(): array
    {
        $password = fn (): string => app()->environment('testing')
            ? 'password'
            : Str::password(24);

        return [
            // Dirección de Recursos Materiales y Servicios Generales
            [
                'user_data' => ['name' => 'Ana Patricia González Bautista', 'username' => 'agonzalez', 'password' => $password()],
                'role' => 'Administrador',
                'department' => Departamento::SIGLAS_DIRECCION,
            ],
            [
                'user_data' => ['name' => 'Luis Uriel Valerio Martínez', 'username' => 'lvalerio', 'password' => $password()],
                'role' => 'Recepción/Coordinador',
                'department' => Departamento::SIGLAS_DIRECCION,
            ],
            [
                'user_data' => ['name' => 'Sinaid Rodríguez López', 'username' => 'srodriguez', 'password' => $password()],
                'role' => 'Recepción/Coordinador',
                'department' => Departamento::SIGLAS_DIRECCION,
            ],
            [
                'user_data' => ['name' => 'José Luis Barrera Barradas', 'username' => 'jbarrera', 'password' => $password()],
                'role' => 'Operativo',
                'department' => Departamento::SIGLAS_DIRECCION,
            ],
            [
                'user_data' => ['name' => 'Eduardo Lorenzana Tejeda', 'username' => 'elorenzana', 'password' => $password()],
                'role' => 'Operativo',
                'department' => Departamento::SIGLAS_DIRECCION,
            ],

            // Departamento de Recursos Materiales (RM)
            [
                'user_data' => ['name' => 'Nazly Jazmín Delfín González', 'username' => 'ndelfin', 'password' => $password()],
                'role' => 'Jefe',
                'department' => 'RM',
            ],
            [
                'user_data' => ['name' => 'Azael Fernández Delgado', 'username' => 'afernandez', 'password' => $password()],
                'role' => 'Recepción/Coordinador',
                'department' => 'RM',
            ],
            [
                'user_data' => ['name' => 'Mariana Saraí Pérez Méndez', 'username' => 'mperez', 'password' => $password()],
                'role' => 'Recepción/Coordinador',
                'department' => 'RM',
            ],
            [
                'user_data' => ['name' => 'Elí García Gallardo', 'username' => 'egarcia', 'password' => $password()],
                'role' => 'Recepción/Coordinador',
                'department' => 'RM',
            ],
            [
                'user_data' => ['name' => 'Alejandro Rosas Lorenzo', 'username' => 'arosas', 'password' => $password()],
                'role' => 'Recepción/Coordinador',
                'department' => 'RM',
            ],
            [
                'user_data' => ['name' => 'Jorge Malpica Vera', 'username' => 'jmalpica', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'RM',
            ],
            [
                'user_data' => ['name' => 'Dulce Irais Campos Guevara', 'username' => 'dcampos', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'RM',
            ],
            [
                'user_data' => ['name' => 'Alberto Sánchez Ruiz', 'username' => 'asanchez', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'RM',
            ],
            [
                'user_data' => ['name' => 'José Manuel Rodríguez Hernández', 'username' => 'jrodriguez', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'RM',
            ],
            [
                'user_data' => ['name' => 'Filiberto Ruiz Vargas', 'username' => 'fruiz', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'RM',
            ],
            [
                'user_data' => ['name' => 'Michelle Cuallo Nieda', 'username' => 'mcuallo', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'RM',
            ],
            [
                'user_data' => ['name' => 'Lucila Colorado Ortíz', 'username' => 'lcolorado', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'RM',
            ],
            [
                'user_data' => ['name' => 'Oscar Hernández Hernández', 'username' => 'ohernandez', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'RM',
            ],

            // Departamento de Servicios Generales (SG)
            [
                'user_data' => ['name' => 'Héctor López Alba', 'username' => 'hlopez', 'password' => $password()],
                'role' => 'Jefe',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Martha Valdés', 'username' => 'mvaldes', 'password' => $password()],
                'role' => 'Recepción/Coordinador',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Carolina Hernández', 'username' => 'chernandez', 'password' => $password()],
                'role' => 'Recepción/Coordinador',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Reynaldo Gómez', 'username' => 'rgomez', 'password' => $password()],
                'role' => 'Recepción/Coordinador',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Dulce Arenas', 'username' => 'darenas', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Ilse Herrera', 'username' => 'iherrera', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Nicolás Hernández', 'username' => 'nhernandez', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Rafael Suárez', 'username' => 'rsuarez', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Jaime Libreros', 'username' => 'jlibreros', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Marco Antonio Guzmán', 'username' => 'mguzman', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Pedro Hernández', 'username' => 'phernandez', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Víctor Rosas', 'username' => 'vrosas', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Felipe Rivas', 'username' => 'frivas', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Jesús Contreras', 'username' => 'jcontreras', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Galdino Jiménez', 'username' => 'gjimenez', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Jaime García', 'username' => 'jgarcia', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Juan Carlos Cervantes', 'username' => 'jcervantes', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'José Juan Viveros', 'username' => 'jviveros', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Naim Arellano', 'username' => 'narellano', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Javier Martínez', 'username' => 'jmartinez', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Fernando Díaz', 'username' => 'fdiaz', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Fernando Huesca', 'username' => 'fhuesca', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Ángel Hernández', 'username' => 'ahernandez', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Julio Montalvo', 'username' => 'jmontalvo', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],
            [
                'user_data' => ['name' => 'Francisco Quiroz', 'username' => 'fquiroz', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'SG',
            ],

            // Departamento de Adquisiciones (ADQ)
            [
                'user_data' => ['name' => 'Antonino Jarquín Merino', 'username' => 'ajarquin', 'password' => $password()],
                'role' => 'Jefe',
                'department' => 'ADQ',
            ],
            [
                'user_data' => ['name' => 'Ana Patricia Figueroa Blanco', 'username' => 'afigueroa', 'password' => $password()],
                'role' => 'Recepción/Coordinador',
                'department' => 'ADQ',
            ],
            [
                'user_data' => ['name' => 'Félix Morales Cortés', 'username' => 'fmorales', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'ADQ',
            ],
            [
                'user_data' => ['name' => 'Guillermo Iván Hernández Domínguez', 'username' => 'ghernandez', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'ADQ',
            ],
            [
                'user_data' => ['name' => 'Grisel Viridiana García Ortigoza', 'username' => 'ggarcia', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'ADQ',
            ],
            [
                'user_data' => ['name' => 'Janeth Martínez López', 'username' => 'jmartinezl', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'ADQ',
            ],
            [
                'user_data' => ['name' => 'José Antonio Filobello Viveros', 'username' => 'jfilobello', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'ADQ',
            ],
            [
                'user_data' => ['name' => 'Emiliano Alfredo Raya López', 'username' => 'eraya', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'ADQ',
            ],
            [
                'user_data' => ['name' => 'Raquel Valdelamar Quiroz', 'username' => 'rvaldelamar', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'ADQ',
            ],
            [
                'user_data' => ['name' => 'Cruz Leopoldo Castillo Grajales', 'username' => 'ccastillo', 'password' => $password()],
                'role' => 'Operativo',
                'department' => 'ADQ',
            ],
        ];
    }
}
