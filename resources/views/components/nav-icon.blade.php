@props(['name'])

<svg {{ $attributes->class(['size-[1.1rem] shrink-0']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('dashboard')
            <rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="4.5" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="11" width="7" height="9.5" rx="1.5"/>
            @break
        @case('work')
            <path d="M4 5.5h16v13H4z"/><path d="M8 5.5V4h8v1.5M4 10h16M9.5 10v2h5v-2"/>
            @break
        @case('case')
            <path d="M5 3.5h10l4 4V20H5z"/><path d="M15 3.5V8h4M8 12h8M8 16h5"/>
            @break
        @case('job')
            <circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2M8 2.8 6.2 21.2"/>
            @break
        @case('customer')
            <path d="M4 20v-2.2A3.8 3.8 0 0 1 7.8 14h3.4a3.8 3.8 0 0 1 3.8 3.8V20"/><circle cx="9.5" cy="8" r="3.5"/><path d="M16 5.4a3.5 3.5 0 0 1 0 6.5M17 14.2a3.8 3.8 0 0 1 3 3.7V20"/>
            @break
        @case('report')
            <path d="M4 19.5h16M6.5 17V9.5h3V17M10.5 17V5h3v12M14.5 17v-4.5h3V17"/>
            @break
        @case('settings')
            <circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1-2.8 2.8-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.6v.2h-4V21a1.7 1.7 0 0 0-1-1.6 1.7 1.7 0 0 0-1.9.3l-.1.1L4.2 17l.1-.1a1.7 1.7 0 0 0 .3-1.9A1.7 1.7 0 0 0 3 14H2.8v-4H3a1.7 1.7 0 0 0 1.6-1 1.7 1.7 0 0 0-.3-1.9L4.2 7 7 4.2l.1.1a1.7 1.7 0 0 0 1.9.3A1.7 1.7 0 0 0 10 3V2.8h4V3a1.7 1.7 0 0 0 1 1.6 1.7 1.7 0 0 0 1.9-.3l.1-.1L19.8 7l-.1.1a1.7 1.7 0 0 0-.3 1.9 1.7 1.7 0 0 0 1.6 1h.2v4H21a1.7 1.7 0 0 0-1.6 1z"/>
            @break
        @default
            <circle cx="12" cy="12" r="8.5"/>
    @endswitch
</svg>
