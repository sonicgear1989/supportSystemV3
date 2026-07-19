<?php

namespace App\Livewire\Settings;

use App\Domain\Identity\Actions\CreateUser;
use App\Domain\Identity\Actions\ResetUserPassword;
use App\Domain\Identity\Actions\UpdateUserAccount;
use App\Domain\Identity\Enums\Role;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Users extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public ?int $editingId = null;

    public string $username = '';

    public string $name = '';

    public string $email = '';

    public string $role = 'ENG';

    public bool $isActive = true;

    public bool $originalIsActive = true;

    public bool $confirmingDeactivation = false;

    public string $password = '';

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function edit(int $id): void
    {
        $user = User::withTrashed()->findOrFail($id);
        $this->authorize('update', $user);
        $this->editingId = $user->getKey();
        $this->username = $user->username;
        $this->name = $user->name;
        $this->email = $user->email ?? '';
        $this->role = $user->role->value;
        $this->isActive = $user->is_active;
        $this->originalIsActive = $user->is_active;
        $this->confirmingDeactivation = false;
        $this->password = '';
        $this->resetValidation();
    }

    public function createNew(): void
    {
        $this->authorize('create', User::class);
        $this->resetForm();
    }

    public function save(CreateUser $createUser, UpdateUserAccount $updateUser, ResetUserPassword $resetPassword): void
    {
        if ($this->editingId && $this->originalIsActive && ! $this->isActive && ! $this->confirmingDeactivation) {
            $this->confirmingDeactivation = true;

            return;
        }

        $input = [
            'username' => $this->username,
            'name' => $this->name,
            'email' => $this->email ?: null,
            'role' => $this->role,
            'is_active' => $this->isActive,
            'password' => $this->password,
        ];

        if ($this->editingId) {
            $user = User::withTrashed()->findOrFail($this->editingId);
            $user = $updateUser(Auth::user(), $user, $input);
            if (filled($this->password)) {
                $resetPassword(Auth::user(), $user, ['password' => $this->password]);
            }
        } else {
            $user = $createUser(Auth::user(), $input);
        }

        $this->editingId = $user->getKey();
        $this->originalIsActive = $user->is_active;
        $this->confirmingDeactivation = false;
        $this->password = '';
        session()->flash('success', 'User saved.');
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'username', 'name', 'email', 'password']);
        $this->role = Role::Engineer->value;
        $this->isActive = true;
        $this->originalIsActive = true;
        $this->confirmingDeactivation = false;
        $this->resetValidation();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $this->authorize('viewAny', User::class);

        return view('livewire.settings.users', [
            'users' => User::withTrashed()
                ->when($this->search !== '', function (Builder $query): void {
                    $term = '%'.addcslashes(trim($this->search), '%_').'%';
                    $query->where(fn (Builder $matches) => $matches
                        ->where('name', 'like', $term)
                        ->orWhere('username', 'like', $term)
                        ->orWhere('email', 'like', $term));
                })
                ->orderBy('name')
                ->paginate(20),
            'roles' => Role::cases(),
        ])->layout('layouts.app', ['title' => 'Users']);
    }
}
