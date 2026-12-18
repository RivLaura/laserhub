<?php

use App\Actions\Categories\CreateCategory;
use App\Actions\Categories\ListAdminCategories;
use App\Actions\Categories\UpdateCategory;
use App\Actions\Categories\UpdateCategoryStatus;
use App\Actions\Categories\ValidateCategoryInput;
use App\Http\Responses\AdminPagination;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    public mixed $search = '';

    public mixed $filterType = '';

    public mixed $active = '';

    public mixed $page = 1;

    public mixed $name = '';

    public mixed $type = '';

    public mixed $description = '';

    #[Locked]
    public bool $created = false;

    /** Edición y cambio de estado desde el listado, con los mismos modales que el detalle. */
    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?string $editingType = null;

    #[Locked]
    public ?string $originalDescription = null;

    #[Locked]
    public ?int $statusId = null;

    #[Locked]
    public ?string $statusName = null;

    #[Locked]
    public ?bool $pendingStatus = null;

    #[Locked]
    public ?string $notice = null;

    public function boot(): void
    {
        Gate::authorize('viewAny', Category::class);
    }

    public function mount(Request $request): void
    {
        $query = $request->query();
        $this->search = $query['search'] ?? '';
        $this->filterType = $query['type'] ?? '';
        $this->active = $query['active'] ?? '';
        $this->page = $query['page'] ?? 1;
    }

    public function updated(string $property): void
    {
        if (in_array(explode('.', $property)[0], ['search', 'filterType', 'active'], true)) {
            $this->page = 1;
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filterType', 'active', 'page');
    }

    public function goToPage(mixed $page): void
    {
        $this->page = $page;
    }

    public function openCreate(): void
    {
        Gate::authorize('create', Category::class);
        $this->reset('name', 'type', 'description', 'created');
        $this->resetValidation();
        $this->modal('create-category')->show();
    }

    public function openEdit(int $categoryId): void
    {
        $category = $this->categoryForUpdate($categoryId);
        $this->resetValidation();
        $this->created = false;
        $this->notice = null;
        $this->name = $category->name;
        $this->description = $this->originalDescription = $category->description;
        $this->editingId = $category->id;
        $this->editingType = $category->type;
        $this->modal('edit-category')->show();
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
    }

    public function editCategory(UpdateCategory $action): void
    {
        if ($this->editingId === null) {
            return;
        }

        $category = $this->categoryForUpdate($this->editingId);
        $this->resetValidation();

        $input = ['name' => is_string($this->name) ? Str::trim($this->name) : $this->name];
        if ($this->description !== $this->originalDescription) {
            $description = is_string($this->description) ? Str::trim($this->description) : $this->description;
            $input['description'] = $description === '' ? null : $description;
        }

        try {
            $data = Validator::make($input, ValidateCategoryInput::edition())->validate();
            $action->execute($this->actor(), $category, $data);
        } catch (QueryException $exception) {
            report($exception);
            $this->addError('editOperation', __('category-management.save_error'));

            return;
        }

        $this->editingId = null;
        $this->reset('name', 'description');
        $this->notice = 'updated';
        $this->modal('edit-category')->close();
    }

    public function confirmStatus(int $categoryId, mixed $active): void
    {
        $category = $this->categoryForUpdate($categoryId);
        $this->resetValidation();
        $this->created = false;
        $this->notice = null;
        $this->pendingStatus = null;

        $data = Validator::make(['active' => $active], ValidateCategoryInput::status())->validate();
        $this->statusId = $category->id;
        $this->statusName = $category->name;
        $this->pendingStatus = $data['active'];
        $this->modal('category-status')->show();
    }

    public function cancelStatus(): void
    {
        $this->pendingStatus = null;
        $this->statusId = null;
    }

    public function updateStatus(UpdateCategoryStatus $action): void
    {
        if ($this->pendingStatus === null || $this->statusId === null) {
            return;
        }

        $category = $this->categoryForUpdate($this->statusId);
        $this->resetValidation();

        try {
            $action->execute($this->actor(), $category, $this->pendingStatus);
        } catch (QueryException $exception) {
            report($exception);
            $this->addError('statusOperation', __('category-management.save_error'));

            return;
        }

        $this->notice = $this->pendingStatus ? 'activated' : 'deactivated';
        $this->pendingStatus = null;
        $this->statusId = null;
        $this->modal('category-status')->close();
    }

    public function createCategory(CreateCategory $action): void
    {
        Gate::authorize('create', Category::class);
        $this->resetValidation();
        $this->created = false;

        $description = is_string($this->description) ? Str::trim($this->description) : $this->description;

        try {
            $data = Validator::make([
                'name' => is_string($this->name) ? Str::trim($this->name) : $this->name,
                'type' => $this->type,
                'description' => $description === '' ? null : $description,
            ], ValidateCategoryInput::creation())->validate();

            $action->execute($this->actor(), $data['name'], $data['type'], $data['description']);
        } catch (QueryException $exception) {
            report($exception);
            $this->addError('operation', __('category-management.save_error'));

            return;
        }

        $this->reset('name', 'type', 'description', 'page');
        $this->created = true;
        $this->modal('create-category')->close();
    }

    public function render()
    {
        $categories = null;
        $totals = null;
        $queryErrors = [];

        try {
            $filters = ['search' => $this->search, 'page' => $this->page];
            if ($this->filterType !== '') {
                $filters['type'] = $this->filterType;
            }
            if ($this->active !== '') {
                $filters['active'] = $this->active;
            }
            $actor = $this->actor();
            $action = app(ListAdminCategories::class);
            $categories = $action->execute($actor, $filters);
            $totals = $action->totals($actor);
        } catch (ValidationException $exception) {
            $queryErrors = $exception->validator->errors()->all();
        } catch (QueryException $exception) {
            report($exception);
            $queryErrors[] = __('category-management.read_error');
        }

        $hasSearch = is_string($this->search) && trim($this->search) !== '';
        $hasFilters = $this->filterType !== '' || $this->active !== '';
        $emptyMessage = match (true) {
            $categories !== null && $categories->total() > 0 => 'page_empty',
            $hasSearch => 'search_empty',
            $hasFilters => 'filters_empty',
            default => 'empty',
        };

        return $this->view([
            'categories' => $categories,
            'totals' => $totals,
            'queryErrors' => $queryErrors,
            'canClearFilters' => $this->search !== '' || $hasFilters,
            'canUpdate' => Gate::allows('updateAny', Category::class),
            'emptyMessage' => $emptyMessage,
            'maxPage' => AdminPagination::MAX_PAGE,
        ])->title(__('category-management.title'));
    }

    private function categoryForUpdate(int $categoryId): Category
    {
        Gate::authorize('updateAny', Category::class);
        $category = Category::query()->findOrFail($categoryId);
        Gate::authorize('update', $category);

        return $category;
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
};
?>

<div class="w-full min-w-0 space-y-6">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h1 class="font-display text-4xl leading-none font-extrabold tracking-[-0.03em] text-night [font-stretch:75%]! sm:text-5xl dark:text-zinc-100">{{ __('category-management.title') }}</h1>
            <p class="mt-2 text-base text-[#334155] dark:text-zinc-300">{{ __('category-management.intro') }}</p>
        </div>
        @can('create', \App\Models\Category::class)
            <flux:button variant="primary" icon="plus" wire:click="openCreate" class="min-h-11 w-full shrink-0 [--color-accent:var(--color-night)] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam sm:w-auto dark:focus-visible:outline-beam-200">
                {{ __('category-management.new') }}
            </flux:button>
        @endcan
    </header>

    <div role="status" aria-live="polite">
        @if ($created)
            <flux:callout variant="success" icon="check-circle">
                <flux:callout.text>{{ __('category-management.created') }}</flux:callout.text>
            </flux:callout>
        @elseif ($notice)
            <flux:callout variant="success" icon="check-circle" data-category-notice="{{ $notice }}">
                <flux:callout.text>{{ __('category-management.'.$notice) }}</flux:callout.text>
            </flux:callout>
        @endif
        <p wire:loading>{{ __('category-management.loading') }}</p>
    </div>

    @if ($totals !== null)
        <dl aria-label="{{ __('category-management.totals') }}" class="stat-strip grid overflow-hidden rounded-3xl bg-night text-white max-sm:divide-y max-sm:divide-white/10 sm:grid-cols-3 sm:divide-x sm:divide-white/10">
            @foreach ([
                'total' => ['total_categories', 'tag', 'bg-blue-50 text-brand dark:bg-blue-950 dark:text-blue-200'],
                'active' => ['active_filter', 'check', 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'],
                'inactive' => ['inactive_filter', 'minus-circle', 'bg-violet-50 text-[#5B3293] dark:bg-violet-950 dark:text-violet-200'],
            ] as $key => [$label, $icon, $colors])
                <div class="flex min-w-0 flex-col gap-4 p-6 sm:p-7">
                    <dt class="flex min-w-0 items-center gap-3 text-sm text-white/65 [overflow-wrap:anywhere]">
                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-white/10 text-beam-300">
                    <flux:icon :name="$icon" class="size-4.5" aria-hidden="true" />
                </span>
                {{ __('category-management.'.$label) }}
            </dt>
                    <dd data-category-total="{{ $key }}" class="font-display text-5xl leading-none font-extrabold tabular-nums [font-stretch:75%]!">{{ $totals[$key] }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    <div role="group" aria-label="{{ __('category-management.type_filters') }}" class="flex flex-wrap gap-x-5 border-b border-slate-200 dark:border-zinc-700">
        @foreach (['' => 'all_types', 'material' => 'materials_tab', 'work_type' => 'work_types_tab'] as $value => $label)
            <button
                type="button"
                wire:click="$set('filterType', '{{ $value }}')"
                aria-pressed="{{ $filterType === $value ? 'true' : 'false' }}"
                @class([
                    'inline-flex min-h-11 items-center border-b-2 px-2 py-2 text-sm focus-visible:outline-2 focus-visible:outline-beam dark:focus-visible:outline-beam-200',
                    'border-beam font-bold text-ink dark:border-beam-200 dark:text-zinc-100' => $filterType === $value,
                    'border-transparent font-medium text-[#475569] hover:text-brand dark:text-zinc-300 dark:hover:text-blue-200' => $filterType !== $value,
                ])
            >{{ __('category-management.'.$label) }}</button>
        @endforeach
    </div>

    <section class="min-w-0 space-y-5 rounded-3xl bg-paper p-4 sm:p-6 dark:border-zinc-700 dark:bg-zinc-800">
        <div class="grid items-end gap-3 [&>*]:min-w-0 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto]">
            <flux:input wire:model.live.debounce.350ms="search" :label="__('category-management.search')" :placeholder="__('category-management.search_placeholder')" icon="magnifying-glass" maxlength="100" type="search" />
            <flux:select wire:model.live="active" :label="__('category-management.state')">
                <flux:select.option value="">{{ __('category-management.all') }}</flux:select.option>
                <flux:select.option value="1">{{ __('category-management.active_filter') }}</flux:select.option>
                <flux:select.option value="0">{{ __('category-management.inactive_filter') }}</flux:select.option>
            </flux:select>
            @if ($canClearFilters)
                <flux:button wire:click="clearFilters" class="min-h-11">{{ __('category-management.clear') }}</flux:button>
            @endif
        </div>

        @if ($queryErrors !== [])
            <div role="alert" class="space-y-2">
                @foreach ($queryErrors as $message)
                    <p class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                @endforeach
                <flux:button wire:click="clearFilters">{{ __('category-management.clear') }}</flux:button>
                <flux:button wire:click="$refresh">{{ __('category-management.retry') }}</flux:button>
            </div>
        @elseif ($categories->isEmpty())
            <p role="status" class="text-sm text-[#334155] dark:text-zinc-300">
                {{ __('category-management.'.$emptyMessage) }}
            </p>
            @if ($categories->currentPage() > 1)
                <flux:button wire:click="goToPage(1)">{{ __('category-management.first') }}</flux:button>
            @endif
        @else
            <table class="hidden w-full table-fixed text-left text-sm lg:table">
                <thead class="text-ink dark:text-zinc-100">
                    <tr>
                        <th scope="col" class="w-1/5 pb-3">{{ __('category-management.name') }}</th>
                        <th scope="col" class="w-1/3 pb-3">{{ __('category-management.description') }}</th>
                        <th scope="col" class="pb-3">{{ __('category-management.type') }}</th>
                        <th scope="col" class="pb-3">{{ __('category-management.state') }}</th>
                        <th scope="col" class="pb-3 text-right">{{ __('category-management.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-zinc-700">
                    @foreach ($categories as $category)
                        <tr wire:key="category-row-{{ $category['id'] }}">
                            <th scope="row" class="py-3 pr-3 font-semibold [overflow-wrap:anywhere]">{{ $category['name'] }}</th>
                            <td class="py-3 pe-3 align-top whitespace-pre-wrap text-[#334155] [overflow-wrap:anywhere] dark:text-zinc-300">{{ filled($category['description']) ? $category['description'] : __('category-management.no_description') }}</td>
                            <td class="py-3">
                                <x-categories.type-badge :type="$category['type']" />
                            </td>
                            <td class="py-3">
                                <x-categories.status-switch :category="$category" :can-update="$canUpdate" />
                            </td>
                            <td class="py-3 text-right">
                                <x-categories.row-actions :category="$category" :can-update="$canUpdate" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <ul class="divide-y divide-slate-200 lg:hidden dark:divide-zinc-700">
                @foreach ($categories as $category)
                    <li wire:key="category-card-{{ $category['id'] }}" class="space-y-2 py-3">
                        <p class="font-semibold [overflow-wrap:anywhere]">{{ $category['name'] }}</p>
                        <p class="whitespace-pre-wrap text-sm text-[#334155] [overflow-wrap:anywhere] dark:text-zinc-300">{{ filled($category['description']) ? $category['description'] : __('category-management.no_description') }}</p>
                        <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
                            <div class="flex flex-wrap items-center gap-3">
                                <x-categories.type-badge :type="$category['type']" />
                                <x-categories.status-switch :category="$category" :can-update="$canUpdate" />
                            </div>
                            <x-categories.row-actions :category="$category" :can-update="$canUpdate" />
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($categories->hasPages())
                <nav aria-label="{{ __('category-management.pagination') }}" class="flex flex-wrap items-center gap-3">
                    <flux:button wire:click="goToPage({{ $categories->currentPage() - 1 }})" :disabled="$categories->onFirstPage()" class="min-h-11">{{ __('category-management.previous') }}</flux:button>
                    <p role="status" class="text-sm">{{ __('category-management.page', ['current' => $categories->currentPage(), 'last' => min($categories->lastPage(), $maxPage)]) }}</p>
                    <flux:button wire:click="goToPage({{ $categories->currentPage() + 1 }})" :disabled="! $categories->hasMorePages() || $categories->currentPage() >= $maxPage" class="min-h-11">{{ __('category-management.next') }}</flux:button>
                </nav>
            @endif
        @endif
    </section>

    <flux:modal name="create-category" aria-labelledby="create-category-title" class="w-full max-w-md">
        <form wire:submit="createCategory" novalidate class="space-y-4">
            <flux:heading id="create-category-title" size="lg" class="flex items-center gap-2">
                <flux:icon.tag class="size-5 text-beam-700 dark:text-beam-200" aria-hidden="true" />
                {{ __('category-management.new') }}
            </flux:heading>
            <x-categories.form-fields creating />
            @error('operation')
                <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
            @enderror
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button type="button">{{ __('category-management.cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" icon="plus" wire:loading.attr="disabled" wire:target="createCategory" class="[--color-accent:var(--color-night)] [--color-accent-foreground:white]">{{ __('category-management.create') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="edit-category" @close="cancelEdit" aria-labelledby="edit-category-title" class="w-full max-w-md">
        @if ($editingId !== null)
            <form wire:submit="editCategory" novalidate class="space-y-4">
                <flux:heading id="edit-category-title" size="lg">{{ __('category-management.edit_title') }}</flux:heading>
                <x-categories.form-fields :type="$editingType" />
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
        @endif
    </flux:modal>

    <flux:modal name="category-status" aria-labelledby="category-status-title" @close="cancelStatus" class="w-full max-w-md">
        @if ($pendingStatus !== null)
            <form wire:submit="updateStatus" class="space-y-4">
                @php
                    $statusError = $errors->first('statusOperation');
                @endphp
                <x-categories.status-confirmation :activating="$pendingStatus" :name="$statusName" :operation-error="$statusError !== '' ? $statusError : null" />
            </form>
        @endif
    </flux:modal>
</div>
