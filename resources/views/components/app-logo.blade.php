@props([
    'sidebar' => false,
    'href' => null,
])

@php
    $destination = $href ?? route('dashboard');
@endphp

{{-- Símbolo en una sola tinta (el PNG original se pinta plano con un filtro) y nombre en esténcil. --}}
<a
    href="{{ $destination }}"
    {{ $attributes->class('inline-flex items-center gap-2.5 rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam') }}
>
    <img
        src="{{ asset('images/comunidad-laser-simbolo.png') }}"
        alt=""
        width="40"
        height="40"
        class="{{ $sidebar ? 'size-7' : 'size-8' }} shrink-0 object-contain brightness-0 dark:invert"
    >

    <span class="{{ $sidebar ? 'text-[1.375rem]' : 'text-[1.625rem]' }} font-display whitespace-nowrap leading-none text-ink dark:text-zinc-100">
        Comunidad Láser
    </span>
</a>
