<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ReplacePhoto
{
    public function __construct(
        private readonly ValidatePhotoUpload $validatePhotoUpload
    ) {}

    /**
     * @throws Throwable
     */
    public function execute(
        User $user,
        Photo $photo,
        UploadedFile $file,
        ?string $altText = null,
        ?int $displayOrder = null
    ): Photo {
        $revision = $photo->experienceRevision()->firstOrFail();

        $directory = sprintf(
            'experiences/%d/revisions/%d',
            $revision->experience_id,
            $revision->id
        );

        $disk = (string) config('photos.disk');
        $newPath = null;

        try {
            return DB::transaction(function () use (
                $user,
                $photo,
                $revision,
                $file,
                $altText,
                $displayOrder,
                $directory,
                $disk,
                &$newPath
            ): Photo {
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
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->validatePhotoUpload->execute($file);

                $path = $file->store($directory, $disk);

                if ($path === false) {
                    throw new RuntimeException(
                        'No se pudo almacenar la nueva fotografía.'
                    );
                }

                $newPath = $path;

                // Si se revierte la transacción, eliminar
                // el archivo nuevo que ya fue almacenado.
                DB::afterRollBack(function () use ($disk, $path): void {
                    try {
                        Storage::disk($disk)->delete($path);
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                });

                $oldPath = $currentPhoto->path;

                $currentPhoto->update([
                    'path' => $path,
                    'file_name' => $file->getClientOriginalName(),
                    'mime_type' => (string) $file->getMimeType(),
                    'file_size' => (int) $file->getSize(),
                    'alt_text' => $altText ?? $currentPhoto->alt_text,
                    'display_order' => $displayOrder
                        ?? $currentPhoto->display_order,
                ]);

                // El archivo anterior solo podrá eliminarse
                // después de confirmar todas las transacciones.
                if (
                    $oldPath !== $path
                    && str_starts_with($oldPath, $directory.'/')
                    && ! str_contains($oldPath, '..')
                    && ! str_contains($oldPath, '\\')
                ) {
                    DB::afterCommit(function () use ($disk, $oldPath): void {
                        try {
                            // No eliminar archivos que todavía
                            // estén referenciados por otra foto.
                            if (
                                Photo::query()
                                    ->where('path', $oldPath)
                                    ->exists()
                            ) {
                                return;
                            }

                            if (! Storage::disk($disk)->delete($oldPath)) {
                                report(new RuntimeException(
                                    'No se pudo eliminar la fotografía reemplazada.'
                                ));
                            }
                        } catch (Throwable $exception) {
                            report($exception);
                        }
                    });
                }

                return $currentPhoto->refresh();
            });
        } catch (Throwable $exception) {
            // Compensación ante errores de la operación.
            if ($newPath !== null) {
                try {
                    Storage::disk($disk)->delete($newPath);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            throw $exception;
        }
    }
}
