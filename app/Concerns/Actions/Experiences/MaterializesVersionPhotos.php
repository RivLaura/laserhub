<?php

namespace App\Concerns\Actions\Experiences;

use App\Actions\Experiences\VersionApprovedExperiencePhotos;
use App\Models\ExperienceRevision;
use App\Models\Photo;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use League\Flysystem\Local\LocalFilesystemAdapter;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * @phpstan-import-type PhotoContent from VersionApprovedExperiencePhotos
 * @phpstan-import-type PhotoPlanRow from VersionApprovedExperiencePhotos
 */
trait MaterializesVersionPhotos
{
    /** @return PhotoContent */
    private function inspectVersionUpload(UploadedFile $file): array
    {
        $this->validatePhotoUpload->execute($file);
        $path = $file->getPathname();
        $image = @getimagesize($path);
        $size = @filesize($path);
        $mime = $file->getMimeType();

        if ($image === false || $image[0] <= 0 || $image[1] <= 0
            || $mime === null || $image['mime'] !== $mime || $size === false || $size <= 0) {
            throw ValidationException::withMessages(['photo' => __('experiences.photo_invalid_image')]);
        }

        if ($size > (int) config('photos.max_size_kb') * 1024) {
            throw ValidationException::withMessages(['photo' => __('experiences.photo_max_size')]);
        }

        $bytes = @file_get_contents($path, length: $size + 1);
        if ($bytes === false) {
            throw ValidationException::withMessages(['photo' => __('experiences.photo_invalid_file')]);
        }

        if (strlen($bytes) !== $size || ! $this->hasCompleteImageContainer($bytes, $mime)) {
            throw ValidationException::withMessages(['photo' => __('experiences.photo_invalid_image')]);
        }

        return ['hash' => hash('sha256', $bytes), 'mime_type' => $mime, 'file_size' => $size];
    }

    /**
     * Inspect compressed bytes within the existing upload size limit.
     * The checks validate container boundaries and require image payloads.
     */
    private function hasCompleteImageContainer(string $bytes, string $mime): bool
    {
        return match ($mime) {
            'image/png' => $this->hasCompletePng($bytes),
            'image/jpeg' => $this->hasCompleteJpeg($bytes),
            'image/webp' => $this->hasCompleteWebp($bytes),
            default => false,
        };
    }

    private function hasCompletePng(string $bytes): bool
    {
        if (! str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            return false;
        }

        $end = strlen($bytes);
        $hasImageData = false;
        for ($offset = 8; $offset <= $end - 12;) {
            $length = unpack('Nsize', $bytes, $offset)['size'] ?? -1;
            if ($length < 0 || $length > $end - $offset - 12) {
                return false;
            }

            $type = substr($bytes, $offset + 4, 4);
            if ($offset === 8 && ($type !== 'IHDR' || $length !== 13)) {
                return false;
            }

            $payload = substr($bytes, $offset + 4, $length + 4);
            if (hash('crc32b', $payload, true) !== substr($bytes, $offset + $length + 8, 4)) {
                return false;
            }

            $offset += $length + 12;
            if ($type === 'IEND') {
                return $length === 0 && $hasImageData && $offset === $end;
            }

            $hasImageData = $hasImageData || ($type === 'IDAT' && $length > 0);
        }

        return false;
    }

    private function hasCompleteJpeg(string $bytes): bool
    {
        if (! str_starts_with($bytes, "\xff\xd8")) {
            return false;
        }

        $end = strlen($bytes);
        $inScan = false;
        $hasImageData = false;
        for ($offset = 2; $offset < $end;) {
            $markerStart = strpos($bytes, "\xff", $offset);
            if ($markerStart === false || (! $inScan && $markerStart !== $offset)) {
                return false;
            }

            $hasImageData = $hasImageData || ($inScan && $markerStart > $offset);
            $offset = $markerStart + strspn($bytes, "\xff", $markerStart);
            if ($offset >= $end) {
                return false;
            }

            $marker = ord($bytes[$offset++]);
            if ($marker === 0xD9) {
                return $hasImageData;
            }

            if ($inScan && ($marker === 0 || ($marker >= 0xD0 && $marker <= 0xD7))) {
                $hasImageData = $hasImageData || $marker === 0;

                continue;
            }

            if ($marker === 0x01) {
                continue;
            }

            if ($marker === 0 || ($marker >= 0xD0 && $marker <= 0xD8) || $offset > $end - 2) {
                return false;
            }

            $length = unpack('nsize', $bytes, $offset)['size'] ?? -1;
            if ($length < 2 || $length > $end - $offset) {
                return false;
            }

            $inScan = $marker === 0xDA || ($inScan && $marker === 0xDC);
            $offset += $length;
        }

        return false;
    }

    private function hasCompleteWebp(string $bytes): bool
    {
        if (strlen($bytes) < 12 || ! str_starts_with($bytes, 'RIFF') || substr($bytes, 8, 4) !== 'WEBP') {
            return false;
        }

        $length = unpack('Vsize', $bytes, 4)['size'] ?? -1;

        return $length >= 4 && $length % 2 === 0 && $length <= strlen($bytes) - 8
            && $this->webpChunksHaveImage($bytes, 12, $length + 8, allowFrames: true);
    }

    private function webpChunksHaveImage(string $bytes, int $offset, int $end, bool $allowFrames): bool
    {
        $hasImageData = false;
        while ($offset <= $end - 8) {
            $type = substr($bytes, $offset, 4);
            $length = unpack('Vsize', $bytes, $offset + 4)['size'] ?? -1;
            $start = $offset + 8;
            $paddedLength = $length + ($length & 1);
            if ($length < 0 || $paddedLength > $end - $start) {
                return false;
            }

            if ($type === 'ANMF') {
                if (! $allowFrames || $length < 16 || ! $this->webpChunksHaveImage($bytes, $start + 16, $start + $length, allowFrames: false)) {
                    return false;
                }

                $hasImageData = true;
            }

            $hasImageData = $hasImageData
                || ($type === 'VP8 ' && $length > 10)
                || ($type === 'VP8L' && $length > 5);
            $offset = $start + $paddedLength;
        }

        return $hasImageData && $offset === $end;
    }

    /** @return PhotoContent */
    private function inspectHistoricalPhoto(ExperienceRevision $source, Photo $photo, FilesystemAdapter $disk): array
    {
        $directory = $this->versionPhotoDirectory($source).'/';
        $name = substr($photo->path, strlen($directory));

        if (! str_starts_with($photo->path, $directory) || $name === '' || $name === '.'
            || str_contains($name, '..') || str_contains($name, '/') || str_contains($name, '\\')
            || preg_match('/[\x00-\x1f\x7f]/', $name) === 1
            || ! $this->isSafeHistoricalFile($disk, $photo->path)) {
            throw $this->unusableHistoricalPhoto($photo);
        }

        try {
            $stream = $disk->readStream($photo->path);
        } catch (FilesystemException) {
            throw $this->unusableHistoricalPhoto($photo);
        }

        if (! is_resource($stream)) {
            throw $this->unusableHistoricalPhoto($photo);
        }

        $temporary = null;
        try {
            $temporary = tmpfile();
            if ($temporary === false) {
                throw new RuntimeException(__('No se pudo preparar la fotografía de la nueva revisión.'));
            }

            $limit = (int) config('photos.max_size_kb') * 1024;
            $bytes = @stream_copy_to_stream($stream, $temporary, $limit + 1);
            // A local stream may report EOF only after a read beyond its last byte.
            if ($bytes === false || $bytes === 0 || $bytes > $limit
                || (! feof($stream) && (@fread($stream, 1) !== '' || ! feof($stream)))
                || ! fflush($temporary)) {
                throw $this->unusableHistoricalPhoto($photo);
            }

            $temporaryPath = stream_get_meta_data($temporary)['uri'] ?? null;
            if (! is_string($temporaryPath)) {
                throw new RuntimeException(__('No se pudo preparar la fotografía de la nueva revisión.'));
            }

            // This is a local file created from a trusted disk stream, not an HTTP upload.
            $file = new UploadedFile($temporaryPath, $photo->file_name, test: true);

            return $this->inspectVersionUpload($file);
        } catch (ValidationException) {
            throw $this->unusableHistoricalPhoto($photo);
        } finally {
            fclose($stream);
            if (is_resource($temporary)) {
                fclose($temporary);
            }
        }
    }

    private function isSafeHistoricalFile(FilesystemAdapter $disk, string $path): bool
    {
        if (! $disk->getAdapter() instanceof LocalFilesystemAdapter) {
            return true;
        }

        $root = realpath($disk->path(''));
        $file = realpath($disk->path($path));

        return $root !== false && $file !== false && is_file($file)
            && $file === rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);
    }

    private function unusableHistoricalPhoto(Photo $photo): ValidationException
    {
        return ValidationException::withMessages([
            "photos.{$photo->id}" => __('La fotografía histórica #:id no está disponible o no es una imagen válida.', ['id' => $photo->id]),
        ]);
    }

    /** @param array<int, PhotoPlanRow> $plan */
    private function persistVersionPhotos(ExperienceRevision $target, FilesystemAdapter $disk, array $plan): void
    {
        foreach ($plan as $row) {
            $file = $row['file'];
            $content = $row['content'];
            if ($content === null) {
                throw new LogicException('The photo version plan contains an unverified file.');
            }

            $path = $this->writeVersionPhoto($target, $disk, $file, $content);

            $created = $target->photos()->create([
                'path' => $path,
                'file_name' => $file instanceof Photo ? $file->file_name : $file->getClientOriginalName(),
                'mime_type' => $content['mime_type'],
                'file_size' => $content['file_size'],
                'alt_text' => $row['alt_text'],
                'display_order' => $row['display_order'],
            ]);

            if (! $created->exists) {
                throw new RuntimeException(__('No se pudo registrar la fotografía de la nueva revisión.'));
            }
        }
    }

    /** @param PhotoContent $content */
    private function writeVersionPhoto(ExperienceRevision $target, FilesystemAdapter $disk, Photo|UploadedFile $file, array $content): string
    {
        $extension = match ($content['mime_type']) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw new LogicException('The photo version plan contains an unsupported MIME type.'),
        };

        $stream = null;
        try {
            $stream = $file instanceof Photo ? $disk->readStream($file->path) : @fopen($file->getPathname(), 'rb');
            if (! is_resource($stream)) {
                throw new RuntimeException('Could not open the verified image.');
            }

            do {
                $path = $this->versionPhotoDirectory($target).'/'.Str::uuid().'.'.$extension;
            } while ($disk->exists($path));

            DB::afterRollBack(function () use ($disk, $path): void {
                $this->removeReservedVersionPhoto($disk, $path);
            });

            if (! $disk->writeStream($path, $stream) || ! $this->matchesVersionPhoto($disk, $path, $content)) {
                throw new RuntimeException('The destination file could not be verified.');
            }

            return $path;
        } catch (Throwable $failure) {
            throw new RuntimeException(__('No se pudo guardar la fotografía de la nueva revisión.'), previous: $failure);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    private function removeReservedVersionPhoto(FilesystemAdapter $disk, string $path): void
    {
        try {
            if ($disk->exists($path) && ! $disk->delete($path)) {
                throw new RuntimeException('Storage rejected deletion of the reserved path.');
            }
        } catch (Throwable $failure) {
            try {
                report(new RuntimeException('No se pudo limpiar un archivo de la revisión fotográfica revertida.', previous: $failure));
            } catch (Throwable) {
                // A reporting failure must not replace the transaction failure.
            }
        }
    }

    /** @param PhotoContent $content */
    private function matchesVersionPhoto(FilesystemAdapter $disk, string $path, array $content): bool
    {
        $stream = $disk->readStream($path);
        if (! is_resource($stream)) {
            return false;
        }

        try {
            $hash = hash_init('sha256');
            $bytes = hash_update_stream($hash, $stream, $content['file_size'] + 1);

            return $bytes === $content['file_size'] && hash_final($hash) === $content['hash'];
        } finally {
            fclose($stream);
        }
    }

    private function versionPhotoDirectory(ExperienceRevision $revision): string
    {
        return "experiences/{$revision->experience_id}/revisions/{$revision->id}";
    }
}
