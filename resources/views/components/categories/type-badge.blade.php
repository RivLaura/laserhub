{{-- Tipo de categoría con ícono y color propio: material en violeta, tipo de trabajo en azul. --}}
@props(['type'])

<span {{ $attributes->class([
    'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap',
    'border-[#8050C7]/30 bg-[#EDE7FA] text-[#4C2889] dark:border-[#C4B5FD]/30 dark:bg-[#8050C7]/25 dark:text-[#C4B5FD]' => $type === 'material',
    'border-[#3156A3]/30 bg-[#E8F2FC] text-[#1E3A8A] dark:border-blue-400/30 dark:bg-blue-950 dark:text-blue-200' => $type === 'work_type',
]) }} data-category-type="{{ $type }}">
    @if ($type === 'material')
        <flux:icon.cube class="size-3.5" aria-hidden="true" />
    @else
        <flux:icon.wrench class="size-3.5" aria-hidden="true" />
    @endif
    {{ __('category-management.types.'.$type) }}
</span>
