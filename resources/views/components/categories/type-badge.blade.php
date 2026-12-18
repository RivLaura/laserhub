{{-- Tipo de categoría con ícono y color propio: material en violeta, tipo de trabajo en azul. --}}
@props(['type'])

<span {{ $attributes->class([
    'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap',
    'border-beam/30 bg-beam-100 text-beam-800 dark:border-beam-200/30 dark:bg-beam/25 dark:text-beam-200' => $type === 'material',
    'border-brand/30 bg-[#E8F2FC] text-[#1E3A8A] dark:border-blue-400/30 dark:bg-blue-950 dark:text-blue-200' => $type === 'work_type',
]) }} data-category-type="{{ $type }}">
    @if ($type === 'material')
        <flux:icon.cube class="size-3.5" aria-hidden="true" />
    @else
        <flux:icon.wrench class="size-3.5" aria-hidden="true" />
    @endif
    {{ __('category-management.types.'.$type) }}
</span>
