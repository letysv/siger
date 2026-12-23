<?php

namespace Database\Seeders;

use App\Models\Area;
use Illuminate\Database\Seeder;

class AreasInicialesSeeder extends Seeder
{
    public function run(): void
    {
        $areas = [
            ['clave' => 'AREA-01', 'nombre' => 'Almacén', 'tipo_area' => 'Área'],
            ['clave' => 'AREA-02', 'nombre' => 'Análisis y Diseño de Sistemas', 'tipo_area' => 'Área'],
            ['clave' => 'AREA-03', 'nombre' => 'Archivo', 'tipo_area' => 'Área'],
            ['clave' => 'AREA-04', 'nombre' => 'Asesores de MORENA', 'tipo_area' => 'Grupo Legislativo'],
            ['clave' => 'AREA-05', 'nombre' => 'Asesores Grupo Legislativo PAN', 'tipo_area' => 'Grupo Legislativo'],
            ['clave' => 'AREA-06', 'nombre' => 'Asesores PRI', 'tipo_area' => 'Grupo Legislativo'],
            ['clave' => 'AREA-07', 'nombre' => 'Ayudantía', 'tipo_area' => 'Área'],
            ['clave' => 'AREA-08', 'nombre' => 'Com. Social MORENA', 'tipo_area' => 'Grupo Legislativo'],
            ['clave' => 'AREA-09', 'nombre' => 'Coordinación de Archivo, Biblioteca y Hemeroteca', 'tipo_area' => 'Coordinación'],
            ['clave' => 'AREA-10', 'nombre' => 'Coordinación de Comunicación Social', 'tipo_area' => 'Coordinación'],
            ['clave' => 'AREA-11', 'nombre' => 'Coordinación de Informática', 'tipo_area' => 'Coordinación'],
            ['clave' => 'AREA-12', 'nombre' => 'Coordinación de Investigaciones Legislativas', 'tipo_area' => 'Coordinación'],
            ['clave' => 'AREA-13', 'nombre' => 'Departamento de Adquisiciones', 'tipo_area' => 'Departamento'],
            ['clave' => 'AREA-14', 'nombre' => 'Departamento de Amparos', 'tipo_area' => 'Departamento'],
            ['clave' => 'AREA-15', 'nombre' => 'Departamento de Asistencia a Comisiones', 'tipo_area' => 'Departamento'],
            ['clave' => 'AREA-16', 'nombre' => 'Departamento de Asistencia a Sesiones', 'tipo_area' => 'Departamento'],
            ['clave' => 'AREA-17', 'nombre' => 'Departamento de Auditoría y Análisis de la Cuenta Pública', 'tipo_area' => 'Departamento'],
            ['clave' => 'AREA-18', 'nombre' => 'Departamento de Caja', 'tipo_area' => 'Departamento'],
            ['clave' => 'AREA-19', 'nombre' => 'Departamento de Capacitación, Asesoría, Revisión y Supervisión Legislativa', 'tipo_area' => 'Departamento'],
            ['clave' => 'AREA-20', 'nombre' => 'Departamento de Contabilidad', 'tipo_area' => 'Departamento'],
            ['clave' => 'AREA-21', 'nombre' => 'Departamento de Control de Personal', 'tipo_area' => 'Departamento'],
            ['clave' => 'AREA-22', 'nombre' => 'Departamento de Diario de los Debates', 'tipo_area' => 'Departamento'],
            ['clave' => 'AREA-23', 'nombre' => 'Departamento de Finanzas', 'tipo_area' => 'Departamento'],
            ['clave' => 'AREA-24', 'nombre' => 'Departamento de Fondo Legal', 'tipo_area' => 'Departamento'],
            ['clave' => 'AREA-25', 'nombre' => 'Departamento de Nómina', 'tipo_area' => 'Departamento'],
        ];

        foreach ($areas as $item) {
            Area::firstOrCreate(
                ['clave' => $item['clave']],
                [
                    'nombre' => $item['nombre'],
                    'titular' => null,
                    'tipo_area' => $item['tipo_area'],
                    'activo' => true,
                ]
            );
        }
    }
}
