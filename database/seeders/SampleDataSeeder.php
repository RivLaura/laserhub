<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

class SampleDataSeeder extends Seeder
{
    public static function hasDemoAccounts(): bool
    {
        return User::whereIn('email', array_keys(UserSeeder::PROFILES))->exists();
    }

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('SampleDataSeeder solo se ejecuta en local o testing.');

            return;
        }

        app(ExperienceSeeder::class)->checkCompatibility();

        $roles = Role::where('guard_name', 'web')->whereIn('name', ['usuario', 'administrador'])->count();

        if (! in_array($roles, [0, 2], true)) {
            throw new RuntimeException('La inicialización de los roles funcionales está incompleta.');
        }

        try {
            DB::transaction(function () use ($roles): void {
                if ($roles === 0) {
                    $this->call(RolePermissionSeeder::class);
                }

                $this->call([CatalogSeeder::class, UserSeeder::class, CategorySeeder::class, ExperienceSeeder::class]);
            });
        } catch (Throwable $exception) {
            if ($roles === 0) {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            }

            throw $exception;
        }
    }
}
