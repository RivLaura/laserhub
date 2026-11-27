@props(['creating' => false, 'type' => null])

<flux:input wire:model="name" :label="__('category-management.name_required')" :placeholder="__('category-management.name_placeholder')" maxlength="255" required autofocus />

@if ($creating)
    <flux:select wire:model="type" :label="__('category-management.type_required')" required>
        <flux:select.option value="">{{ __('category-management.choose_type') }}</flux:select.option>
        @foreach (__('category-management.types') as $value => $label)
            <flux:select.option :value="$value">{{ $label }}</flux:select.option>
        @endforeach
    </flux:select>
@else
    <dl class="text-sm">
        <dt class="font-medium">{{ __('category-management.type') }}</dt>
        <dd class="mt-1">{{ __('category-management.types.'.$type) }}</dd>
    </dl>
    <flux:text size="sm">{{ __('category-management.type_read_only') }}</flux:text>
@endif

<flux:textarea wire:model="description" :label="__('category-management.description_optional')" :placeholder="__('category-management.description_placeholder')" :description:trailing="__('category-management.description_limit')" maxlength="2000" rows="4" />
