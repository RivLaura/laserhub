{{--
    Campos del formulario de categoría (alta y edición). Sin validación del navegador: los errores los da
    el servidor y se muestran debajo de cada campo. En el alta el tipo se elige con dos tarjetas.
--}}
@props(['creating' => false, 'type' => null])

<flux:field>
    <flux:label :badge="__('category-management.required_badge')">{{ __('category-management.name_required') }}</flux:label>
    <flux:input wire:model="name" :placeholder="__('category-management.name_placeholder')" maxlength="255" autofocus />
    <flux:error name="name" />
</flux:field>

@if ($creating)
    <fieldset class="space-y-2" aria-describedby="category-type-hint">
        <legend class="flex items-center gap-2 text-sm font-medium text-zinc-800 dark:text-white">
            {{ __('category-management.type_required') }}
            <span class="rounded-md bg-zinc-800/5 px-1.5 py-0.5 text-xs font-medium text-zinc-500 dark:bg-white/10 dark:text-zinc-300">{{ __('category-management.required_badge') }}</span>
        </legend>
        <p id="category-type-hint" class="text-sm text-[#475569] dark:text-zinc-400">{{ __('category-management.type_locked_hint') }}</p>
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach (['material' => 'cube', 'work_type' => 'wrench'] as $value => $icon)
                <label @class([
                    'flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm transition has-checked:border-2 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-[#8050C7] dark:border-zinc-600',
                    'border-slate-300 has-checked:border-[#8050C7] has-checked:bg-[#EDE7FA] dark:has-checked:border-[#C4B5FD] dark:has-checked:bg-[#8050C7]/25' => $value === 'material',
                    'border-slate-300 has-checked:border-[#3156A3] has-checked:bg-[#E8F2FC] dark:has-checked:border-blue-300 dark:has-checked:bg-blue-950' => $value === 'work_type',
                ])>
                    <input type="radio" wire:model="type" value="{{ $value }}" class="sr-only" data-category-type-option="{{ $value }}">
                    <flux:icon :name="$icon" :class="$value === 'material' ? 'size-5 shrink-0 text-[#6838AA] dark:text-[#C4B5FD]' : 'size-5 shrink-0 text-[#3156A3] dark:text-blue-300'" aria-hidden="true" />
                    <span class="min-w-0">
                        <span class="block font-semibold text-[#172554] dark:text-zinc-100">{{ __('category-management.types.'.$value) }}</span>
                        <span class="block text-xs text-[#475569] dark:text-zinc-400">{{ __('category-management.type_hints.'.$value) }}</span>
                    </span>
                </label>
            @endforeach
        </div>
        <flux:error name="type" />
    </fieldset>
@else
    <div class="space-y-1 text-sm">
        <p class="font-medium text-zinc-800 dark:text-white">{{ __('category-management.type') }}</p>
        <div class="flex flex-wrap items-center gap-2">
            <x-categories.type-badge :type="$type" />
            <span class="inline-flex items-center gap-1 text-xs text-[#475569] dark:text-zinc-400">
                <flux:icon.lock-closed class="size-3.5" aria-hidden="true" />
                {{ __('category-management.type_read_only') }}
            </span>
        </div>
    </div>
@endif

<flux:field x-data="{ count: ($wire.description ?? '').length }">
    <flux:label>
        {{ __('category-management.description_optional') }}
        <span class="ms-1 font-normal text-[#475569] dark:text-zinc-400">· {{ __('category-management.optional') }}</span>
    </flux:label>
    <flux:textarea
        wire:model="description"
        :placeholder="__('category-management.description_placeholder')"
        maxlength="2000"
        rows="4"
        x-on:input="count = $event.target.value.length"
        aria-describedby="category-description-limit"
    />
    <p id="category-description-limit" class="flex justify-between gap-2 text-xs text-[#475569] dark:text-zinc-400">
        <span class="sr-only">{{ __('category-management.description_limit') }}</span>
        <span aria-hidden="true">{{ __('category-management.description_limit') }}</span>
        <span aria-live="polite"><span x-text="count">0</span> / 2000</span>
    </p>
    <flux:error name="description" />
</flux:field>
