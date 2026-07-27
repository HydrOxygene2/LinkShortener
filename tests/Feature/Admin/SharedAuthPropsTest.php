<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * The globally shared `auth` prop (HandleInertiaRequests::share).
 *
 * The admin log viewer introduced an `auth.can.accessAdmin` flag, and the
 * permission check behind it has a side effect on the very User instance that is
 * shared as `auth.user`. These tests pin the resulting payload on an ordinary
 * page, because a regression here affects every response in the application,
 * not just the admin area.
 */
class SharedAuthPropsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    public function test_roles_and_permissions_never_reach_the_shared_user_payload(): void
    {
        // Evaluating auth.can.accessAdmin calls can('access admin'), which
        // hydrates the roles and permissions relations on the shared User
        // instance. Without User::$hidden covering them, every role name and
        // every model_has_roles pivot row is serialised into EVERY Inertia
        // response — this is asserted on /dashboard, a page with nothing to do
        // with the admin area, because that is where the leak was invisible.
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('auth.user', fn (AssertableInertia $user) => $user
                    ->missing('roles')
                    ->missing('permissions')
                    ->etc()
                )
                ->etc()
            );

        // actingAs shares this exact instance with the middleware, so these two
        // assertions prove the relations really were hydrated during the request
        // and that the payload above is clean because of $hidden — not because
        // there was nothing to leak in the first place.
        $this->assertTrue($admin->relationLoaded('roles'));
        $this->assertTrue($admin->relationLoaded('permissions'));
    }

    public function test_admin_page_also_keeps_roles_out_of_the_shared_user_payload(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.logs.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('auth.user', fn (AssertableInertia $user) => $user
                    ->missing('roles')
                    ->missing('permissions')
                    ->etc()
                )
                ->etc()
            );
    }

    public function test_access_admin_capability_flag_is_true_for_an_admin(): void
    {
        $this->actingAs($this->admin())
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('auth.can.accessAdmin', true)
                ->etc()
            );
    }

    public function test_access_admin_capability_flag_is_false_for_an_ordinary_user(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('auth.can.accessAdmin', false)
                ->etc()
            );
    }

    public function test_hiding_the_role_relations_does_not_hide_the_avatar(): void
    {
        // Guards against over-hiding: `avatar` is an appended accessor backed by
        // the `media` relation, which sits in the same $hidden list.
        $this->actingAs($this->admin())
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('auth.user.avatar')
                ->etc()
            );
    }

    public function test_guest_page_renders_with_no_user_and_a_false_capability_flag(): void
    {
        // The flag is derived from a nullable user, so a guest must not trigger
        // a call on null.
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('auth.user', null)
                ->where('auth.can.accessAdmin', false)
                ->etc()
            );
    }
}
