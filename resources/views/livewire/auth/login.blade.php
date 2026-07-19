<div>
    <p class="text-xs font-semibold text-cobalt">Welcome Back</p>
    <h1 class="mt-2 text-[2rem] font-semibold tracking-[-0.045em] text-ink">Sign In</h1>
    <p class="mt-2 text-sm text-muted">Use your Support Operations account.</p>

    <form wire:submit="authenticate" class="mt-8 space-y-5" novalidate>
        <x-field label="Username" for="username" :error="$errors->first('username')" required>
            <x-input wire:model="username" id="username" name="username" type="text" autocomplete="username" autofocus required :invalid="$errors->has('username')" :aria-describedby="$errors->has('username') ? 'username-error' : null" />
        </x-field>

        <x-field label="Password" for="password" :error="$errors->first('password')" required>
            <x-input wire:model="password" id="password" name="password" type="password" autocomplete="current-password" required :invalid="$errors->has('password')" :aria-describedby="$errors->has('password') ? 'password-error' : null" />
        </x-field>

        <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm text-[#4f4f55]">
            <input wire:model="remember" type="checkbox" class="size-4 rounded-[0.3rem] border-black/20 text-cobalt focus:ring-cobalt">
            Keep me signed in on this device
        </label>

        <x-button type="submit" class="w-full" wire:loading.attr="disabled" wire:target="authenticate">
            <span wire:loading.remove wire:target="authenticate">Sign In</span>
            <span wire:loading wire:target="authenticate">Checking Account…</span>
        </x-button>
    </form>

    <p class="mt-8 border-t border-black/10 pt-5 text-xs leading-5 text-muted">Protected internal workspace for authorised support staff.</p>
</div>
