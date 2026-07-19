<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ActiveUserMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_authenticated_user_is_signed_out(): void
    {
        Route::middleware(['web', EnsureUserIsActive::class])
            ->get('/__tests/active-account', fn (): string => 'allowed');

        $user = User::factory()->inactive()->create();

        $this->actingAs($user)
            ->get('/__tests/active-account')
            ->assertRedirect('/login');

        $this->assertGuest();
    }
}
