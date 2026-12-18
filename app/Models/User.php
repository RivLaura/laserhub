<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * @property int $id
 * @property string $name
 * @property string $last_name
 * @property string|null $avatar_path
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'last_name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, TwoFactorAuthenticatable;

    public const string VERIFICATION_MAIL_FAILED = 'verification-mail-failed';

    /** Disco privado donde se guardan las fotos de perfil. */
    public const string AVATAR_DISK = 'avatars';

    protected static function booted(): void
    {
        // Al eliminar la cuenta se elimina también su foto de perfil.
        static::deleted(function (User $user): void {
            if ($user->avatar_path !== null) {
                Storage::disk(self::AVATAR_DISK)->delete($user->avatar_path);
            }
        });
    }

    /**
     * URL de la foto de perfil de la persona autenticada, o null si no tiene.
     * Se sirve por una ruta autenticada; el parámetro v evita la caché al reemplazarla.
     */
    public function avatarUrl(): ?string
    {
        if ($this->avatar_path === null) {
            return null;
        }

        return route('profile.photo', ['v' => substr(md5($this->avatar_path), 0, 10)]);
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token, $this->name));
    }

    public function sendEmailVerificationNotification(): void
    {
        request()->attributes->remove(self::VERIFICATION_MAIL_FAILED);

        try {
            parent::sendEmailVerificationNotification();
        } catch (TransportExceptionInterface) {
            Log::warning('Email verification notification failed at the mail transport.');
            request()->attributes->set(self::VERIFICATION_MAIL_FAILED, true);
        }
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Indica si la cuenta debe tener la verificación en dos pasos activa para usar la
     * aplicación: hoy, las cuentas con rol administrador (config security.two_factor),
     * siempre que la función de Fortify esté activa.
     */
    public function requiresTwoFactor(): bool
    {
        return Features::enabled(Features::twoFactorAuthentication())
            && config('security.two_factor.required_for_admins') === true
            && $this->hasRole('administrador');
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /**
     * @return HasMany<Experience, $this>
     */
    public function experiences(): HasMany
    {
        return $this->hasMany(Experience::class);
    }

    /**
     * @return HasMany<Moderation, $this>
     */
    public function moderations(): HasMany
    {
        return $this->hasMany(Moderation::class, 'moderator_id');
    }
}
