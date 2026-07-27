<?php

namespace Tests\Feature\Admin;

use App\Models\Url;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_admin_can_access_the_admin_dashboard(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        Url::factory()->count(2)->create(['user_id' => $admin->id]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/Dashboard')
                ->has('stats', fn (AssertableInertia $s) => $s
                    ->where('users', 1)
                    ->where('links', 2)
                    ->where('clicks', 0)
                )
                ->has('users', 1, fn (AssertableInertia $u) => $u
                    ->where('email', $admin->email)
                    ->where('roles', ['admin'])
                    ->etc()
                )
            );
    }

    public function test_user_with_the_permission_directly_can_access(): void
    {
        // Gating is permission-driven: a user granted 'access admin' directly
        // (no admin role) still gets in.
        $user = User::factory()->create();
        $user->givePermissionTo('access admin');

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertOk();
    }

    public function test_non_admin_user_is_forbidden(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_user_with_no_role_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('login'));
    }
}
