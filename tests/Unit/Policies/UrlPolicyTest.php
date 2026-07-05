<?php

namespace Tests\Unit\Policies;

use App\Models\Url;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UrlPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_is_allowed(): void
    {
        $user = User::factory()->create();
        $url = Url::factory()->for($user)->create();

        $this->assertTrue($user->can('view', $url));
        $this->assertTrue($user->can('update', $url));
        $this->assertTrue($user->can('delete', $url));
        $this->assertTrue($user->can('toggle', $url));
    }

    public function test_non_owner_is_denied(): void
    {
        $other = User::factory()->create();
        $url = Url::factory()->for(User::factory())->create();

        $this->assertFalse($other->can('view', $url));
        $this->assertFalse($other->can('update', $url));
        $this->assertFalse($other->can('delete', $url));
    }
}
