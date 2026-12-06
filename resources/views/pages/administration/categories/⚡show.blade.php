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
    <a href="{{ route('administration.categories.index') }}" wire:navigate class="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-[#3156A3] hover:text-[#8050C7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-blue-300">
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
        <header class="space-y-4">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <h1 class="min-w-0 text-3xl font-bold tracking-tight text-[#172554] [overflow-wrap:anywhere] sm:text-4xl dark:text-zinc-100">{{ $category['name'] }}</h1>
                @can('updateAny', \App\Models\Category::class)
                    <div class="flex flex-wrap gap-2">
                        <flux:button wire:click="openEdit" icon="pencil-square" class="min-h-11">{{ __('category-management.edit') }}</flux:button>
                        <flux:button wire:click="confirmStatus({{ $category['active'] ? 'false' : 'true' }})" class="min-h-11">{{ __('category-management.'.($category['active'] ? 'deactivate' : 'activate')) }}</flux:button>
                    </div>
                @endcan
            </div>
            @error('active')
                <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
            @enderror
        </header>

        <section aria-labelledby="category-general-information" class="min-w-0 space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-6 dark:border-zinc-700 dark:bg-zinc-800">
            <h2 id="category-general-information" class="text-lg font-bold text-[#172554] dark:text-zinc-100">{{ __('category-management.general_information') }}</h2>
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <dt class="font-semibold">{{ __('category-management.name') }}</dt>
                    <dd class="mt-1 [overflow-wrap:anywhere]">{{ $category['name'] }}</dd>
                </div>
                <div>
                    <dt class="font-semibold">{{ __('category-management.type') }}</dt>
                    <dd class="mt-1">
                        <span @class([
                            'inline-flex rounded-md px-2 py-1 font-medium text-[#172554] dark:text-zinc-100',
                            'bg-[#F0E9FA] dark:bg-violet-950' => $category['type'] === 'material',
                            'bg-[#E8F2FC] dark:bg-blue-950' => $category['type'] === 'work_type',
                        ])>{{ __('category-management.types.'.$category['type']) }}</span>
                    </dd>
                </div>
                <div>
                    <dt class="font-semibold">{{ __('category-management.state') }}</dt>
                    <dd class="mt-1">
                        <flux:badge :color="$category['active'] ? 'emerald' : 'zinc'" size="sm">
                            {{ __('category-management.'.($category['active'] ? 'active' : 'inactive')) }}
                        </flux:badge>
                    </dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="font-semibold">{{ __('category-management.description') }}</dt>
                    <dd class="mt-1 whitespace-pre-wrap text-[#334155] [overflow-wrap:anywhere] dark:text-zinc-300">{{ filled($category['description']) ? $category['description'] : __('category-management.no_description') }}</dd>
                </div>
            </dl>
        </section>

        <section aria-labelledby="existing-associations" class="min-w-0 space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-6 dark:border-zinc-700 dark:bg-zinc-800">
            <h2 id="existing-associations" class="text-lg font-bold text-[#172554] dark:text-zinc-100">{{ __('category-management.existing_associations') }}</h2>
            @if ($associations === [])
                <p class="text-sm text-[#334155] dark:text-zinc-300">{{ __('category-management.no_associations') }}</p>
            @else
                <ul class="divide-y divide-slate-200 dark:divide-zinc-700">
                    @foreach ($associations as $association)
                        <li wire:key="association-{{ $association['id'] }}" class="flex flex-wrap justify-between gap-x-4 gap-y-1 py-2 text-sm">
                            <span class="min-w-0 font-medium [overflow-wrap:anywhere]">{{ $association['name'] }}</span>
                            <flux:badge :color="$association['active'] ? 'emerald' : 'zinc'" size="sm">
                                {{ __('category-management.'.($association['active'] ? 'association_active' : 'association_inactive')) }}
                            </flux:badge>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section aria-labelledby="available-associations" class="min-w-0 space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-6 dark:border-zinc-700 dark:bg-zinc-800">
            <h2 id="available-associations" class="text-lg font-bold text-[#172554] dark:text-zinc-100">{{ __('category-management.add_associations') }}</h2>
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
                <p class="text-sm text-[#334155] dark:text-zinc-300">{{ __('category-management.candidates_inactive') }}</p>
            @elseif ($candidates)
                <form wire:submit="addAssociations" class="space-y-4">
                    @if ($candidates->isEmpty())
                        <p role="status" class="text-sm text-[#334155] dark:text-zinc-300">{{ __('category-management.'.($candidates->total() > 0 ? 'page_empty' : 'no_candidates')) }}</p>
                    @else
                        <p id="candidate-instructions" class="text-sm text-[#334155] dark:text-zinc-300">
                            {{ __('category-management.candidate_instructions.'.$category['type']) }}
                        </p>
                        <fieldset class="grid min-w-0 grid-cols-1 gap-x-3 gap-y-1 sm:grid-cols-2 lg:grid-cols-3" aria-labelledby="available-associations" aria-describedby="candidate-instructions">
                            @foreach ($candidates as $candidate)
                                <label wire:key="candidate-{{ $candidate['id'] }}" class="flex min-h-11 min-w-0 cursor-pointer items-center gap-3 rounded-md px-2 text-sm hover:bg-slate-50 dark:hover:bg-zinc-800">
                                    <input type="checkbox" value="{{ $candidate['id'] }}" wire:model.live="selectedIds" wire:loading.attr="disabled" wire:target="addAssociations,goToCandidatePage" class="size-4 shrink-0 accent-[#3156A3] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]" />
                                    <span class="min-w-0 [overflow-wrap:anywhere]">{{ $candidate['name'] }}</span>
                                </label>
                            @endforeach
                        </fieldset>
                    @endif
                    <div class="flex flex-wrap items-center gap-3">
                        <p role="status" class="text-sm">{{ __('category-management.selection_count', ['count' => $selectedCount, 'max' => 100]) }}</p>
                        @if ($selectedCount > 0)
                            <flux:button type="button" wire:click="clearSelection" class="min-h-11">{{ __('category-management.clear_selection') }}</flux:button>
                        @endif
                        <flux:button type="submit" variant="primary" :disabled="$selectedCount === 0 || $selectedCount > 100" wire:loading.attr="disabled" wire:target="addAssociations,selectedIds" class="min-h-11 [--color-accent:#3156A3] [--color-accent-foreground:white]">{{ __('category-management.add') }}</flux:button>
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

        <flux:modal name="edit-category" @close="cancelEdit" aria-labelledby="edit-category-title" class="w-full max-w-md">
            <form wire:submit="editCategory" class="space-y-4">
                <flux:heading id="edit-category-title" size="lg">{{ __('category-management.edit_title') }}</flux:heading>
                <x-categories.form-fields :type="$category['type']" />
                @error('editOperation')
                    <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                @enderror
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close>
                        <flux:button type="button">{{ __('category-management.cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="editCategory">{{ __('category-management.save') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="category-status" aria-labelledby="category-status-title" @close="cancelStatus" class="w-full max-w-md">
            @if ($pendingStatus !== null)
                <form wire:submit="updateStatus" class="space-y-4">
                    <flux:heading id="category-status-title" size="lg" class="[overflow-wrap:anywhere]">{{ __('category-management.'.($pendingStatus ? 'activate_prompt' : 'deactivate_prompt'), ['name' => $category['name']]) }}</flux:heading>
                    <flux:text>{{ __('category-management.'.($pendingStatus ? 'activate_warning' : 'deactivate_warning')) }}</flux:text>
                    @error('statusOperation')
                        <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                    @enderror
                    <div class="flex flex-wrap justify-end gap-2">
                        <flux:modal.close>
                            <flux:button type="button" autofocus>{{ __('category-management.cancel') }}</flux:button>
                        </flux:modal.close>
                        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="updateStatus">{{ __('category-management.'.($pendingStatus ? 'activate' : 'deactivate')) }}</flux:button>
                    </div>
                </form>
            @endif
        </flux:modal>
    @endif
</div>
