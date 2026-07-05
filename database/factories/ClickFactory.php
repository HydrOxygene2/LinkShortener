<?php

namespace Database\Factories;

use App\Models\Click;
use App\Models\Url;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Click>
 */
class ClickFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $browser = fake()->randomElement(['Chrome', 'Firefox', 'Safari', 'Edge', 'Opera']);
        $os = fake()->randomElement(['Windows', 'macOS', 'Linux', 'Android', 'iOS']);
        $referrer = fake()->optional()->url();

        return [
            'url_id' => Url::factory(),
            'ip_address' => fake()->boolean(80) ? fake()->ipv4() : fake()->ipv6(),
            'user_agent' => fake()->userAgent(),
            'referrer' => $referrer,
            'referrer_domain' => $referrer ? parse_url($referrer, PHP_URL_HOST) : null,
            'browser' => $browser,
            'browser_version' => fake()->numberBetween(80, 130).'.0',
            'os' => $os,
            'device_type' => fake()->randomElement(['desktop', 'mobile', 'tablet', 'bot']),
            'is_bot' => fake()->boolean(5),
            'country' => fake()->countryCode(),
            'city' => fake()->city(),
            'created_at' => fake()->dateTimeBetween('-3 months', 'now'),
        ];
    }

    /**
     * A click coming from a mobile phone.
     */
    public function mobile(): static
    {
        return $this->state(fn (array $attributes): array => [
            'device_type' => 'mobile',
            'os' => fake()->randomElement(['Android', 'iOS']),
            'browser' => fake()->randomElement(['Chrome', 'Safari']),
        ]);
    }

    /**
     * A click coming from a desktop computer.
     */
    public function desktop(): static
    {
        return $this->state(fn (array $attributes): array => [
            'device_type' => 'desktop',
            'os' => fake()->randomElement(['Windows', 'macOS', 'Linux']),
            'browser' => fake()->randomElement(['Chrome', 'Firefox', 'Edge']),
        ]);
    }

    /**
     * A click coming from a tablet.
     */
    public function tablet(): static
    {
        return $this->state(fn (array $attributes): array => [
            'device_type' => 'tablet',
            'os' => fake()->randomElement(['iPadOS', 'Android']),
            'browser' => fake()->randomElement(['Safari', 'Chrome']),
        ]);
    }
}
