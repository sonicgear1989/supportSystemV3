<?php

namespace Tests\Feature\Profile;

use App\Livewire\Profile\Show;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileAvatarTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_select_and_save_an_illustrated_profile_avatar(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertSee('Technical')
            ->assertSee('Operator')
            ->assertSee('Analyst')
            ->assertSee('Senior')
            ->assertSee('Field')
            ->set('avatar', 'male-analyst')
            ->call('saveProfile')
            ->assertHasNoErrors()
            ->assertDispatched('profile-saved');

        $this->assertSame('male-analyst', $user->fresh()->avatar);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $user->getKey(),
            'action' => 'identity.profile_updated',
        ]);
    }

    public function test_profile_rejects_an_avatar_outside_the_controlled_library(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->set('avatar', '../../etc/passwd')
            ->call('saveProfile')
            ->assertHasErrors('avatar');

        $this->assertNull($user->fresh()->avatar);
    }
}
