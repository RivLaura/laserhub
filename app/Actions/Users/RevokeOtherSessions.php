<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cierra las sesiones de una persona (salvo, si se indica, la actual). Se usa al cambiar
 * o restablecer la contraseña: una sesión robada no debe sobrevivir al cambio.
 * Solo actúa con el driver de sesión "database", que es el de la aplicación.
 */
class RevokeOtherSessions
{
    public function execute(User $user, ?string $exceptSessionId = null): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }

        $connection = config('session.connection');

        $query = DB::connection(is_string($connection) ? $connection : null)
            ->table((string) config('session.table', 'sessions'))
            ->where('user_id', $user->getAuthIdentifier());

        if ($exceptSessionId !== null) {
            $query->where('id', '!=', $exceptSessionId);
        }

        return $query->delete();
    }
}
