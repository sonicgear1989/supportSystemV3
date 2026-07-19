<?php

namespace App\Livewire\Profile;

use App\Domain\Identity\Actions\UpdateProfile;
use App\Models\User;
use App\Support\ProfileWallpapers;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Preferences extends Component
{
    public string $wallpaper = ProfileWallpapers::DEFAULT;

    public function mount(): void
    {
        $this->wallpaper = $this->user()->wallpaper ?: ProfileWallpapers::DEFAULT;
    }

    public function saveWallpaperPreference(UpdateProfile $updateProfile): void
    {
        $user = $this->user();
        $updated = $updateProfile($user, $user, ['wallpaper' => $this->wallpaper]);
        $this->wallpaper = $updated->wallpaper ?: ProfileWallpapers::DEFAULT;
        $this->dispatch('profile-saved', wallpaperUrl: $updated->wallpaperUrl());
        $this->dispatch('wallpaper-preference-saved');
    }

    public function render(): mixed
    {
        return view('livewire.profile.preferences', [
            'wallpaperOptions' => ProfileWallpapers::all(),
        ])->layout('layouts.app', ['title' => 'Preferences']);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
