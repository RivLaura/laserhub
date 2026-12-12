<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ai\Knowledge\PublishableExperiences;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserPhotoController extends Controller
{
    /**
     * Sirve la foto de perfil de quien publicó experiencias en la comunidad.
     * Solo se muestra a personas autenticadas y solo si el usuario tiene al menos
     * una experiencia publicada (o si es la propia persona). Quien administra usuarios la ve siempre.
     */
    public function __invoke(Request $request, User $user, PublishableExperiences $publishableExperiences): StreamedResponse
    {
        $viewer = $request->user();

        abort_unless($viewer instanceof User, 401);

        $isPublicAuthor = $viewer->is($user)
            || Gate::forUser($viewer)->allows('viewAdminList', User::class)
            || $publishableExperiences->query()->where('experiences.user_id', $user->id)->exists();

        $path = $user->avatar_path;

        // La foto debe estar dentro del directorio del propio usuario.
        if (! $isPublicAuthor || $path === null || ! str_starts_with($path, sprintf('users/%d/', $user->id))) {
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
