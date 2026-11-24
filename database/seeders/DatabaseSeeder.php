<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        // llamar al seeder de roles y permisos
        $this->call(RolePermissionSeeder::class);

        // Datos de prueba del módulo de IA (SCRUM-202): solo en el entorno local.
        if (app()->isLocal()) {
            $this->call(AiExperienceSeeder::class);
        }
    }
}
