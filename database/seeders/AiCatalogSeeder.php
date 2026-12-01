<?php

namespace Database\Seeders;

use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Software;
use Illuminate\Database\Seeder;

/** Complementos para SCRUM-202. Ejecutar las cargas de IA de manera serializada. */
class AiCatalogSeeder extends Seeder
{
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

    public function run(): void
    {
        if (! app()->environment(AiExperienceSeeder::ALLOWED_ENVIRONMENTS)) {
            $this->command?->warn(sprintf(
                'AiCatalogSeeder solo se ejecuta en testing (entorno actual: %s).',
                app()->environment(),
            ));

            return;
        }

        if (SampleDataSeeder::hasDemoAccounts()) {
            $this->command?->warn('La base contiene cuentas de demostración del TIF. Usá una base de testing aislada para los fixtures de IA.');

            return;
        }

        $this->call(FunctionalCatalogSeeder::class);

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
    }
}
