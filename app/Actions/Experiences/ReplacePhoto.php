<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ReplacePhoto
{
    public function __construct(
        private readonly ValidatePhotoUpload $validatePhotoUpload,
        private readonly LockExperienceRevision $writer = new LockExperienceRevision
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
        [$revisionId, $photoId] = $this->writer->identity($photo);
        $revision = ExperienceRevision::query()->findOrFail($revisionId);
        $experienceId = $revision->experience_id;
        $disk = (string) config('photos.disk');

        return DB::transaction(function () use (
            $user,
            $experienceId,
            $revisionId,
            $photoId,
            $file,
            $altText,
            $displayOrder,
            $disk
        ): Photo {
            $currentRevision = $this->writer->editable($user, $experienceId, $revisionId);
            $currentPhoto = $currentRevision->photos()
                ->whereKey($photoId)
                ->lockForUpdate()
                ->firstOrFail();

            $directory = sprintf('experiences/%d/revisions/%d', $experienceId, $revisionId);

            $this->validatePhotoUpload->execute($file);

            $path = $file->store($directory, $disk);

            if ($path === false) {
                throw new RuntimeException(
                    'No se pudo almacenar la nueva fotografía.'
                );
            }

            // Si se revierte la transacción, eliminar
            // el archivo nuevo que ya fue almacenado.
            DB::afterRollBack(function () use ($disk, $path): void {
                try {
                    $storage = Storage::disk($disk);

                    if ($storage->exists($path) && ! $storage->delete($path)) {
                        report(new RuntimeException('No se pudo eliminar la fotografía tras revertir la transacción.'));
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
            });

            $oldPath = $currentPhoto->path;

            if (! $currentPhoto->update([
                'path' => $path,
                'file_name' => $file->getClientOriginalName(),
                'mime_type' => (string) $file->getMimeType(),
                'file_size' => (int) $file->getSize(),
                'alt_text' => $altText ?? $currentPhoto->alt_text,
                'display_order' => $displayOrder
                    ?? $currentPhoto->display_order,
            ])) {
                throw new RuntimeException('Photo replacement was cancelled.');
            }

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

            return $currentPhoto->refreshForUpdate();
        });
    }
}
