@props(['name' => 'spark', 'size' => 20, 'stroke' => 1.7])

<svg
    {{ $attributes->merge(['class' => 'icon']) }}
    data-icon="{{ $name }}"
    width="{{ $size }}"
    height="{{ $size }}"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="{{ $stroke }}"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
>
    @switch($name)
        @case('play')
            <path d="m8 5 11 7-11 7V5Z"/>
            @break
        @case('users')
            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
            <circle cx="9" cy="7" r="4"/>
            <path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>
            @break
        @case('bot')
            <rect x="4" y="8" width="16" height="12" rx="3"/>
            <path d="M12 8V4M8 4h8M9 14h.01M15 14h.01M9 18h6"/>
            @break
        @case('trophy')
            <path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0V4Z"/>
            <path d="M7 5H4v2a3 3 0 0 0 3 3M17 5h3v2a3 3 0 0 1-3 3"/>
            @break
        @case('qr')
            <rect x="3" y="3" width="6" height="6" rx="1"/>
            <rect x="15" y="3" width="6" height="6" rx="1"/>
            <rect x="3" y="15" width="6" height="6" rx="1"/>
            <path d="M15 15h2v2h-2zM19 15h2M15 19h2M19 19h2v2h-2z"/>
            @break
        @case('clock')
            <circle cx="12" cy="12" r="9"/>
            <path d="M12 7v5l3 2"/>
            @break
        @case('arrow-right')
            <path d="M5 12h14M13 6l6 6-6 6"/>
            @break
        @case('arrow-left')
            <path d="M19 12H5M11 18l-6-6 6-6"/>
            @break
        @case('share')
            <circle cx="18" cy="5" r="3"/>
            <circle cx="6" cy="12" r="3"/>
            <circle cx="18" cy="19" r="3"/>
            <path d="m8.6 10.5 6.8-4M8.6 13.5l6.8 4"/>
            @break
        @case('copy')
            <rect x="9" y="9" width="11" height="11" rx="2"/>
            <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>
            @break
        @case('check')
            <path d="m5 12 4.5 4.5L19 7"/>
            @break
        @case('x')
            <path d="m6 6 12 12M18 6 6 18"/>
            @break
        @case('menu')
            <path d="M4 7h16M4 12h16M4 17h16"/>
            @break
        @case('shield')
            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/>
            <path d="m9 12 2 2 4-4"/>
            @break
        @case('spark')
            <path d="m12 3 1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3Z"/>
            @break
        @case('board')
            <rect x="3" y="3" width="18" height="18" rx="2"/>
            <path d="M9 3v18M15 3v18M3 9h18M3 15h18"/>
            @break
        @case('chevron-down')
            <path d="m6 9 6 6 6-6"/>
            @break
        @case('crown')
            <path d="m3 6 4.5 4L12 4l4.5 6L21 6l-1.5 12h-15L3 6Z"/>
            @break
        @case('user')
            <circle cx="12" cy="8" r="4"/>
            <path d="M4 21a8 8 0 0 1 16 0"/>
            @break
        @case('logout')
            <path d="M10 17l5-5-5-5M15 12H3M15 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4"/>
            @break
        @case('refresh')
            <path d="M20 11a8 8 0 1 0-2.3 6.7M20 4v7h-7"/>
            @break
        @case('download')
            <path d="M12 3v12M7 10l5 5 5-5M4 21h16"/>
            @break
        @case('flag')
            <path d="M5 21V4M5 5h11l-2 4 2 4H5"/>
            @break
        @case('handshake')
            <path d="m11 17 2 2a1 1 0 0 0 1.4 0l4-4a1 1 0 0 0 0-1.4l-3-3"/>
            <path d="m13 7-2-2a1 1 0 0 0-1.4 0l-4 4a1 1 0 0 0 0 1.4l3 3M8 12l4 4M12 8l4 4"/>
            @break
        @case('link')
            <path d="M10 13a5 5 0 0 0 7.5.5l2-2a5 5 0 0 0-7-7l-1.5 1.5"/>
            <path d="M14 11a5 5 0 0 0-7.5-.5l-2 2a5 5 0 0 0 7 7l1.5-1.5"/>
            @break
        @case('trash')
            <path d="M3 6h18M8 6V4h8v2M6 6l1 15h10l1-15M10 11v6M14 11v6"/>
            @break
        @case('calendar')
            <rect x="3" y="5" width="18" height="16" rx="2"/>
            <path d="M16 3v4M8 3v4M3 11h18"/>
            @break
        @case('plus')
            <path d="M12 5v14M5 12h14"/>
            @break
        @case('search')
            <circle cx="11" cy="11" r="7"/>
            <path d="m20 20-3.5-3.5"/>
            @break
        @case('info')
            <circle cx="12" cy="12" r="9"/>
            <path d="M12 11v5M12 8h.01"/>
            @break
        @case('external')
            <path d="M14 3h7v7M10 14 21 3"/>
            <path d="M21 14v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5"/>
            @break
        @case('swords')
            <path d="m14 4 6-2-2 6-9 9-3 1 1-3 7-11ZM4 20l4-4"/>
            @break
        @case('book')
            <path d="M4 5a3 3 0 0 1 3-3h13v18H7a3 3 0 0 1-3-3V5Z"/>
            <path d="M7 2v18M10 7h7M10 11h7"/>
            @break
        @case('compass')
            <circle cx="12" cy="12" r="9"/>
            <path d="m15 9-2 4-4 2 2-4 4-2Z"/>
            @break
        @case('sun')
            <circle cx="12" cy="12" r="4"/>
            <path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42M17.65 17.65l1.42 1.42M2 12h2M20 12h2M4.93 19.07l1.42-1.42M17.65 6.35l1.42-1.42"/>
            @break
        @case('moon')
            <path d="M20.5 14.5A8.5 8.5 0 0 1 9.5 3.5 8.5 8.5 0 1 0 20.5 14.5Z"/>
            @break
        @case('expand')
            <path d="M8 3H3v5M16 3h5v5M8 21H3v-5M21 16v5h-5"/>
            @break
        @default
            <circle cx="12" cy="12" r="9"/>
    @endswitch
</svg>
