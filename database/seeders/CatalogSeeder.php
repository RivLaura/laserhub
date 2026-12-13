<?php

namespace Database\Seeders;

use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Software;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CatalogSeeder extends Seeder
{
    /** @var array<string, array{string, string, string}> Tecnología => marca, modelo y potencia nominal. */
    public const MACHINES = [
        'Diodo' => ['xTool', 'D1 10W', '10W'],
        'CO2' => ['OMTech', '80W CO2 (Ruida)', '80W'],
        'Fibra' => ['Raycus', '20W Fibra (JPT MOPA)', '20W'],
        'UV' => ['Equipo didáctico', 'Marcadora UV', '5W'],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $this->seedCatalog();
    }

    /** Carga las máquinas y programas de la demostración, sin comprobar el entorno. */
    public function seedCatalog(): void
    {
        DB::transaction(function (): void {
            $this->call(FunctionalCatalogSeeder::class);

            foreach (self::MACHINES as $technology => [$brand, $name, $power]) {
                $laser = LaserTechnology::where('name', $technology)->firstOrFail();
                $machine = Machine::firstOrCreate(['brand' => $brand, 'name' => $name], [
                    'laser_technology_id' => $laser->id,
                    'nominal_power' => $power,
                    'active' => true,
                ]);

                if (! $laser->active || ! $machine->active || (int) $machine->laser_technology_id !== $laser->id) {
                    throw new RuntimeException("La máquina {$brand} {$name} o su tecnología es incompatible con la carga de demostración.");
                }
            }

            foreach (['LightBurn', 'LaserGRBL', 'EzCad2'] as $name) {
                $software = Software::firstOrCreate(['name' => $name, 'version' => null], ['active' => true]);

                if (! $software->active) {
                    throw new RuntimeException("El software {$name} está inactivo.");
                }
            }
        });
    }
}
