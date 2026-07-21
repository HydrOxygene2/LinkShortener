<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Exceptions\RoleDoesNotExist;

/**
 * Assign a role to a user by email (issue #48).
 *
 * Example: php artisan role:assign admin@example.com admin
 */
class AssignRole extends Command
{
    protected $signature = 'role:assign {email : The user\'s email} {role : The role name to assign}';

    protected $description = 'Assign a role to a user by email';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $role = (string) $this->argument('role');

        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error("No user found with email {$email}.");

            return self::FAILURE;
        }

        try {
            $user->assignRole($role);
        } catch (RoleDoesNotExist) {
            $this->error("Role '{$role}' does not exist. Run the RolesAndPermissionsSeeder first.");

            return self::FAILURE;
        }

        Log::info('Role assigned via console', ['user_id' => $user->id, 'role' => $role]);
        $this->info("Assigned role '{$role}' to {$email}.");

        return self::SUCCESS;
    }
}
