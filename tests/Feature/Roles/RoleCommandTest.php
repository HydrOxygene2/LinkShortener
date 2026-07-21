<?php

namespace Tests\Feature\Roles;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RoleCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_assign_role_command_assigns_a_role(): void
    {
        $user = User::factory()->create(['email' => 'target@example.com']);

        $this->artisan('role:assign', ['email' => 'target@example.com', 'role' => 'admin'])
            ->assertSuccessful();

        $this->assertTrue($user->fresh()->hasRole('admin'));
    }

    public function test_remove_role_command_removes_a_role(): void
    {
        $user = User::factory()->create(['email' => 'target@example.com']);
        $user->assignRole('admin');

        $this->artisan('role:remove', ['email' => 'target@example.com', 'role' => 'admin'])
            ->assertSuccessful();

        $this->assertFalse($user->fresh()->hasRole('admin'));
    }

    public function test_assign_role_fails_for_unknown_user(): void
    {
        $this->artisan('role:assign', ['email' => 'nobody@example.com', 'role' => 'admin'])
            ->assertFailed();
    }

    public function test_assign_role_fails_for_unknown_role(): void
    {
        User::factory()->create(['email' => 'target@example.com']);

        $this->artisan('role:assign', ['email' => 'target@example.com', 'role' => 'nonexistent'])
            ->assertFailed();
    }
}
