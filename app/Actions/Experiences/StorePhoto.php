<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class StorePhoto
{
    private const int MAX_DISPLAY_ORDER = 4294967295;

    public function __construct(
        private readonly ValidatePhotoUpload $validatePhotoUpload
    ) {}

    /**
     * @throws Throwable
     */
    public function execute(
        User $user,
        ExperienceRevision $revision,
        UploadedFile $file,
        ?string $altText = null,
        ?int $displayOrder = null
    ): Photo {
        $revisionId = $revision->getRawOriginal('id');
        $experienceId = $revision->getRawOriginal('experience_id');

        if (! $revision->exists || $revisionId === null || $experienceId === null
            || $revision->isDirty(['id', 'experience_id'])) {
            throw (new ModelNotFoundException)->setModel(ExperienceRevision::class);
        }

        $disk = (string) config('photos.disk');
        $storedPath = null;

        try {
            return DB::transaction(function () use (
                $user,
                $revisionId,
                $experienceId,
                $file,
                $altText,
                $displayOrder,
                $disk,
                &$storedPath
            ): Photo {
                $experience = Experience::query()
                    ->whereKey($experienceId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $currentRevision = $experience->revisions()
                    ->whereKey($revisionId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $currentRevision->setRelation('experience', $experience);

                $latestRevision = $experience->revisions()
                    ->orderByDesc('version_number')
                    ->lockForUpdate()
                    ->first();

                // An outer InnoDB transaction may have opened an older snapshot before taking the lock.
                if (! $currentRevision->is($latestRevision)
                    || $currentRevision->moderations()->lockForUpdate()->first() !== null) {
                    throw new AuthorizationException;
                }

                Gate::forUser($user)->authorize(
                    'update',
                    $currentRevision
                );

                $this->validatePhotoUpload->execute($file);

                $displayOrder ??= $this->nextDisplayOrder($currentRevision);

                if ($displayOrder < 0 || $displayOrder > self::MAX_DISPLAY_ORDER) {
                    throw ValidationException::withMessages([
                        'display_order' => __('La posición de la fotografía debe estar entre 0 y 4294967295.'),
                    ]);
                }

                $directory = sprintf(
                    'experiences/%d/revisions/%d',
                    $experience->id,
                    $currentRevision->id
                );

                $path = $file->store($directory, $disk);

                if ($path === false) {
                    throw new RuntimeException(
                        'No se pudo almacenar la fotografía.'
                    );
                }

                $storedPath = $path;

                DB::afterRollBack(function () use ($disk, $path): void {
                    try {
                        $storage = Storage::disk($disk);

                        if ($storage->exists($path) && ! $storage->delete($path)) {
                            report(new RuntimeException(
                                'No se pudo eliminar la fotografía tras revertir la transacción.'
                            ));
                        }
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                });

                $photo = $currentRevision->photos()->create([
                    'path' => $path,
                    'file_name' => $file->getClientOriginalName(),
                    'mime_type' => (string) $file->getMimeType(),
                    'file_size' => (int) $file->getSize(),
                    'alt_text' => $altText,
                    'display_order' => $displayOrder,
                ]);

                if (! $photo->exists) {
                    throw new RuntimeException('No se pudo registrar la fotografía.');
                }

                return $photo;
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                Storage::disk($disk)->delete($storedPath);
            }

            throw $exception;
        }
    }

    private function nextDisplayOrder(ExperienceRevision $revision): int
    {
        $photos = $revision->photos()
            ->orderBy('display_order')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $maximum = $photos->last()?->display_order;

        if ($maximum === null) {
            return 1;
        }

        if ($maximum < self::MAX_DISPLAY_ORDER) {
            return $maximum + 1;
        }

        if ($photos->count() >= self::MAX_DISPLAY_ORDER) {
            throw ValidationException::withMessages([
                'display_order' => __('No hay posiciones disponibles para agregar otra fotografía.'),
            ]);
        }

        foreach ($photos as $index => $photo) {
            if (! $photo->update(['display_order' => $index + 1])) {
                throw new RuntimeException('No se pudo actualizar la posición de la fotografía.');
            }
        }

        return $photos->count() + 1;
    }
}
