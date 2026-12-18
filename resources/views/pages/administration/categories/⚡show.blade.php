<?php

use App\Actions\Categories\AddCategoryAssociations;
use App\Actions\Categories\GetAdminCategoryDetail;
use App\Actions\Categories\ListCategoryAssociationOptions;
use App\Actions\Categories\UpdateCategory;
use App\Actions\Categories\UpdateCategoryStatus;
use App\Actions\Categories\ValidateCategoryInput;
use App\Http\Responses\AdminPagination;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public string $categoryId;

    #[Locked]
    public bool $editing = false;

    #[Locked]
    public ?string $originalDescription = null;

    #[Locked]
    public ?bool $pendingStatus = null;

    #[Locked]
    public ?string $notice = null;

    public mixed $name = '';

    public mixed $description = null;

    public mixed $candidatePage = 1;

    public mixed $selectedIds = [];

    public function boot(): void
    {
        Gate::authorize('viewAny', Category::class);
    }

    public function mount(string $category): void
    {
        GetAdminCategoryDetail::resolveId($category);
        $this->categoryId = $category;
    }

    public function openEdit(): void
    {
        $category = $this->categoryForUpdate();
        $this->resetValidation();
        $this->name = $category->name;
        $this->description = $this->originalDescription = $category->description;
        $this->editing = true;
        $this->modal('edit-category')->show();
    }

    public function cancelEdit(): void
    {
        $this->editing = false;
    }

    public function editCategory(UpdateCategory $action): void
    {
        $category = $this->categoryForUpdate();
        if (! $this->editing) {
            return;
        }

        $this->resetValidation();
        $this->notice = null;

        $input = ['name' => is_string($this->name) ? Str::trim($this->name) : $this->name];
        if ($this->description !== $this->originalDescription) {
            $description = is_string($this->description) ? Str::trim($this->description) : $this->description;
            $input['description'] = $description === '' ? null : $description;
        }

        try {
            $data = Validator::make($input, ValidateCategoryInput::edition())->validate();
            $action->execute($this->actor(), $category, $data);
        } catch (QueryException $exception) {
            $this->operationFailed($exception, 'editOperation');

            return;
        }

        $this->editing = false;
        $this->notice = 'updated';
        $this->modal('edit-category')->close();
    }

    public function confirmStatus(mixed $active): void
    {
        $this->categoryForUpdate();
        $this->resetValidation();
        $this->notice = null;
        $this->pendingStatus = null;

        $data = Validator::make(['active' => $active], ValidateCategoryInput::status())->validate();
        $this->pendingStatus = $data['active'];
        $this->modal('category-status')->show();
    }

    public function cancelStatus(): void
    {
        $this->pendingStatus = null;
    }

    public function updateStatus(UpdateCategoryStatus $action): void
    {
        $category = $this->categoryForUpdate();
        if ($this->pendingStatus === null) {
            return;
        }

        $this->resetValidation();
        $this->notice = null;

        try {
            $action->execute($this->actor(), $category, $this->pendingStatus);
        } catch (QueryException $exception) {
            $this->operationFailed($exception, 'statusOperation');

            return;
        }

        $this->notice = $this->pendingStatus ? 'activated' : 'deactivated';
        $this->pendingStatus = null;
        $this->reset('candidatePage', 'selectedIds');
        $this->modal('category-status')->close();
    }

    public function goToCandidatePage(mixed $page): void
    {
        $this->candidatePage = $page;
    }

    public function clearSelection(): void
    {
        $this->reset('selectedIds');
        $this->resetValidation();
    }

    public function addAssociations(AddCategoryAssociations $action): void
    {
        $category = $this->categoryForUpdate();
        $this->resetValidation();
        $this->notice = null;

        $field = match ($category->type) {
            'material' => 'material_ids',
            'work_type' => 'work_type_ids',
            default => abort(404),
        };

        $ids = $this->selectedIds;
        if (is_array($ids)) {
            $ids = array_map(static function (mixed $id): mixed {
                if (! is_string($id) || ! ctype_digit($id)) {
                    return $id;
                }

                $normalized = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

                return $normalized === false ? $id : $normalized;
            }, $ids);
        }

        try {
            $action->execute($this->actor(), $this->categoryId, [$field => $ids]);
        } catch (ValidationException $exception) {
            $this->reset('candidatePage');

            throw $exception;
        } catch (QueryException $exception) {
            $this->operationFailed($exception, 'associationOperation');

            return;
        }

        $this->reset('selectedIds', 'candidatePage');
        $this->notice = 'added';
    }

    public function render()
    {
        $detail = null;
        $candidates = null;
        $queryErrors = [];

        try {
            $detail = app(GetAdminCategoryDetail::class)->execute($this->actor(), $this->categoryId);
            if ($detail['category']['active']) {
                $candidates = app(ListCategoryAssociationOptions::class)->execute(
                    $this->actor(),
                    $this->categoryId,
                    ['page' => $this->candidatePage],
                );
            }
        } catch (ValidationException $exception) {
            $queryErrors = $exception->validator->errors()->all();
        } catch (QueryException $exception) {
            report($exception);
            $queryErrors[] = __('category-management.read_error');
        }

        return $this->view([
            'category' => $detail['category'] ?? null,
            'associations' => $detail['associations'] ?? [],
            'candidates' => $candidates,
            'queryErrors' => $queryErrors,
            'maxPage' => AdminPagination::MAX_PAGE,
            'selectedCount' => is_array($this->selectedIds) ? count($this->selectedIds) : 0,
        ])->title($detail['category']['name'] ?? __('category-management.title'));
    }

    private function categoryForUpdate(): Category
    {
        Gate::authorize('updateAny', Category::class);
        $category = Category::query()->findOrFail(GetAdminCategoryDetail::resolveId($this->categoryId));
        Gate::authorize('update', $category);

        return $category;
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function operationFailed(QueryException $exception, string $field): void
    {
        report($exception);
        $this->addError($field, __('category-management.save_error'));
    }
};
?>

<div class="w-full min-w-0 space-y-6">
    <a href="{{ route('administration.categories.index') }}" wire:navigate class="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-brand hover:text-beam focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:text-blue-300">
        <flux:icon.arrow-left class="size-4" aria-hidden="true" />
        {{ __('category-management.back') }}
    </a>

    <div role="status" aria-live="polite">
        @if ($notice)
            <flux:callout variant="success" icon="check-circle">
                <flux:callout.text>{{ __('category-management.'.$notice) }}</flux:callout.text>
            </flux:callout>
        @endif
        <p wire:loading>{{ __('category-management.loading') }}</p>
    </div>

    @if ($queryErrors !== [])
        <div role="alert" class="space-y-2">
            @foreach ($queryErrors as $message)
                <p class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
            @endforeach
            <flux:button wire:click="goToCandidatePage(1)">{{ __('category-management.retry') }}</flux:button>
        </div>
    @endif

    @if ($category)
        @php
            $canUpdate = \Illuminate\Support\Facades\Gate::allows('updateAny', \App\Models\Category::class);
            $card = 'min-w-0 space-y-4 rounded-2xl border border-night/[0.07] bg-white p-4 shadow-sm sm:p-5 dark:border-zinc-700 dark:bg-zinc-800';
        @endphp

        <header class="space-y-2">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <h1 class="min-w-0 font-display text-4xl leading-none font-extrabold tracking-[-0.03em] text-night [font-stretch:75%]! [overflow-wrap:anywhere] sm:text-5xl dark:text-zinc-100">{{ $category['name'] }}</h1>
                @if ($canUpdate)
                    <flux:button wire:click="openEdit" variant="primary" icon="pencil" class="min-h-11 shrink-0 [--color-accent:var(--color-night)] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:focus-visible:outline-beam-200">{{ __('category-management.edit') }}</flux:button>
                @endif
            </div>
            @error('active')
                <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
            @enderror
        </header>

        <section aria-labelledby="category-general-information" class="{{ $card }}">
            <h2 id="category-general-information" class="flex items-center gap-2 text-lg font-bold text-ink dark:text-zinc-100">
                <flux:icon.information-circle class="size-5 shrink-0 text-beam-700 dark:text-beam-200" aria-hidden="true" />
                {{ __('category-management.general_information') }}
            </h2>
            <dl class="grid gap-4 text-sm sm:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,1fr)]">
                <div class="min-w-0">
                    <dt class="text-[#475569] dark:text-zinc-400">{{ __('category-management.name') }}</dt>
                    <dd class="mt-1 font-semibold text-ink [overflow-wrap:anywhere] dark:text-zinc-100">{{ $category['name'] }}</dd>
                </div>
                <div>
                    <dt class="text-[#475569] dark:text-zinc-400">{{ __('category-management.type') }}</dt>
                    <dd class="mt-1"><x-categories.type-badge :type="$category['type']" /></dd>
                </div>
                <div>
                    <dt class="text-[#475569] dark:text-zinc-400">{{ __('category-management.state') }}</dt>
                    <dd class="mt-0.5">
                        <x-categories.status-switch
                            :category="$category"
                            :can-update="$canUpdate"
                            :action="'confirmStatus('.($category['active'] ? 'false' : 'true').')'"
                        />
                    </dd>
                </div>
                <div class="border-t border-slate-200 pt-3 sm:col-span-3 dark:border-zinc-700">
                    <dt class="text-[#475569] dark:text-zinc-400">{{ __('category-management.description') }}</dt>
                    <dd class="mt-1 whitespace-pre-wrap text-[#334155] [overflow-wrap:anywhere] dark:text-zinc-300">{{ filled($category['description']) ? $category['description'] : __('category-management.no_description') }}</dd>
                </div>
            </dl>
        </section>

        <div class="grid items-start gap-5 lg:grid-cols-2">
            <section aria-labelledby="existing-associations" class="{{ $card }}">
                <h2 id="existing-associations" class="flex flex-wrap items-center gap-2 text-lg font-bold text-ink dark:text-zinc-100">
                    <flux:icon.link class="size-5 shrink-0 text-beam-700 dark:text-beam-200" aria-hidden="true" />
                    {{ __('category-management.associated_by_type.'.$category['type']) }}
                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-[#475569] dark:bg-zinc-700 dark:text-zinc-300" aria-label="{{ count($associations) }}">{{ count($associations) }}</span>
                    <span class="sr-only">{{ __('category-management.existing_associations') }}</span>
                </h2>
                @if ($associations === [])
                    <p class="rounded-lg border border-dashed border-slate-300 p-4 text-center text-sm text-[#475569] dark:border-zinc-600 dark:text-zinc-300">{{ __('category-management.no_associations') }}</p>
                @else
                    <ul class="divide-y divide-slate-200 dark:divide-zinc-700">
                        @foreach ($associations as $association)
                            <li wire:key="association-{{ $association['id'] }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-2.5 text-sm">
                                <span class="inline-flex min-w-0 items-center gap-2 font-medium [overflow-wrap:anywhere]">
                                    @if ($category['type'] === 'material')
                                        <flux:icon.cube class="size-4 shrink-0 text-[#475569] dark:text-zinc-400" aria-hidden="true" />
                                    @else
                                        <flux:icon.wrench class="size-4 shrink-0 text-[#475569] dark:text-zinc-400" aria-hidden="true" />
                                    @endif
                                    {{ $association['name'] }}
                                </span>
                                <flux:badge :color="$association['active'] ? 'emerald' : 'zinc'" size="sm">
                                    {{ __('category-management.'.($association['active'] ? 'association_active' : 'association_inactive')) }}
                                </flux:badge>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section aria-labelledby="available-associations" @class([$card, 'opacity-70' => ! $category['active']])>
                <h2 id="available-associations" class="flex items-center gap-2 text-lg font-bold text-ink dark:text-zinc-100">
                    <flux:icon.plus-circle class="size-5 shrink-0 text-beam-700 dark:text-beam-200" aria-hidden="true" />
                    {{ __('category-management.add_by_type.'.$category['type']) }}
                    <span class="sr-only">— {{ __('category-management.add_associations') }}</span>
                </h2>
                <div role="alert" class="space-y-1">
                    @foreach ($errors->getMessages() as $key => $messages)
                        @if ($key === 'category' || $key === 'associationOperation' || str($key)->startsWith(['material_ids', 'work_type_ids']))
                            @foreach ($messages as $message)
                                <p class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                            @endforeach
                        @endif
                    @endforeach
                </div>
                @if (! $category['active'])
                    <p class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-100">
                        <flux:icon.pause-circle class="size-5 shrink-0" aria-hidden="true" />
                        <span>{{ __('category-management.candidates_inactive') }}</span>
                    </p>
                @elseif ($candidates)
                    <form wire:submit="addAssociations" class="space-y-4">
                        @if ($candidates->isEmpty())
                            <p role="status" class="rounded-lg border border-dashed border-slate-300 p-4 text-center text-sm text-[#475569] dark:border-zinc-600 dark:text-zinc-300">{{ __('category-management.'.($candidates->total() > 0 ? 'page_empty' : 'no_candidates')) }}</p>
                        @else
                            <p id="candidate-instructions" class="text-sm text-[#475569] dark:text-zinc-400">
                                {{ __('category-management.candidate_instructions.'.$category['type']) }}
                            </p>
                            <fieldset class="grid min-w-0 grid-cols-1 gap-2 sm:grid-cols-2" aria-labelledby="available-associations" aria-describedby="candidate-instructions">
                                @foreach ($candidates as $candidate)
                                    <label wire:key="candidate-{{ $candidate['id'] }}" class="flex min-h-11 min-w-0 cursor-pointer items-center gap-3 rounded-lg border border-slate-200 px-3 text-sm transition hover:border-beam/60 has-checked:border-beam has-checked:bg-beam-100 has-checked:font-semibold has-checked:text-beam-800 dark:border-zinc-700 dark:hover:border-beam-200/60 dark:has-checked:border-beam-200/70 dark:has-checked:bg-beam/25 dark:has-checked:text-beam-200">
                                        <input type="checkbox" value="{{ $candidate['id'] }}" wire:model.live="selectedIds" wire:loading.attr="disabled" wire:target="addAssociations,goToCandidatePage" class="size-4 shrink-0 accent-beam-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam" />
                                        <span class="min-w-0 [overflow-wrap:anywhere]">{{ $candidate['name'] }}</span>
                                    </label>
                                @endforeach
                            </fieldset>
                        @endif
                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-3 dark:border-zinc-700">
                            <p role="status" class="text-sm text-[#475569] dark:text-zinc-400" data-selection-count="{{ $selectedCount }}">
                                {{ $selectedCount === 0 ? __('category-management.selection_none') : trans_choice('category-management.selection_some', $selectedCount, ['count' => $selectedCount]) }}
                                <span class="block text-xs">{{ __('category-management.selection_max', ['max' => 100]) }}</span>
                            </p>
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($selectedCount > 0)
                                    <flux:button type="button" variant="ghost" wire:click="clearSelection" class="min-h-11">{{ __('category-management.clear_selection') }}</flux:button>
                                @endif
                                <flux:button type="submit" variant="primary" icon="plus" :disabled="$selectedCount === 0 || $selectedCount > 100" wire:loading.attr="disabled" wire:target="addAssociations,selectedIds" class="min-h-11 [--color-accent:var(--color-night)] [--color-accent-foreground:white]">
                                    {{ $selectedCount > 0 ? __('category-management.add_count', ['count' => $selectedCount]) : __('category-management.add') }}
                                </flux:button>
                            </div>
                        </div>
                    </form>
                    @if ($candidates->isEmpty() && $candidates->currentPage() > 1)
                        <flux:button wire:click="goToCandidatePage(1)">{{ __('category-management.first') }}</flux:button>
                    @elseif ($candidates->hasPages())
                        <nav aria-label="{{ __('category-management.candidate_title').' · '.__('category-management.pagination') }}" class="flex flex-wrap items-center gap-3">
                            <flux:button wire:click="goToCandidatePage({{ $candidates->currentPage() - 1 }})" :disabled="$candidates->onFirstPage()" class="min-h-11">{{ __('category-management.previous') }}</flux:button>
                            <p role="status" class="text-sm">{{ __('category-management.page', ['current' => $candidates->currentPage(), 'last' => min($candidates->lastPage(), $maxPage)]) }}</p>
                            <flux:button wire:click="goToCandidatePage({{ $candidates->currentPage() + 1 }})" :disabled="! $candidates->hasMorePages() || $candidates->currentPage() >= $maxPage" class="min-h-11">{{ __('category-management.next') }}</flux:button>
                        </nav>
                    @endif
                @endif
            </section>
        </div>

        <flux:modal name="edit-category" @close="cancelEdit" aria-labelledby="edit-category-title" class="w-full max-w-md">
            <form wire:submit="editCategory" novalidate class="space-y-4">
                <flux:heading id="edit-category-title" size="lg">{{ __('category-management.edit_title') }}</flux:heading>
                <x-categories.form-fields :type="$category['type']" />
                @error('editOperation')
                    <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                @enderror
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close>
                        <flux:button type="button">{{ __('category-management.cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="editCategory" class="[--color-accent:var(--color-night)] [--color-accent-foreground:white]">{{ __('category-management.save') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="category-status" aria-labelledby="category-status-title" @close="cancelStatus" class="w-full max-w-md">
            @if ($pendingStatus !== null)
                <form wire:submit="updateStatus" class="space-y-4">
                    @php
                        $statusError = $errors->first('statusOperation');
                    @endphp
                    <x-categories.status-confirmation :activating="$pendingStatus" :name="$category['name']" :operation-error="$statusError !== '' ? $statusError : null" />
                </form>
            @endif
        </flux:modal>
    @endif
</div>
