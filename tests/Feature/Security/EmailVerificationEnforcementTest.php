<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Security regression (audit finding #1): the API and token-management surface
 * must require a verified email, so an unverified account cannot mint or use
 * API tokens to bypass the verification gate the web dashboard enforces.
 */
class EmailVerificationEnforcementTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_user_cannot_use_the_api(): void
    {
        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/urls')->assertForbidden();
    }

    public function test_verified_user_can_use_the_api(): void
    {
        $user = User::factory()->create(); // verified by default
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/urls')->assertOk();
    }

    public function test_unverified_user_cannot_mint_api_tokens(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->post(route('api-tokens.store'), ['name' => 'test'])
            ->assertRedirect(route('verification.notice'));
    }

    public function test_verified_user_can_mint_api_tokens(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('api-tokens.store'), ['name' => 'test'])
            ->assertRedirect();
    }
}
