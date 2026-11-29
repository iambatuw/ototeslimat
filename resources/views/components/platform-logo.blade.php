@props(['platform', 'label'])
@switch($platform)
    @case('netflix')
        {{-- Netflix N şerit vektör logosu --}}
        <svg class="tile__brandsvg tile__brandsvg--n" viewBox="0 0 64 96" aria-hidden="true">
            <defs>
                <linearGradient id="nf-l" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#B1060F"/>
                    <stop offset="100%" stop-color="#7B0308"/>
                </linearGradient>
                <linearGradient id="nf-r" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#B1060F"/>
                    <stop offset="100%" stop-color="#7B0308"/>
                </linearGradient>
                <linearGradient id="nf-d" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0%" stop-color="#FF1E27"/>
                    <stop offset="50%" stop-color="#E50914"/>
                    <stop offset="100%" stop-color="#C80710"/>
                </linearGradient>
            </defs>
            <path d="M10 8h15v80c-5-.6-10-.5-15 .2V8Z" fill="url(#nf-l)"/>
            <path d="M39 8h15v80.2c-5-.7-10-.8-15-.2V8Z" fill="url(#nf-r)"/>
            <path d="M10 8h15l29 80.2c-5-.8-10-.9-15-.2L10 8Z" fill="url(#nf-d)"/>
        </svg>
        @break
    @case('chatgpt')
        <svg class="tile__brandsvg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M12 2.8a4.2 4.2 0 0 1 3.9 2.7 4.2 4.2 0 0 1 2.8 6.1 4.2 4.2 0 0 1-2.5 6.3 4.2 4.2 0 0 1-4.2 3.3 4.2 4.2 0 0 1-3.9-2.7 4.2 4.2 0 0 1-2.8-6.1 4.2 4.2 0 0 1 2.5-6.3A4.2 4.2 0 0 1 12 2.8Z"/>
            <path d="M9.5 8.5 14.5 11.4v5.7M14.5 8.5 9.5 11.4v5.7M7 12.8l5-2.9 5 2.9"/>
        </svg>
        @break
    @case('prime')
        <svg class="tile__brandsvg tile__brandsvg--wide" viewBox="0 0 140 52" fill="none" aria-hidden="true">
            <path d="M22 31c28 15 68 15 96-1" stroke="#00A8E1" stroke-width="4.2" stroke-linecap="round"/>
            <path d="m109 26 11 2-5 10" stroke="#00A8E1" stroke-width="3.8" stroke-linecap="round" stroke-linejoin="round"/>
            <circle cx="48" cy="18" r="4.5" fill="#FFFFFF"/>
            <circle cx="70" cy="18" r="4.5" fill="#FFFFFF"/>
            <circle cx="92" cy="18" r="4.5" fill="#FFFFFF"/>
        </svg>
        @break
    @case('disney')
        <svg class="tile__brandsvg tile__brandsvg--wide" viewBox="0 0 140 60" fill="none" aria-hidden="true">
            <path d="M18 44C42 16 88 12 118 32" stroke="#60A5FA" stroke-width="3.2" stroke-linecap="round"/>
            <path d="M112 20v16M104 28h16" stroke="#FFFFFF" stroke-width="3.6" stroke-linecap="round"/>
        </svg>
        @break
    @case('hbomax')
        <svg class="tile__brandsvg" viewBox="0 0 48 48" fill="none" aria-hidden="true">
            <circle cx="24" cy="24" r="14" stroke="#C084FC" stroke-width="4"/>
            <circle cx="24" cy="24" r="5" fill="#FFFFFF"/>
        </svg>
        @break
    @case('canva')
        <svg class="tile__brandsvg" viewBox="0 0 48 48" fill="none" aria-hidden="true">
            <path d="M33 16.5A12 12 0 1 0 33 31.5" stroke="#22D3EE" stroke-width="4.5" stroke-linecap="round"/>
        </svg>
        @break
    @default
        <span class="tile__brandfallback" lang="en">{{ $label }}</span>
@endswitch
