<?php

namespace Database\Seeders;

use App\Models\Click;
use App\Models\Url;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with a demo user, 10 URLs, and a
     * realistic number of clicks (50–200) per URL.
     */
    public function run(): void
    {
        // Roles/permissions first (issue #48) so users can be assigned roles.
        $this->call(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create([
            'name' => 'Demo User',
            'email' => 'demo@example.com',
        ]);

        // The demo user is promoted to admin only in local dev, so the seeded
        // login can exercise the admin area during QA. Never grant admin to a
        // known-credential demo account outside local (issue #48 review).
        $user->assignRole(app()->environment('local') ? 'admin' : 'user');

        // 10 links for the demo user, spanning a mix of realistic states.
        $urls = collect()
            ->merge(Url::factory(6)->for($user)->create())
            ->merge(Url::factory(1)->for($user)->expired()->create())
            ->merge(Url::factory(1)->for($user)->passwordProtected()->create())
            ->merge(Url::factory(1)->for($user)->withCustomSlug()->create())
            ->merge(Url::factory(1)->for($user)->inactive()->create());

        // Give each link 50–200 clicks and sync the denormalized counter.
        $urls->each(function (Url $url): void {
            $count = random_int(50, 200);

            Click::factory($count)->for($url)->create();

            $url->update(['click_count' => $count]);
        });
    }
}
