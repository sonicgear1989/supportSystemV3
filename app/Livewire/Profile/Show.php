<?php

namespace App\Livewire\Profile;

use App\Domain\Identity\Actions\ChangePassword;
use App\Domain\Identity\Actions\UpdateProfile;
use App\Models\User;
use App\Support\ProfileAvatars;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Show extends Component
{
    public string $name = '';

    public ?string $email = null;

    public ?string $avatar = null;

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        $user = $this->user();
        $this->name = $user->name;
        $this->email = $user->email;
        $this->avatar = $user->avatar;
    }

    public function saveProfile(UpdateProfile $updateProfile): void
    {
        $user = $this->user();
        $updated = $updateProfile($user, $user, $this->only(['name', 'email', 'avatar']));
        $this->name = $updated->name;
        $this->email = $updated->email;
        $this->avatar = $updated->avatar;
        $this->dispatch('profile-saved', avatarUrl: $updated->avatarUrl());
    }

    public function changePassword(ChangePassword $changePassword): void
    {
        $user = $this->user();
        $changePassword($user, $user, $this->only([
            'current_password',
            'password',
            'password_confirmation',
        ]), request()->session()->getId());
        $this->reset('current_password', 'password', 'password_confirmation');
        $this->dispatch('password-changed');
    }

    public function render(): mixed
    {
        return view('livewire.profile.show', [
            'user' => $this->user(),
            'avatarOptions' => ProfileAvatars::all(),
        ])
            ->layout('layouts.app', ['title' => 'Profile & security']);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
