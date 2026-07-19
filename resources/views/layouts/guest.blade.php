<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ \App\Support\UiText::title((string) ($title ?? 'Sign In')) }} · {{ config('app.name') }}</title>
    <link rel="preload" as="image" href="{{ asset('images/support-engineer-network-site.jpg') }}" media="(min-width: 1024px)" fetchpriority="high">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="antialiased">
    <main class="flex min-h-screen items-center justify-center p-0 sm:p-6 lg:p-10">
        <div class="relative grid min-h-screen w-full overflow-hidden bg-white/38 shadow-window backdrop-blur-[48px] sm:min-h-[42rem] sm:max-w-[68rem] sm:rounded-[2rem] sm:border sm:border-white/70 sm:shadow-[0_42px_110px_rgb(29_43_72/0.30),inset_0_1px_rgb(255_255_255/0.72)] lg:grid-cols-[minmax(0,0.88fr)_minmax(30rem,1.12fr)]">
            <div class="absolute left-6 top-5 z-10 hidden items-center gap-2 sm:flex" aria-hidden="true">
                <span class="size-3 rounded-full border border-[#e0443e] bg-[#ff5f57]"></span>
                <span class="size-3 rounded-full border border-[#dea123] bg-[#febc2e]"></span>
                <span class="size-3 rounded-full border border-[#1fa534] bg-[#28c840]"></span>
            </div>

            <section class="relative hidden overflow-hidden border-r border-white/35 bg-white/16 px-10 py-9 lg:flex lg:flex-col">
                <span class="pointer-events-none absolute -left-20 top-20 size-72 rounded-full bg-[#72aaff]/20 blur-3xl"></span>
                <div class="ops-auth-photo" aria-hidden="true">
                    <img
                        src="{{ asset('images/support-engineer-network-site.jpg') }}"
                        alt=""
                        width="1400"
                        height="933"
                        decoding="async"
                        loading="lazy"
                        fetchpriority="high"
                    >
                </div>

                <x-app-mark class="relative z-10 mt-8" />

                <div class="relative z-10 mt-14 max-w-sm">
                    <span class="inline-flex items-center gap-2 text-xs font-semibold text-muted"><span class="size-2 rounded-full bg-positive"></span>Operations Workspace</span>
                    <h2 class="mt-5 text-[2.45rem] font-semibold leading-[1.08] tracking-[-0.055em] text-ink">Service Work,<br>Kept Together.</h2>
                    <p class="mt-4 text-[0.95rem] leading-7 text-muted">Move from customer context to case resolution and accepted work in one precise record.</p>
                </div>
            </section>

            <section class="flex min-h-screen items-center justify-center bg-white/42 px-5 py-10 sm:min-h-0 sm:px-12 lg:px-16">
                <div class="w-full max-w-[25rem] ops-page-enter">
                    <x-app-mark class="mb-12 lg:hidden" />
                    {{ $slot }}
                </div>
            </section>
        </div>
    </main>
    @livewireScripts
</body>
</html>
