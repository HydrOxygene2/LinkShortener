<?php

namespace Database\Factories;

use App\Models\Url;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Url>
 */
class UrlFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'original_url' => fake()->url(),
            'slug' => fake()->unique()->regexify('[a-zA-Z0-9]{6}'),
            'title' => fake()->optional()->sentence(3),
            'is_custom_slug' => false,
            'password' => null,
            'expires_at' => null,
            'max_clicks' => null,
            'is_active' => true,
            'click_count' => 0,
        ];
    }

    /**
     * A link whose expiration date is in the past.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'expires_at' => fake()->dateTimeBetween('-1 month', '-1 day'),
        ]);
    }

    /**
     * A password-protected link (the raw password is hashed by the model cast).
     */
    public function passwordProtected(): static
    {
        return $this->state(fn (array $attributes): array => [
            'password' => 'password',
        ]);
    }

    /**
     * A link that uses a user-specified custom slug.
     */
    public function withCustomSlug(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_custom_slug' => true,
            'slug' => fake()->unique()->regexify('[a-z0-9-]{4,12}'),
        ]);
    }

    /**
     * A disabled link.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
