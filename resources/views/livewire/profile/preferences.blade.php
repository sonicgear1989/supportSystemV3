<div class="mx-auto w-full max-w-6xl">
    <x-page-header title="Preferences" description="Personalise how your workspace looks." />

    <section class="ops-list-surface mt-6 p-6 lg:p-8" aria-labelledby="workspace-appearance-title">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 id="workspace-appearance-title" class="text-lg font-semibold text-ink">Workspace Appearance</h2>
                <p class="mt-1 text-sm text-muted">Choose the wallpaper behind your glass workspace.</p>
            </div>
            <p class="text-xs font-medium text-muted">Saved for your account</p>
        </div>

        <form wire:submit="saveWallpaperPreference" class="mt-6" novalidate>
            <fieldset>
                <legend class="sr-only">Wallpaper preference</legend>
                <div class="ops-profile-wallpaper-options">
                    @foreach($wallpaperOptions as $wallpaperKey => $option)
                        <label class="ops-profile-wallpaper-option">
                            <input type="radio" class="sr-only" wire:model="wallpaper" value="{{ $wallpaperKey }}" aria-label="{{ $option['label'] }} wallpaper">
                            <span class="ops-profile-wallpaper-preview">
                                <img src="{{ asset($option['path']) }}" alt="" loading="lazy">
                                <span class="ops-profile-wallpaper-check" aria-hidden="true">
                                    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m3.5 8 2.8 2.8 6.2-6.2"/></svg>
                                </span>
                            </span>
                            <span class="ops-profile-wallpaper-copy">
                                <strong>{{ $option['label'] }}</strong>
                                <small>{{ $option['description'] }}</small>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('wallpaper')<p class="ops-form-error mt-3">{{ $message }}</p>@enderror
            </fieldset>

            <div class="mt-6 flex flex-wrap items-center gap-4">
                <x-button type="submit" wire:loading.attr="disabled" wire:target="saveWallpaperPreference">
                    <span wire:loading.remove wire:target="saveWallpaperPreference">Save Preference</span>
                    <span wire:loading wire:target="saveWallpaperPreference">Saving…</span>
                </x-button>
                <p x-data="{ shown: false }" x-on:wallpaper-preference-saved.window="shown = true; setTimeout(() => shown = false, 2600)" x-show="shown" x-cloak class="text-sm font-medium text-positive" role="status">Wallpaper updated.</p>
            </div>
        </form>
    </section>
</div>
