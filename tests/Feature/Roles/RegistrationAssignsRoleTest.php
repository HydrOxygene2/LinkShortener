<?php

namespace Tests\Feature\Roles;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RegistrationAssignsRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_new_registration_receives_the_user_role(): void
    {
        $this->post('/register', [
            'name' => 'New Person',
            'email' => 'newperson@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $user = User::where('email', 'newperson@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('user'));
    }
}
