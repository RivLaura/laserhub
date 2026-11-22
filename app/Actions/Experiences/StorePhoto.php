<?php

namespace App\Actions\Experiences;

use App\Models\ExperienceRevision;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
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
        Gate::forUser($user)->authorize('update', $revision);

        $this->validatePhotoUpload->execute($file);

        $directory = sprintf(
            'experiences/%d/revisions/%d',
            $revision->experience_id,
            $revision->id
        );

        $path = $file->store($directory, 'public');

        if ($path === false) {
            throw new RuntimeException('No se pudo almacenar la fotografía.');
        }

        try {
            return $revision->photos()->create([
                'path' => $path,
                'file_name' => $file->getClientOriginalName(),
                'mime_type' => (string) $file->getMimeType(),
                'file_size' => (int) $file->getSize(),
                'alt_text' => $altText,
                'display_order' => $displayOrder,
            ]);
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($path);

            throw $exception;
        }
    }
}
