<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class DeleteExperiencePhoto
{
    public function execute(
        User $user,
        ExperienceRevision $revision,
        Photo $photo
    ): void {
        DB::transaction(function () use (
            $user,
            $revision,
            $photo
        ): void {
            $experience = Experience::query()
                ->whereKey($revision->experience_id)
                ->lockForUpdate()
                ->firstOrFail();

            $currentRevision = $experience->revisions()
                ->whereKey($revision->id)
                ->firstOrFail();

            Gate::forUser($user)->authorize(
                'update',
                $currentRevision
            );

            $currentPhoto = $currentRevision->photos()
                ->whereKey($photo->id)
                ->firstOrFail();

            $path = $currentPhoto->path;

            $expectedDirectory = sprintf(
                'experiences/%d/revisions/%d/',
                $experience->id,
                $currentRevision->id
            );

            // Eliminar primero el registro dentro
            // de la transacción.
            $currentPhoto->delete();

            // No permitir que una ruta almacenada
            // incorrectamente borre archivos ajenos.
            $fileName = substr(
                $path,
                strlen($expectedDirectory)
            );

            if (
                ! str_starts_with($path, $expectedDirectory)
                || $fileName === ''
                || str_contains($fileName, '..')
                || str_contains($fileName, '/')
                || str_contains($fileName, '\\')
            ) {
                report(new RuntimeException(
                    'La fotografía eliminada tenía una ruta de almacenamiento inválida.'
                ));

                return;
            }

            // El archivo físico solo se elimina
            // después del commit definitivo.
            DB::afterCommit(
                static function () use ($path): void {
                    try {
                        $disk = Storage::disk(
                            (string) config('photos.disk')
                        );

                        if (
                            $disk->exists($path)
                            && ! $disk->delete($path)
                        ) {
                            report(new RuntimeException(
                                'No se pudo eliminar el archivo físico de la fotografía.'
                            ));
                        }
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                }
            );
        });
    }
}
