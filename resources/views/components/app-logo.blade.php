@props([
    'sidebar' => false,
    'href' => null,
    'inverse' => false,
])

@php
    $destination = $href ?? route('dashboard');
    $gap = $sidebar ? 'gap-2' : 'gap-3';
@endphp

<a
    href="{{ $destination }}"
    {{ $attributes->class("inline-flex items-center rounded-md {$gap} focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam") }}
>
    <img
        src="{{ asset('images/comunidad-laser-simbolo.png') }}"
        alt=""
        width="40"
        height="40"
        class="{{ $sidebar ? 'h-8 w-8' : 'h-10 w-10' }} shrink-0 object-contain"
    >

    <span class="{{ $sidebar ? 'text-lg' : 'text-lg sm:text-[22px]' }} whitespace-nowrap font-bold leading-none tracking-tight {{ $inverse ? 'text-white' : 'text-ink dark:text-zinc-100' }}">
        Comunidad Láser
    </span>
</a>
