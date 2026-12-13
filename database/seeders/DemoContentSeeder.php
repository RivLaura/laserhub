<?php

namespace Database\Seeders;

use App\Models\Experience;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Carga en producción las experiencias de demostración ya aprobadas.
 *
 * Solo corre con DEMO_CONTENT_ENABLED=true. Reutiliza los escenarios de
 * ExperienceSeeder (quedan afuera borradores, pendientes, rechazadas,
 * modificadas y borradas), crea las máquinas y programas que esas fichas
 * necesitan y las cuentas autoras con una contraseña aleatoria que nadie
 * conoce. Es idempotente: una ficha cuyo título ya existe no se repite.
 */
class DemoContentSeeder extends ExperienceSeeder
{
    /** @var array<string, array{string, string}> Correo => nombre y apellido de las autoras. */
    private const array AUTHORS = [
        UserSeeder::FIRST_AUTHOR_EMAIL => ['Lucía', 'Benítez'],
        UserSeeder::SECOND_AUTHOR_EMAIL => ['Martín', 'Aguirre'],
    ];

    public function __construct(private readonly string $moderatorEmail) {}

    public function run(): void
    {
        if (config('demo.content_enabled') !== true) {
            throw new RuntimeException('La carga de demostración no está habilitada (DEMO_CONTENT_ENABLED).');
        }

        DB::transaction(function (): void {
            $moderator = $this->moderator();

            (new CatalogSeeder)->seedCatalog();

            $authors = [];
            foreach (self::AUTHORS as $email => [$name, $lastName]) {
                $authors[$email] = $this->author($email, $name, $lastName);
            }

            foreach ($this->scenarios() as $asset => $scenario) {
                if (! in_array($scenario['state'] ?? null, [null, 'corrected'], true) || $this->exists($scenario['title'])) {
                    continue;
                }

                $author = $authors[$scenario['author']] ?? throw new RuntimeException('Falta una cuenta autora de la demostración.');
                $this->seedScenario($author, $moderator, $asset, $scenario);
            }
        });
    }

    private function moderator(): User
    {
        $moderator = User::where('email', $this->moderatorEmail)->first();

        if ($moderator === null || ! $moderator->hasRole('administrador', 'web') || ! $moderator->hasVerifiedEmail()) {
            throw new RuntimeException('El moderador debe ser un administrador existente con el correo verificado.');
        }

        return $moderator;
    }

    private function author(string $email, string $name, string $lastName): User
    {
        $user = User::where('email', $email)->first();

        if ($user !== null) {
            return $user;
        }

        $user = new User;
        $user->forceFill([
            'name' => $name,
            'last_name' => $lastName,
            'email' => $email,
            'email_verified_at' => now(),
            'password' => Str::password(64),
        ])->save();
        $user->assignRole('usuario');

        return $user;
    }

    private function exists(string $title): bool
    {
        return Experience::withTrashed()
            ->whereHas('revisions', fn ($revisions) => $revisions->where('version_number', 1)->where('title', $title))
            ->exists();
    }
}
