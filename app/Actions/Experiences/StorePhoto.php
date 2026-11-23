<?php

namespace App\Actions\Experiences;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class StorePhoto
{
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
        $disk = (string) config('photos.disk');
        $storedPath = null;

        try {
            return DB::transaction(function () use (
                $user,
                $revision,
                $file,
                $altText,
                $displayOrder,
                $disk,
                &$storedPath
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

                $this->validatePhotoUpload->execute($file);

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

                return $currentRevision->photos()->create([
                    'path' => $path,
                    'file_name' => $file->getClientOriginalName(),
                    'mime_type' => (string) $file->getMimeType(),
                    'file_size' => (int) $file->getSize(),
                    'alt_text' => $altText,
                    'display_order' => $displayOrder,
                ]);
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                Storage::disk($disk)->delete($storedPath);
            }

            throw $exception;
        }
    }
}
