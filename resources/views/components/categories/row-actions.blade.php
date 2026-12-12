{{-- Acciones de una categoría en el listado: ver el detalle (ojo) y editar en un modal (lápiz). --}}
@props(['category', 'canUpdate' => false])

<div class="inline-flex items-center gap-2">
    <flux:tooltip :content="__('category-management.detail')">
        <flux:button
            :href="route('administration.categories.show', $category['id'])"
            wire:navigate
            icon="eye"
            square
            data-action="detail"
            :aria-label="__('category-management.detail').' '.$category['name']"
            class="size-10 border border-slate-300 bg-white text-[#172554] hover:border-[#8050C7] hover:bg-[#F7F4FD] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-100 dark:hover:bg-zinc-700 dark:focus-visible:outline-[#C4B5FD]"
        />
    </flux:tooltip>

    @if ($canUpdate)
        <flux:tooltip :content="__('category-management.edit')">
            <flux:button
                variant="primary"
                icon="pencil"
                square
                wire:click="openEdit({{ $category['id'] }})"
                wire:loading.attr="disabled"
                data-action="edit"
                :aria-label="__('category-management.edit').' '.$category['name']"
                class="size-10 [--color-accent:#3156A3] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#C4B5FD]"
            />
        </flux:tooltip>
    @endif
</div>
