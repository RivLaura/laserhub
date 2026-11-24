@props([
    'sidebar' => false,
    'href' => null,
])

@php
    $destination = $href ?? route('dashboard');
    $gap = $sidebar ? 'gap-2' : 'gap-3';
@endphp

<a
    href="{{ $destination }}"
    {{ $attributes->class("inline-flex items-center rounded-md {$gap} focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7]") }}
>
    <img
        src="{{ asset('images/comunidad-laser-simbolo.png') }}"
        alt=""
        width="40"
        height="40"
        class="{{ $sidebar ? 'h-8 w-8' : 'h-10 w-10' }} shrink-0 object-contain"
    >

    <span class="{{ $sidebar ? 'text-lg' : 'text-lg sm:text-[22px]' }} whitespace-nowrap font-bold leading-none tracking-tight text-[#172554] dark:text-zinc-100">
        Comunidad Láser
    </span>
</a>
