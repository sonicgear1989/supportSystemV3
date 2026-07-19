<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ \App\Support\UiText::title((string) ($title ?? 'Workspace')) }} · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <style>[x-cloak]{display:none!important}:root{--ops-wallpaper-v2-image:url('{{ auth()->user()?->wallpaperUrl() }}')}</style>
</head>
<body class="ops-wallpaper-v2 antialiased" x-data="{ navOpen: false, accountOpen: false, isDesktop: window.innerWidth >= 1024, avatarUrl: @js(auth()->user()?->avatarUrl()), wallpaperUrl: @js(auth()->user()?->wallpaperUrl()) }" :style="{ '--ops-wallpaper-v2-image': wallpaperUrl ? 'url(' + wallpaperUrl + ')' : null }" @profile-saved.window="if ($event.detail.avatarUrl !== undefined) avatarUrl = $event.detail.avatarUrl; if ($event.detail.wallpaperUrl !== undefined) wallpaperUrl = $event.detail.wallpaperUrl" @resize.window="isDesktop = window.innerWidth >= 1024" @keydown.escape.window="if (navOpen) { navOpen = false; $nextTick(() => requestAnimationFrame(() => $refs.navToggle?.focus())) } accountOpen = false" @keydown.tab.window="if (navOpen && ! isDesktop) opsContainFocus($event, $refs.navPanel)">
    @php
        $navItems = [
            ['label' => 'Dashboard', 'route' => 'dashboard.index', 'match' => 'dashboard.*', 'icon' => 'dashboard'],
            ['label' => 'My Work', 'route' => 'work.index', 'match' => 'work.*', 'icon' => 'work'],
            ['label' => 'Cases', 'route' => 'cases.index', 'match' => 'cases.*', 'icon' => 'case'],
            ['label' => 'Job Sheets', 'route' => 'jobs.index', 'match' => 'jobs.*', 'icon' => 'job'],
            ['label' => 'Customers', 'route' => 'customers.index', 'match' => 'customers.*', 'icon' => 'customer'],
            ['label' => 'Reports', 'route' => 'reports.index', 'match' => 'reports.*', 'icon' => 'report'],
        ];
        $role = auth()->user()?->role;
        $roleValue = $role instanceof \BackedEnum ? $role->value : $role;
        $canSeeSettings = in_array($roleValue, ['ADM', 'MNG'], true);
    @endphp

    <div data-ops-app-shell class="ops-window min-h-screen lg:grid lg:min-h-0 lg:grid-cols-[16.5rem_minmax(0,1fr)]">
        <aside x-ref="navPanel" class="ops-sidebar fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col transition-transform duration-200 ease-out lg:static lg:translate-x-0" :class="navOpen && 'translate-x-0'" x-bind:inert="! navOpen && ! isDesktop" x-bind:aria-hidden="(! navOpen && ! isDesktop).toString()">
            <div class="flex h-[4.5rem] items-center justify-between px-4">
                <div class="flex min-w-0 items-center gap-3">
                    <a href="{{ Route::has('dashboard.index') ? route('dashboard.index') : '/' }}" class="min-w-0" wire:navigate><x-app-mark /></a>
                </div>
                <button x-ref="navClose" type="button" class="grid size-11 place-items-center rounded-[0.6rem] text-xl font-light text-muted transition hover:bg-black/[0.055] hover:text-ink lg:hidden" @click="navOpen = false; $nextTick(() => requestAnimationFrame(() => $refs.navToggle?.focus()))" aria-label="Close navigation">&times;</button>
            </div>

            <nav class="flex-1 overflow-y-auto py-4" aria-label="Primary navigation">
                <p class="mb-1.5 px-5 text-[0.67rem] font-semibold text-[#77777d]">Workspace</p>
                @foreach($navItems as $item)
                    <a href="{{ Route::has($item['route']) ? route($item['route']) : '#' }}" class="ops-nav-link" @click="navOpen = false" @if(request()->routeIs($item['match'])) aria-current="page" @endif wire:navigate>
                        <x-nav-icon :name="$item['icon']" />
                        <span>{{ $item['label'] }}</span>
                    </a>
                @endforeach

                @if($canSeeSettings)
                    <div class="mx-4 my-4 border-t border-black/10"></div>
                    <p class="mb-1.5 px-5 text-[0.67rem] font-semibold text-[#77777d]">Administration</p>
                    <a href="{{ Route::has('settings.index') ? route('settings.index') : '#' }}" class="ops-nav-link" @click="navOpen = false" @if(request()->routeIs('settings.*')) aria-current="page" @endif wire:navigate>
                        <x-nav-icon name="settings" />
                        <span>Settings</span>
                    </a>
                @endif
            </nav>

            <div class="relative border-t border-black/10 p-2.5" @click.outside="accountOpen = false">
                <button type="button" class="flex min-h-12 w-full items-center gap-3 rounded-[0.65rem] px-2 text-left transition hover:bg-white/55" @click="accountOpen = ! accountOpen" :aria-expanded="accountOpen">
                    <span class="grid size-8 shrink-0 place-items-center overflow-hidden rounded-full border border-black/10 bg-gradient-to-b from-white to-[#dfe3e9] text-[0.68rem] font-bold text-[#45454a] shadow-sm">
                        <template x-if="avatarUrl"><img :src="avatarUrl" alt="" class="size-full object-cover"></template>
                        <span x-cloak x-show="! avatarUrl">{{ str(auth()->user()?->name ?? 'U')->substr(0, 2)->upper() }}</span>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold text-ink">{{ auth()->user()?->name }}</span>
                        <span class="block truncate text-xs text-muted">{{ match($roleValue) { 'ADM' => 'Admin', 'MNG' => 'Manager', 'ENG' => 'Engineer', default => 'Team Member' } }}</span>
                    </span>
                    <svg class="size-3.5 text-muted" viewBox="0 0 20 20" fill="currentColor"><path d="m5.8 7.5 4.2 4.2 4.2-4.2 1.1 1.1-5.3 5.3-5.3-5.3z"/></svg>
                </button>
                <div x-cloak x-show="accountOpen" x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 translate-y-1 scale-[0.98]" x-transition:enter-end="opacity-100 translate-y-0 scale-100" x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0 translate-y-1" class="ops-popover absolute bottom-[4.35rem] left-2.5 right-2.5 p-1.5">
                    <a href="{{ Route::has('profile.edit') ? route('profile.edit') : '#' }}" class="ops-account-menu-item flex min-h-11 items-center px-3 text-sm font-medium text-ink hover:bg-black/[0.055]" wire:navigate>Profile</a>
                    <a href="{{ Route::has('preferences.edit') ? route('preferences.edit') : '#' }}" class="ops-account-menu-item flex min-h-11 items-center px-3 text-sm font-medium text-ink hover:bg-black/[0.055]" wire:navigate>Preferences</a>
                    @if(Route::has('logout'))
                        <form method="POST" action="{{ route('logout') }}">@csrf<button class="ops-account-menu-item flex min-h-11 w-full items-center px-3 text-left text-sm font-medium text-danger hover:bg-[#fff0f1]">Sign Out</button></form>
                    @endif
                </div>
            </div>
        </aside>

        <div x-cloak x-show="navOpen" x-transition.opacity class="fixed inset-0 z-30 bg-black/25 backdrop-blur-[2px] lg:hidden" @click="navOpen = false; $nextTick(() => requestAnimationFrame(() => $refs.navToggle?.focus()))" aria-hidden="true"></div>

        <div class="ops-content min-w-0 lg:col-start-2 lg:h-full lg:overflow-y-auto" x-bind:inert="navOpen && ! isDesktop">
            <header class="ops-toolbar sticky top-0 z-20 flex h-[4.5rem] items-center px-3 sm:px-5 lg:hidden">
                <button x-ref="navToggle" type="button" class="ops-liquid grid size-11 place-items-center rounded-full text-ink transition active:scale-95 lg:hidden" @click="navOpen = true; $nextTick(() => $refs.navClose.focus())" aria-label="Open navigation">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                </button>
            </header>

            <main id="main-content" class="ops-page-enter mx-auto w-full max-w-[92rem] px-4 py-5 sm:px-7 sm:py-6 lg:px-9 lg:py-6">
                <x-flash />
                {{ $slot }}
            </main>
        </div>
    </div>

    @livewireScripts
</body>
</html>
