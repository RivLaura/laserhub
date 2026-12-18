<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserSeeder extends Seeder
{
    use WithoutModelEvents;

    public const string ADMIN_EMAIL = 'valeria.molina@comunidad-laser.test';

    public const string FIRST_AUTHOR_EMAIL = 'lucia.benitez@comunidad-laser.test';

    public const string SECOND_AUTHOR_EMAIL = 'martin.aguirre@comunidad-laser.test';

    public const string UNVERIFIED_EMAIL = 'camila.rios@comunidad-laser.test';

    /** @var array<string, array{string, string, string, bool}> Nombre, apellido, rol y verificación. */
    public const PROFILES = [
        self::ADMIN_EMAIL => ['Valeria', 'Molina', 'administrador', true],
        self::FIRST_AUTHOR_EMAIL => ['Lucía', 'Benítez', 'usuario', true],
        self::SECOND_AUTHOR_EMAIL => ['Martín', 'Aguirre', 'usuario', true],
        self::UNVERIFIED_EMAIL => ['Camila', 'Ríos', 'usuario', false],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('UserSeeder solo se ejecuta en local o testing.');

            return;
        }

        [$generatedCredentials, $existingEmails] = DB::transaction(function (): array {
            $generatedCredentials = [];
            $existingEmails = [];

            foreach (self::PROFILES as $email => [$name, $lastName, $role, $verified]) {
                $verifiedAt = $verified ? now() : null;
                $configuredPassword = config($email === self::ADMIN_EMAIL ? 'demo.admin_password' : 'demo.user_password');
                $usesConfiguredPassword = is_string($configuredPassword) && $configuredPassword !== '';
                $password = $usesConfiguredPassword ? $configuredPassword : Str::password(24, symbols: false);
                $user = User::firstOrCreate(['email' => $email], [
                    'name' => $name,
                    'last_name' => $lastName,
                    'email_verified_at' => $verifiedAt,
                    'password' => $password,
                ]);

                if (! $user->wasRecentlyCreated) {
                    $existingEmails[] = $email;

                    continue;
                }

                $user->assignRole($role);
                if (! $usesConfiguredPassword) {
                    $generatedCredentials[$email] = $password;
                }
            }

            return [$generatedCredentials, $existingEmails];
        });

        DB::afterCommit(function () use ($generatedCredentials, $existingEmails): void {
            foreach ($existingEmails as $email) {
                $this->command?->warn("Cuenta existente conservada: {$email}");
            }

            foreach ($generatedCredentials as $email => $password) {
                $this->command?->info("Contraseña local de {$email}: {$password}");
            }
        });
    }
}
