<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

/**
 * Igual que la acción de Fortify, pero las cuentas que deben tener 2FA (administradoras)
 * no pueden desactivarlo una vez confirmado. Cubre tanto la pantalla de Seguridad como
 * la ruta DELETE /user/two-factor-authentication.
 */
class DisableTwoFactorAuthenticationUnlessRequired extends DisableTwoFactorAuthentication
{
    public function __invoke($user): void
    {
        if ($user instanceof User
            && $user->requiresTwoFactor()
            && $user->hasEnabledTwoFactorAuthentication()) {
            abort(403, __('Administrators cannot turn off two-factor authentication.'));
        }

        parent::__invoke($user);
    }
}
