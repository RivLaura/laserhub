<?php

namespace Database\Seeders;

use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Software;
use App\Models\WorkType;
use Illuminate\Database\Seeder;

/**
 * Catálogos para los datos de prueba de IA (SCRUM-202): tecnologías, máquinas,
 * software, materiales base y tipos de trabajo. Adaptado del CatalogSeeder de TifTEST.
 *
 * Es idempotente (firstOrCreate sobre las columnas UNIQUE) y no modifica registros
 * existentes. No crea categorías: son de SCRUM-136.
 */
class AiCatalogSeeder extends Seeder
{
    private const TECHNOLOGIES = [
        'Diodo' => 'Láser de semiconductor, habitual en equipos de escritorio. Graba madera, cuero y cartón; corta materiales finos.',
        'CO2' => 'Láser de gas. Corta y graba materiales orgánicos, acrílico, vidrio y cerámica; no marca metal desnudo.',
        'Fibra' => 'Láser de estado sólido. Marca metales y plásticos técnicos con alto contraste.',
        'UV' => 'Láser ultravioleta de baja carga térmica. Marca plásticos, vidrio y materiales sensibles al calor.',
    ];

    /** @var array<int, array{0: string, 1: string, 2: string, 3: string}> marca, nombre, potencia nominal, tecnología */
    private const MACHINES = [
        ['OMTech', '60W CO2 (Ruida RDC6445)', '60W', 'CO2'],
        ['OMTech', '80W CO2 (Ruida)', '80W', 'CO2'],
        ['OMTech', '50W CO2 + Rotary Axis', '50W', 'CO2'],
        ['Glowforge', 'Pro 45W', '45W', 'CO2'],
        ['Glowforge', 'Basic 40W', '40W', 'CO2'],
        ['Thunder Laser', 'Nova 51 80W', '80W', 'CO2'],
        ['Thunder Laser', 'Nova 35 60W', '60W', 'CO2'],
        ['Raycus', '20W Fibra (JPT MOPA)', '20W', 'Fibra'],
        ['xTool', 'D1 10W', '10W', 'Diodo'],
    ];

    /** Nombre => versión (null: sin versión). */
    private const SOFTWARE = [
        'LightBurn' => null,
        'Glowforge App' => null,
        'EzCad2' => null,
        'LaserGRBL' => null,
        'Inkscape' => null,
    ];

    /** Materiales base, sin variantes: la variante, el color y el espesor van en la revisión. */
    private const MATERIALS = [
        'Madera', 'MDF', 'Cartón', 'Papel', 'Corcho', 'Acrílico', 'Goma',
        'Metal', 'Vidrio', 'Cerámica', 'Piedra', 'Cuero', 'Tela',
    ];

    private const WORK_TYPES = ['Grabado', 'Marcado', 'Corte', 'Corte y grabado'];

    public function run(): void
    {
        foreach (self::TECHNOLOGIES as $name => $description) {
            LaserTechnology::firstOrCreate(['name' => $name], ['description' => $description, 'active' => true]);
        }

        foreach (self::MACHINES as [$brand, $name, $power, $technology]) {
            Machine::firstOrCreate(['brand' => $brand, 'name' => $name], [
                'nominal_power' => $power,
                'laser_technology_id' => LaserTechnology::where('name', $technology)->value('id'),
                'active' => true,
            ]);
        }

        foreach (self::SOFTWARE as $name => $version) {
            Software::firstOrCreate(['name' => $name, 'version' => $version], ['active' => true]);
        }

        foreach (self::MATERIALS as $name) {
            Material::firstOrCreate(['name' => $name], ['active' => true]);
        }

        foreach (self::WORK_TYPES as $name) {
            WorkType::firstOrCreate(['name' => $name], ['active' => true]);
        }
    }
}
