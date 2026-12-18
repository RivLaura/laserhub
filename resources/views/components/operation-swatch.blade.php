@props(['name' => null])

{{--
    Cuadradito de color del tipo de trabajo, como la lista de capas del software de la máquina:
    rojo corta, tinta graba, azul marca. "Corte y grabado" lleva las dos mitades.
    Es decorativo: el nombre del tipo de trabajo siempre va escrito al lado.
--}}
@php
    $key = \Illuminate\Support\Str::of((string) $name)->ascii()->lower()->squish()->value();
    $style = match (true) {
        str_contains($key, 'corte') && str_contains($key, 'grabado') => 'background: linear-gradient(135deg, var(--color-cut) 50%, var(--color-engrave) 50%)',
        str_contains($key, 'corte') => 'background: var(--color-cut)',
        str_contains($key, 'grabado') => 'background: var(--color-engrave)',
        str_contains($key, 'marcado') => 'background: var(--color-mark)',
        default => 'background: transparent; box-shadow: inset 0 0 0 1.5px currentColor',
    };
@endphp

<span aria-hidden="true" {{ $attributes->class('op-swatch dark:ring-1 dark:ring-white/40') }} style="{{ $style }}"></span>
