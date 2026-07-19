<div>
    <x-settings-page-header title="Users" description="Manage workspace access and fixed-role permissions.">
        <x-slot:actions>
            <x-button wire:click="createNew"><span class="text-lg leading-none">+</span> New User</x-button>
        </x-slot:actions>
    </x-settings-page-header>

    <div class="ops-settings-workspace mt-7 max-w-5xl">
        <aside class="ops-settings-collection" aria-label="User accounts">
            <header class="ops-settings-collection-head">
                <div>
                    <p class="ops-settings-section-kicker">Accounts</p>
                    <h2>Workspace users</h2>
                </div>
                <span class="ops-settings-count">{{ $users->total() }}</span>
            </header>

            <div class="border-b border-line p-3">
                <label for="user-search" class="sr-only">Search users</label>
                <x-input id="user-search" type="search" wire:model.live.debounce.250ms="search" placeholder="Search users…" />
            </div>

            <div class="ops-settings-records">
                @forelse($users as $user)
                    <button type="button" wire:click="edit({{ $user->id }})" class="ops-settings-record group {{ $editingId === $user->id ? 'is-selected' : '' }}" aria-pressed="{{ $editingId === $user->id ? 'true' : 'false' }}">
                        <span class="ops-settings-avatar">
                            @if($user->avatarUrl())<img src="{{ $user->avatarUrl() }}" alt="">@else{{ str($user->name)->substr(0, 2)->upper() }}@endif
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-[0.84rem] font-semibold text-ink group-hover:text-cobalt-dark">{{ $user->name }}</span>
                            <span class="mt-0.5 block truncate text-[0.7rem] text-muted">{{ $user->username }} · {{ $user->role->label() }}</span>
                        </span>
                        <x-status :value="$user->is_active && !$user->trashed() ? 'active' : 'cancelled'" :label="$user->is_active && !$user->trashed() ? 'Active' : 'Inactive'" />
                    </button>
                @empty
                    <x-empty-state title="No users found" description="Try a different name, username or email." />
                @endforelse
            </div>
            <p wire:loading.delay wire:target="search" class="px-4 py-3 text-sm text-muted" role="status">Updating users…</p>
            @if($users->hasPages())<div class="border-t border-line p-3">{{ $users->links('components.pagination') }}</div>@endif
        </aside>

        <section class="ops-settings-editor" aria-labelledby="user-editor-title">
            <header class="ops-settings-editor-head">
                <div>
                    <p class="ops-settings-section-kicker">{{ $editingId ? 'Selected account' : 'New account' }}</p>
                    <h2 id="user-editor-title">{{ $editingId ? 'Edit Account' : 'Create Account' }}</h2>
                    <p>{{ $editingId ? 'Changes apply to the user’s next authorised request.' : 'Create a unique sign-in with a strong temporary password.' }}</p>
                </div>
            </header>

            <form wire:submit="save" class="ops-settings-form">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-field label="Username" for="user-username" :error="$errors->first('username')" required>
                        <x-input id="user-username" wire:model="username" autocomplete="off" :invalid="$errors->has('username')" />
                    </x-field>
                    <x-field label="Full name" for="user-name" :error="$errors->first('name')" required>
                        <x-input id="user-name" wire:model="name" autocomplete="name" :invalid="$errors->has('name')" />
                    </x-field>
                    <x-field label="Email" for="user-email" :error="$errors->first('email')" hint="Optional for internal-only accounts.">
                        <x-input id="user-email" type="email" wire:model="email" autocomplete="email" :invalid="$errors->has('email')" />
                    </x-field>
                    <x-field label="Role" for="user-role" :error="$errors->first('role')" required>
                        <x-select id="user-role" wire:model="role" :invalid="$errors->has('role')">
                            @foreach($roles as $roleOption)<option value="{{ $roleOption->value }}">{{ $roleOption->label() }}</option>@endforeach
                        </x-select>
                    </x-field>
                    <x-field class="sm:col-span-2" :label="$editingId ? 'New password' : 'Temporary password'" for="user-password" :error="$errors->first('password')" :hint="$editingId ? 'Leave blank to keep the existing password.' : 'At least 12 characters.'" :required="!$editingId">
                        <x-input id="user-password" type="password" wire:model="password" autocomplete="new-password" :invalid="$errors->has('password')" />
                    </x-field>
                </div>

                <label class="ops-settings-toggle-row">
                    <input type="checkbox" wire:model="isActive" class="size-4 rounded border-line text-cobalt focus:ring-cobalt">
                    <span><span class="block text-sm font-semibold text-ink">Active Account</span><span class="mt-0.5 block text-xs text-muted">Inactive users cannot sign in or perform authorised actions.</span></span>
                </label>
                @error('isActive')<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror

                @if($confirmingDeactivation)
                    <div class="ops-destructive-review" role="alert">
                        <p class="font-semibold">Deactivate this user?</p>
                        <p class="mt-1 text-sm">They will be signed out and cannot perform any further actions.</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <x-button type="submit" wire:loading.attr="disabled" wire:target="save" variant="danger">Confirm &amp; Save</x-button>
                            <x-button type="button" wire:click="$set('confirmingDeactivation', false)" variant="quiet">Go Back</x-button>
                        </div>
                    </div>
                @else
                    <div class="ops-settings-form-actions"><x-button type="submit" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">Save User</span><span wire:loading wire:target="save">Saving…</span></x-button></div>
                @endif
            </form>
        </section>
    </div>
</div>
