<?php

namespace Database\Seeders;

use App\Models\LaserTechnology;
use App\Models\Material;
use App\Models\WorkType;
use Illuminate\Database\Seeder;

class FunctionalCatalogSeeder extends Seeder
{
    /** Materiales base, sin variantes: la variante, el color y el espesor van en la revisión. */
    private const MATERIALS = [
        'Madera', 'MDF', 'Cartón', 'Papel', 'Corcho', 'Acrílico', 'Goma',
        'Metal', 'Vidrio', 'Cerámica', 'Piedra', 'Cuero', 'Tela',
    ];

    private const WORK_TYPES = ['Grabado', 'Marcado', 'Corte', 'Corte y grabado'];

    private const TECHNOLOGIES = [
        'Diodo' => 'Láser de semiconductor, habitual en equipos de escritorio. Graba madera, cuero y cartón; corta materiales finos.',
        'CO2' => 'Láser de gas. Corta y graba materiales orgánicos, acrílico, vidrio y cerámica; no marca metal desnudo.',
        'Fibra' => 'Láser de estado sólido. Marca metales y plásticos técnicos con alto contraste.',
        'UV' => 'Láser ultravioleta de baja carga térmica. Marca plásticos, vidrio y materiales sensibles al calor.',
    ];

    public function run(): void
    {
        (new Material)->getConnection()->transaction(function (): void {
            foreach (self::MATERIALS as $name) {
                Material::firstOrCreate(['name' => $name], ['active' => true]);
            }

            foreach (self::WORK_TYPES as $name) {
                WorkType::firstOrCreate(['name' => $name], ['active' => true]);
            }

            foreach (self::TECHNOLOGIES as $name => $description) {
                LaserTechnology::firstOrCreate(['name' => $name], ['description' => $description, 'active' => true]);
            }
        });
    }
}
