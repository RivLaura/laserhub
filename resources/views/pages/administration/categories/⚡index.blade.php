<?php

use App\Actions\Categories\CreateCategory;
use App\Actions\Categories\ListAdminCategories;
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
        $queryErrors = [];

        try {
            $filters = ['search' => $this->search, 'page' => $this->page];
            if ($this->filterType !== '') {
                $filters['type'] = $this->filterType;
            }
            if ($this->active !== '') {
                $filters['active'] = $this->active;
            }
            $categories = app(ListAdminCategories::class)->execute($this->actor(), $filters);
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
            'queryErrors' => $queryErrors,
            'canClearFilters' => $this->search !== '' || $hasFilters,
            'emptyMessage' => $emptyMessage,
            'maxPage' => AdminPagination::MAX_PAGE,
        ])->title(__('category-management.title'));
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
};
?>

<div class="mx-auto w-full max-w-6xl space-y-6">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h1 class="text-3xl font-bold tracking-tight text-[#172554] sm:text-4xl dark:text-zinc-100">{{ __('category-management.title') }}</h1>
            <p class="mt-3 text-sm text-[#334155] dark:text-zinc-300">{{ __('category-management.intro') }}</p>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="openCreate" class="min-h-11 w-full sm:w-auto">{{ __('category-management.new') }}</flux:button>
    </header>

    <div role="status" aria-live="polite">
        @if ($created)
            <flux:callout variant="success" icon="check-circle">
                <flux:callout.text>{{ __('category-management.created') }}</flux:callout.text>
            </flux:callout>
        @endif
        <p wire:loading>{{ __('category-management.loading') }}</p>
    </div>

    <section class="space-y-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto]">
            <flux:input wire:model.live.debounce.350ms="search" :label="__('category-management.search')" :placeholder="__('category-management.search_placeholder')" icon="magnifying-glass" maxlength="100" type="search" />
            <flux:select wire:model.live="filterType" :label="__('category-management.type')">
                <flux:select.option value="">{{ __('category-management.all') }}</flux:select.option>
                @foreach (__('category-management.types') as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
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
            <table class="hidden w-full table-fixed text-left text-sm md:table">
                <thead class="text-[#172554] dark:text-zinc-100">
                    <tr>
                        <th scope="col" class="w-1/3 pb-3">{{ __('category-management.name') }}</th>
                        <th scope="col" class="pb-3">{{ __('category-management.type') }}</th>
                        <th scope="col" class="pb-3">{{ __('category-management.state') }}</th>
                        <th scope="col" class="pb-3 text-right">{{ __('category-management.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-zinc-700">
                    @foreach ($categories as $category)
                        <tr wire:key="category-row-{{ $category['id'] }}">
                            <th scope="row" class="py-3 pr-3 font-semibold [overflow-wrap:anywhere]">{{ $category['name'] }}</th>
                            <td class="py-3">
                                <span @class([
                                    'inline-flex rounded-md px-2 py-1 font-medium text-[#172554] dark:text-zinc-100',
                                    'bg-[#F0E9FA] dark:bg-violet-950' => $category['type'] === 'material',
                                    'bg-[#E8F2FC] dark:bg-blue-950' => $category['type'] === 'work_type',
                                ])>{{ __('category-management.types.'.$category['type']) }}</span>
                            </td>
                            <td class="py-3">
                                <flux:badge :color="$category['active'] ? 'emerald' : 'zinc'" size="sm">
                                    {{ __('category-management.'.($category['active'] ? 'active' : 'inactive')) }}
                                </flux:badge>
                            </td>
                            <td class="py-3 text-right">
                                <flux:button :href="route('administration.categories.show', $category['id'])" wire:navigate variant="ghost" icon="eye" class="min-h-11" :aria-label="__('category-management.detail').' '.$category['name']">{{ __('category-management.detail') }}</flux:button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <ul class="divide-y divide-slate-200 md:hidden dark:divide-zinc-700">
                @foreach ($categories as $category)
                    <li wire:key="category-card-{{ $category['id'] }}" class="space-y-2 py-3">
                        <p class="font-semibold [overflow-wrap:anywhere]">{{ $category['name'] }}</p>
                        <div class="flex flex-wrap items-center gap-2 text-sm">
                            <span @class([
                                'inline-flex rounded-md px-2 py-1 font-medium text-[#172554] dark:text-zinc-100',
                                'bg-[#F0E9FA] dark:bg-violet-950' => $category['type'] === 'material',
                                'bg-[#E8F2FC] dark:bg-blue-950' => $category['type'] === 'work_type',
                            ])>{{ __('category-management.types.'.$category['type']) }}</span>
                            <flux:badge :color="$category['active'] ? 'emerald' : 'zinc'" size="sm">
                                {{ __('category-management.'.($category['active'] ? 'active' : 'inactive')) }}
                            </flux:badge>
                        </div>
                        <flux:button :href="route('administration.categories.show', $category['id'])" wire:navigate icon="eye" class="min-h-11" :aria-label="__('category-management.detail').' '.$category['name']">{{ __('category-management.detail') }}</flux:button>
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
        <form wire:submit="createCategory" class="space-y-4">
            <flux:heading id="create-category-title" size="lg">{{ __('category-management.new') }}</flux:heading>
            <x-categories.form-fields creating />
            @error('operation')
                <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
            @enderror
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button type="button">{{ __('category-management.cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="createCategory">{{ __('category-management.create') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
