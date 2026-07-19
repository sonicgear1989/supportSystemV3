<?php

namespace Tests\Feature\Profile;

use App\Livewire\Profile\Preferences;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileWallpaperPreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_save_a_workspace_wallpaper_preference(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(Preferences::class)
            ->assertSee('Ocean Flow')
            ->assertSee('Aurora Current')
            ->assertSee('Silver Mist')
            ->assertSee('Dusk Bloom')
            ->set('wallpaper', 'silver-mist')
            ->call('saveWallpaperPreference')
            ->assertHasNoErrors()
            ->assertDispatched('profile-saved')
            ->assertDispatched('wallpaper-preference-saved');

        $this->assertSame('silver-mist', $user->fresh()->wallpaper);
    }

    public function test_wallpaper_preference_is_scoped_to_the_user_and_rejects_unknown_values(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(Preferences::class)
            ->set('wallpaper', 'https://example.test/untrusted.png')
            ->call('saveWallpaperPreference')
            ->assertHasErrors('wallpaper');

        $this->assertSame('ocean-flow', $user->fresh()->wallpaper);
        $this->assertSame('ocean-flow', $otherUser->fresh()->wallpaper);
    }
}
