<?php

namespace App\Actions\Experiences;

use App\Concerns\Actions\Experiences\CreatesApprovedExperienceVersion;
use App\Concerns\Actions\Experiences\MaterializesVersionPhotos;
use App\Models\ExperienceRevision;
use App\Models\Photo;
use App\Models\User;
use App\Validators\ExperienceTechnicalDataValidator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type PhotoContent array{hash: string, mime_type: string, file_size: int}
 * @phpstan-type PhotoPlanRow array{file: Photo|UploadedFile, alt_text: string|null, display_order: int|null, content: PhotoContent|null}
 */
class VersionApprovedExperiencePhotos
{
    use CreatesApprovedExperienceVersion;
    use MaterializesVersionPhotos;

    private const int MAX_DISPLAY_ORDER = 4294967295;

    public function __construct(
        private readonly ValidatePhotoUpload $validatePhotoUpload,
        private readonly ExperienceTechnicalDataValidator $technicalValidator,
        private readonly LockExperienceRevision $writer,
    ) {}

    public function execute(User $author, int $experienceId, int $sourceRevisionId, PhotoChange $change): ExperienceVersionResult
    {
        return DB::transaction(function () use ($author, $experienceId, $sourceRevisionId, $change): ExperienceVersionResult {
            [$experience, $source] = $this->lockApprovedSource($author, $experienceId, $sourceRevisionId);
            $disk = Storage::disk((string) config('photos.disk'));
            $plan = $this->planPhotoVersion($source, $change, $disk);

            if ($plan === null) {
                return new ExperienceVersionResult(false, $source);
            }

            foreach ($plan as &$row) {
                if ($row['file'] instanceof Photo) {
                    $row['content'] = $this->inspectHistoricalPhoto($source, $row['file'], $disk);
                }
            }
            unset($row);

            $target = $this->createApprovedVersion(
                $experience,
                $source,
                [],
                beforePending: function (ExperienceRevision $target) use ($disk, $plan): void {
                    $this->persistVersionPhotos($target, $disk, $plan);
                },
            );

            return new ExperienceVersionResult(true, $target);
        });
    }

    /** @return array<int, PhotoPlanRow>|null */
    private function planPhotoVersion(ExperienceRevision $source, PhotoChange $change, FilesystemAdapter $disk): ?array
    {
        $plan = $source->photos()
            ->orderBy('display_order')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->mapWithKeys(fn (Photo $photo): array => [$photo->id => [
                'file' => $photo,
                'alt_text' => $photo->alt_text,
                'display_order' => $photo->display_order,
                'content' => null,
            ]])->all();

        if ($change->type === PhotoChangeType::Add) {
            return $this->appendVersionPhotos($plan, $change->uploads);
        }

        if ($change->type === PhotoChangeType::Reorder) {
            return $this->reorderVersionPhotos($plan, $change->photoIds);
        }

        $id = $change->photoId;
        if ($id === null || ! isset($plan[$id])) {
            throw (new ModelNotFoundException)->setModel(Photo::class);
        }

        if ($change->type === PhotoChangeType::Delete) {
            unset($plan[$id]);

            return $plan;
        }

        Validator::make(
            ['alt_text' => $change->altText, 'display_order' => $change->displayOrder],
            ['alt_text' => ['nullable', 'string', 'max:255'], 'display_order' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_DISPLAY_ORDER]],
        )->validate();

        if ($change->type === PhotoChangeType::AltText) {
            if ($plan[$id]['alt_text'] === $change->altText) {
                return null;
            }

            $plan[$id]['alt_text'] = $change->altText;

            return $plan;
        }

        $replacement = $change->replacement;
        if ($replacement === null) {
            throw ValidationException::withMessages(['photo' => __('experiences.photo_required')]);
        }

        return $this->replaceVersionPhoto($source, $plan, $id, $replacement, $change, $disk);
    }

    /**
     * @param  array<int, PhotoPlanRow>  $plan
     * @param  array<array-key, mixed>  $uploads
     * @return array<int, PhotoPlanRow>
     */
    private function appendVersionPhotos(array $plan, array $uploads): array
    {
        $validated = Validator::make(['photos' => $uploads], [
            'photos' => ['required', 'array', 'list'],
            'photos.*' => ['array:file,alt_text,display_order'],
            'photos.*.file' => ['required', 'file'],
            'photos.*.alt_text' => ['nullable', 'string', 'max:255'],
            'photos.*.display_order' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_DISPLAY_ORDER],
        ])->validate();

        $maximum = max([0, ...array_column($plan, 'display_order')]);
        foreach ($validated['photos'] as $index => $upload) {
            $file = $upload['file'];
            if (! $file instanceof UploadedFile) {
                throw ValidationException::withMessages(["photos.{$index}.file" => __('experiences.photo_invalid_file')]);
            }

            try {
                $content = $this->inspectVersionUpload($file);
            } catch (ValidationException $failure) {
                throw ValidationException::withMessages(["photos.{$index}.file" => $failure->errors()['photo']]);
            }

            if (! isset($upload['display_order']) && $maximum === self::MAX_DISPLAY_ORDER) {
                if (count($plan) >= self::MAX_DISPLAY_ORDER) {
                    throw ValidationException::withMessages(['display_order' => __('No hay posiciones disponibles para agregar otra fotografía.')]);
                }

                $plan = $this->sortPhotoPlan($plan);
                $maximum = 0;
                foreach ($plan as &$row) {
                    $row['display_order'] = ++$maximum;
                }
                unset($row);
            }

            $position = isset($upload['display_order']) ? (int) $upload['display_order'] : $maximum + 1;
            $plan[] = ['file' => $file, 'alt_text' => $upload['alt_text'] ?? null, 'display_order' => $position, 'content' => $content];
            $maximum = max($maximum, $position);
        }

        return $this->sortPhotoPlan($plan);
    }

    /**
     * @param  array<int, PhotoPlanRow>  $plan
     * @param  array<array-key, mixed>  $ids
     * @return array<int, PhotoPlanRow>|null
     */
    private function reorderVersionPhotos(array $plan, array $ids): ?array
    {
        $ordered = [];
        if (array_is_list($ids) && count($ids) === count($plan) && count($ids) <= self::MAX_DISPLAY_ORDER) {
            foreach ($ids as $index => $id) {
                if (! is_int($id) || $id <= 0 || ! isset($plan[$id]) || isset($ordered[$id])) {
                    break;
                }

                $ordered[$id] = [...$plan[$id], 'display_order' => $index + 1];
            }

            if (count($ordered) === count($ids)) {
                return $ids === array_keys($plan) ? null : $ordered;
            }
        }

        throw ValidationException::withMessages([
            'photo_ids' => __('El orden de las fotografías no es válido. Recargá el listado y volvé a intentarlo.'),
        ]);
    }

    /**
     * @param  array<int, PhotoPlanRow>  $plan
     * @return array<int, PhotoPlanRow>|null
     */
    private function replaceVersionPhoto(
        ExperienceRevision $source,
        array $plan,
        int $id,
        UploadedFile $replacement,
        PhotoChange $change,
        FilesystemAdapter $disk,
    ): ?array {
        $content = $this->inspectVersionUpload($replacement);
        $original = $plan[$id];
        $plan[$id] = [
            'file' => $replacement,
            'alt_text' => $change->altText ?? $original['alt_text'],
            'display_order' => $change->displayOrder ?? $original['display_order'],
            'content' => $content,
        ];
        $ordered = $this->sortPhotoPlan($plan);
        if ($plan[$id]['alt_text'] !== $original['alt_text'] || array_keys($ordered) !== array_keys($plan)) {
            return $ordered;
        }

        $photo = $original['file'];
        assert($photo instanceof Photo);

        try {
            $historical = $this->inspectHistoricalPhoto($source, $photo, $disk);
        } catch (ValidationException) {
            return $ordered;
        }

        return $historical['hash'] === $content['hash'] ? null : $ordered;
    }

    /**
     * @param  array<int, PhotoPlanRow>  $plan
     * @return array<int, PhotoPlanRow>
     */
    private function sortPhotoPlan(array $plan): array
    {
        uksort($plan, static function (int $left, int $right) use ($plan): int {
            $leftOrder = $plan[$left]['display_order'];
            $rightOrder = $plan[$right]['display_order'];

            return [$leftOrder !== null, $leftOrder, $left] <=> [$rightOrder !== null, $rightOrder, $right];
        });

        return $plan;
    }
}
