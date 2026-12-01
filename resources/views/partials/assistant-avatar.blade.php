{{--
    SCRUM-162 · Avatar del asistente, portado de TifTEST (partials/assistant-avatar).
    Las animaciones están en resources/css/app.css (bloque "SCRUM-162 · Asistente") y reaccionan
    al atributo data-state del widget. $id tiene que ser único por página: arma los id del degradé
    y del recorte del visor.
    Uso: @include('partials.assistant-avatar', ['class' => 'size-9', 'id' => 'header'])
--}}
@php($gid = 'bot-'.($id ?? 'main'))
<svg class="bot {{ $class ?? 'w-10 h-10' }}" viewBox="0 0 64 64" fill="none" aria-hidden="true">
    <defs>
        <linearGradient id="{{ $gid }}-ring" x1="4" y1="6" x2="60" y2="58" gradientUnits="userSpaceOnUse">
            <stop stop-color="var(--brand-cyan)"/>
            <stop offset=".5" stop-color="var(--brand-indigo)"/>
            <stop offset="1" stop-color="var(--brand-magenta)"/>
        </linearGradient>
        <clipPath id="{{ $gid }}-visor"><rect x="17" y="24" width="30" height="13" rx="6.5"/></clipPath>
    </defs>

    <circle cx="32" cy="32" r="31" fill="url(#{{ $gid }}-ring)"/>
    <circle cx="32" cy="32" r="27.5" fill="#0a1433"/>

    <g class="bot-body">
        {{-- Antena --}}
        <path d="M32 12v6" stroke="#dbe6ff" stroke-width="2.4" stroke-linecap="round"/>
        <circle class="bot-antenna" cx="32" cy="10.5" r="3" fill="var(--brand-magenta)"/>

        {{-- Mano que saluda --}}
        <g class="bot-arm">
            <path d="M49 34c3-2 5-4 6-7" stroke="#dbe6ff" stroke-width="3" stroke-linecap="round"/>
            <circle cx="55.3" cy="25" r="2.6" fill="#dbe6ff"/>
        </g>

        {{-- Cabeza --}}
        <rect x="13" y="18" width="38" height="29" rx="11" fill="#eef3ff"/>
        <rect x="17" y="24" width="30" height="13" rx="6.5" fill="#0a1433"/>

        {{-- Barrido láser sobre el visor --}}
        <g clip-path="url(#{{ $gid }}-visor)">
            <rect class="bot-scan" x="17" y="24" width="4" height="13" fill="var(--brand-magenta)" opacity=".75"/>
        </g>

        {{-- Ojos --}}
        <g class="bot-eyes">
            <circle cx="25" cy="30.5" r="2.9" fill="#5ed1ff"/>
            <circle cx="39" cy="30.5" r="2.9" fill="#5ed1ff"/>
        </g>

        <path class="bot-mouth" d="M27 41.5c3 2 7 2 10 0" stroke="#1d3a8a" stroke-width="2.2" stroke-linecap="round"/>

        {{-- Chispas: solo mientras piensa o al responder --}}
        <g class="bot-sparks" stroke="var(--brand-magenta)" stroke-width="1.6" stroke-linecap="round">
            <path d="M32 49v5"/>
            <path d="M28.5 48.5 25.5 53"/>
            <path d="M35.5 48.5 38.5 53"/>
        </g>
    </g>
</svg>
