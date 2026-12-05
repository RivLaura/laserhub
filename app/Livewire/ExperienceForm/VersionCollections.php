<?php

namespace App\Livewire\ExperienceForm;

use App\Actions\Experiences\GetOwnExperienceDetail;
use App\Actions\Experiences\VersionApprovedExperienceHatch;
use App\Actions\Experiences\VersionApprovedExperienceParameters;
use App\Concerns\EditsExperienceCollectionDrafts;
use App\Concerns\RedirectsToExperienceVersion;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use RuntimeException;

class VersionCollections extends Component
{
    use EditsExperienceCollectionDrafts;
    use RedirectsToExperienceVersion;

    #[Locked]
    public int $experienceId;

    #[Locked]
    public int $revisionId;

    /** @var array<string, array<int, array<string, mixed>>> */
    #[Locked]
    public array $initialDrafts = [];

    /** @var array<string, array<string, string>> */
    #[Locked]
    public array $historicalEmptyOptionals = [];

    #[Locked]
    public ?string $pendingCollection = null;

    /** @var array<string, array<int, array<string, mixed>>> */
    #[Locked]
    public array $equivalent = [];

    public function mount(int $experienceId, int $revisionId, GetOwnExperienceDetail $getDetail): void
    {
        $detail = $getDetail->execute($this->user(), $experienceId, $revisionId);
        abort_unless($detail['can_start_new_revision'], 403);

        $this->experienceId = $experienceId;
        $this->revisionId = $revisionId;
        $this->loadCollectionDrafts($detail['revision'], preserveStringType: true);
        $this->initialDrafts = ['parameters' => $this->parameters, 'configurations' => $this->configurations];
        $this->historicalEmptyOptionals = $this->historicalEmptyOptionalsFrom($detail['revision']);
    }

    public function updating(string $property): void
    {
        $root = strstr($property, '.', true) ?: $property;
        if (in_array($root, ['parameters', 'configurations'], true)) {
            abort_unless(preg_match(
                '/\A(?:parameters\.\d+\.(?:name|value_type|value|unit|observation)|configurations\.\d+\.(?:name|observation|parameters\.\d+\.(?:name|value_type|value|unit)))\z/',
                $property,
            ) === 1, 403);
        }
    }

    /**
     * Index the source's empty strings by the server-assigned draft UID.
     *
     * @param  array<string, mixed>  $revision
     * @return array<string, array<string, string>>
     */
    private function historicalEmptyOptionalsFrom(array $revision): array
    {
        $empty = static fn (array $source): array => array_filter($source, static fn (mixed $value): bool => $value === '');
        $snapshot = [];
        foreach (array_values($revision['technical_parameters']) as $index => $parameter) {
            $snapshot[$this->parameters[$index]['uid']] = $empty($parameter);
        }

        foreach (array_values($revision['hatch_configurations']) as $index => $configuration) {
            $draft = $this->configurations[$index];
            $snapshot[$draft['uid']] = $empty($configuration);
            foreach (array_values($configuration['parameters']) as $position => $parameter) {
                $snapshot[$draft['parameters'][$position]['uid']] = $empty($parameter);
            }
        }

        return array_filter($snapshot);
    }

    public function moveParameter(int $index, int $direction): void
    {
        $this->parameters = $this->movedRows($this->parameters, $index, $direction);
        $this->resetErrorBag(['parameters', 'parameters.*']);
    }

    public function moveConfiguration(int $index, int $direction): void
    {
        $this->configurations = $this->movedRows($this->configurations, $index, $direction);
        $this->resetErrorBag(['configurations', 'configurations.*']);
    }

    public function moveHatchParameter(int $configuration, int $index, int $direction): void
    {
        if (isset($this->configurations[$configuration]['parameters'])) {
            $this->configurations[$configuration]['parameters'] = $this->movedRows(
                $this->configurations[$configuration]['parameters'], $index, $direction
            );
            $this->resetErrorBag(['configurations', 'configurations.*']);
        }
    }

    /**
     * @template T
     *
     * @param  array<int, T>  $rows
     * @return array<int, T>
     */
    private function movedRows(array $rows, int $index, int $direction): array
    {
        if (! in_array($direction, [-1, 1], true)) {
            return $rows;
        }

        $target = $index + $direction;
        $row = $rows[$index] ?? null;
        $neighbor = $rows[$target] ?? null;
        if ($row === null || $neighbor === null) {
            return $rows;
        }

        $rows[$index] = $neighbor;
        $rows[$target] = $row;
        $uid = data_get($row, 'uid');
        if (is_string($uid)) {
            $this->dispatch('collection-row-moved', uid: $uid, direction: $direction);
        }

        return $rows;
    }

    public function requestCollectionVersion(string $collection): void
    {
        abort_unless(in_array($collection, ['parameters', 'configurations'], true), 404);

        $this->pendingCollection = $collection;
        $this->modal('confirm-collection-version')->show();
    }

    public function cancelCollectionVersion(): void
    {
        $this->pendingCollection = null;
    }

    public function confirmCollectionVersion(VersionApprovedExperienceParameters $parameters, VersionApprovedExperienceHatch $hatch): void
    {
        $collection = $this->pendingCollection;
        abort_unless(in_array($collection, ['parameters', 'configurations'], true), 403);

        $this->cancelCollectionVersion();
        $this->modal('confirm-collection-version')->close();
        $this->resetErrorBag([$collection, $collection.'.*']);
        unset($this->equivalent[$collection]);

        try {
            $result = $collection === 'parameters'
                ? $parameters->execute($this->user(), $this->experienceId, $this->revisionId, $this->parametersPayload($this->historicalEmptyOptionals))
                : $hatch->execute($this->user(), $this->experienceId, $this->revisionId, $this->configurationsPayload($this->historicalEmptyOptionals));
        } catch (ValidationException $error) {
            foreach ($error->errors() as $field => $messages) {
                if (in_array($field, ['experience', 'revision'], true)) {
                    $this->addError($collection.'.conflict', __('La revisión de origen cambió o ya no está aprobada. Consultá la versión vigente.'));
                } else {
                    foreach ($messages as $message) {
                        $this->addError(str_starts_with($field, $collection) ? $field : $collection, $message);
                    }
                }
            }

            $this->dispatch('collection-version-invalid', collection: $collection);

            return;
        } catch (ModelNotFoundException $error) {
            throw $error;
        } catch (RuntimeException $error) {
            report($error);
            $this->addError($collection.'.persistence', __('No pudimos guardar la nueva versión. Tus cambios siguen preparados.'));
            $this->dispatch('collection-version-invalid', collection: $collection);

            return;
        }

        if ($result->created) {
            $this->redirectToCreatedVersion($result->revision);
        } else {
            $this->equivalent[$collection] = $collection === 'parameters' ? $this->parameters : $this->configurations;
        }
    }

    public function render(): View
    {
        return view('components.experience-form.version-collection-fields');
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
