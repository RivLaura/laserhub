<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfilePhotoController extends Controller
{
    /**
     * Sirve la foto de perfil de la persona autenticada desde el disco privado.
     */
    public function __invoke(Request $request): StreamedResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $path = $user->avatar_path;

        // La foto debe estar dentro del directorio de la propia persona.
        if ($path === null || ! str_starts_with($path, sprintf('users/%d/', $user->id))) {
            abort(404);
        }

        $disk = Storage::disk(User::AVATAR_DISK);

        if (! $disk->exists($path)) {
            abort(404);
        }

        return $disk->response($path, null, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
