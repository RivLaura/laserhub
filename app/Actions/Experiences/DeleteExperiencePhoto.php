<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class DeleteExperiencePhoto
{
    public function __construct(
        private readonly LockExperienceRevision $writer = new LockExperienceRevision
    ) {}

    public function execute(
        User $user,
        ExperienceRevision $revision,
        Photo $photo
    ): void {
        [$experienceId, $revisionId] = $this->writer->identity($revision);
        [$photoRevisionId, $photoId] = $this->writer->identity($photo);

        if ($photoRevisionId !== $revisionId) {
            throw (new ModelNotFoundException)->setModel(Photo::class);
        }

        DB::transaction(function () use (
            $user,
            $experienceId,
            $revisionId,
            $photoId
        ): void {
            $currentRevision = $this->writer->editable($user, $experienceId, $revisionId);

            $currentPhoto = $currentRevision->photos()
                ->whereKey($photoId)
                ->lockForUpdate()
                ->firstOrFail();

            $path = $currentPhoto->path;

            $expectedDirectory = sprintf(
                'experiences/%d/revisions/%d/',
                $experienceId,
                $currentRevision->id
            );

            // Eliminar primero el registro dentro
            // de la transacción.
            if (! $currentPhoto->delete()) {
                throw new RuntimeException('Photo deletion was cancelled.');
            }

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
                        if (Photo::query()->where('path', $path)->exists()) {
                            return;
                        }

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
