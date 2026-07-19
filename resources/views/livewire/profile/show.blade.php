<div class="mx-auto w-full max-w-5xl">
    <x-page-header title="Profile & security" description="{{ $user->username }} · {{ $user->role->label() }}" />

    <div class="ops-list-surface mt-6 grid gap-10 p-6 lg:grid-cols-2 lg:p-8">
        <section aria-labelledby="profile-details-title">
            <h2 id="profile-details-title" class="text-lg font-semibold text-ink">Profile Details</h2>
            <p class="mt-1 text-sm text-muted">Your avatar and name appear across the workspace.</p>

            <form wire:submit="saveProfile" class="mt-6 space-y-5" novalidate>
                <fieldset class="ops-profile-avatar-picker">
                    <legend class="text-sm font-semibold text-ink">Profile avatar</legend>
                    <p class="mt-1 text-xs leading-5 text-muted">Choose one of the illustrated workspace avatars.</p>
                    <div class="ops-profile-avatar-options mt-3">
                        @foreach($avatarOptions as $avatarKey => $option)
                            <label class="ops-profile-avatar-option">
                                <input type="radio" class="sr-only" wire:model="avatar" value="{{ $avatarKey }}" aria-label="{{ $option['label'] }} avatar">
                                <span class="ops-profile-avatar-visual">
                                    <img src="{{ asset($option['path']) }}" alt="" loading="lazy">
                                    <span class="ops-profile-avatar-check" aria-hidden="true">
                                        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m3.5 8 2.8 2.8 6.2-6.2"/></svg>
                                    </span>
                                </span>
                                <span class="ops-profile-avatar-label">{{ $option['label'] }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('avatar')<p class="ops-form-error mt-2">{{ $message }}</p>@enderror
                </fieldset>
                <x-field label="Display name" for="profile-name" required :error="$errors->first('name')">
                    <x-input id="profile-name" wire:model="name" autocomplete="name" required :invalid="$errors->has('name')" />
                </x-field>
                <x-field label="Email" for="profile-email" hint="Optional; used for internal notifications." :error="$errors->first('email')">
                    <x-input id="profile-email" wire:model="email" type="email" autocomplete="email" :invalid="$errors->has('email')" />
                </x-field>
                <div class="flex flex-wrap items-center gap-4">
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="saveProfile">
                        <span wire:loading.remove wire:target="saveProfile">Save Profile</span>
                        <span wire:loading wire:target="saveProfile">Saving…</span>
                    </x-button>
                    <p x-data="{ shown: false }" x-on:profile-saved.window="shown = true; setTimeout(() => shown = false, 2600)" x-show="shown" x-cloak class="text-sm font-medium text-positive" role="status">Profile saved.</p>
                </div>
            </form>
        </section>

        <section class="border-t border-line pt-8 lg:border-l lg:border-t-0 lg:pl-10 lg:pt-0" aria-labelledby="password-title">
            <h2 id="password-title" class="text-lg font-semibold text-ink">Change Password</h2>
            <p class="mt-1 text-sm leading-6 text-muted">Use at least 12 characters with upper and lower case letters and a number. Other signed-in devices will be signed out.</p>

            <form wire:submit="changePassword" class="mt-6 space-y-5" novalidate>
                <x-field label="Current password" for="current-password" required :error="$errors->first('current_password')">
                    <x-input id="current-password" wire:model="current_password" type="password" autocomplete="current-password" required :invalid="$errors->has('current_password')" />
                </x-field>
                <x-field label="New password" for="new-password" required :error="$errors->first('password')">
                    <x-input id="new-password" wire:model="password" type="password" autocomplete="new-password" required :invalid="$errors->has('password')" />
                </x-field>
                <x-field label="Confirm new password" for="confirm-password" required>
                    <x-input id="confirm-password" wire:model="password_confirmation" type="password" autocomplete="new-password" required />
                </x-field>
                <div class="flex flex-wrap items-center gap-4">
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="changePassword" variant="secondary">
                        <span wire:loading.remove wire:target="changePassword">Update Password</span>
                        <span wire:loading wire:target="changePassword">Updating…</span>
                    </x-button>
                    <p x-data="{ shown: false }" x-on:password-changed.window="shown = true; setTimeout(() => shown = false, 2600)" x-show="shown" x-cloak class="text-sm font-medium text-positive" role="status">Password updated.</p>
                </div>
            </form>
        </section>

    </div>
</div>
