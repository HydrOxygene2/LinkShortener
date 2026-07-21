<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Exceptions\RoleDoesNotExist;

/**
 * Remove a role from a user by email (issue #48).
 *
 * Example: php artisan role:remove admin@example.com admin
 */
class RemoveRole extends Command
{
    protected $signature = 'role:remove {email : The user\'s email} {role : The role name to remove}';

    protected $description = 'Remove a role from a user by email';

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
            $user->removeRole($role);
        } catch (RoleDoesNotExist) {
            $this->error("Role '{$role}' does not exist.");

            return self::FAILURE;
        }

        Log::info('Role removed via console', ['user_id' => $user->id, 'role' => $role]);
        $this->info("Removed role '{$role}' from {$email}.");

        return self::SUCCESS;
    }
}
