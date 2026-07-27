<?php

namespace Database\Factories;

use App\Models\LogEntry;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use RuntimeException;

/**
 * @extends Factory<LogEntry>
 */
class LogEntryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * created_at is set explicitly because LogEntry has $timestamps = false:
     * nothing else populates it, and a NULL created_at falls outside every
     * date-range filter.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'level' => 'error',
            'level_name' => 'ERROR',
            'message' => fake()->sentence(),
            'channel' => 'testing',
            'context' => ['request_id' => fake()->uuid()],
            'exception_class' => null,
            'file' => null,
            'line' => null,
            'trace' => null,
            'user_id' => null,
            'url' => fake()->url(),
            'method' => 'GET',
            'ip' => fake()->ipv4(),
            'created_at' => fake()->dateTimeBetween('-7 days', 'now'),
        ];
    }

    /**
     * A CRITICAL-level record.
     */
    public function critical(): static
    {
        return $this->state(fn (array $attributes): array => [
            'level' => 'critical',
            'level_name' => 'CRITICAL',
        ]);
    }

    /**
     * A record at an arbitrary PSR-3 level.
     */
    public function level(string $level): static
    {
        return $this->state(fn (array $attributes): array => [
            'level' => $level,
            'level_name' => strtoupper($level),
        ]);
    }

    /**
     * A record carrying exception details and a realistically long stack trace.
     */
    public function withException(string $class = RuntimeException::class): static
    {
        return $this->state(fn (array $attributes): array => [
            'exception_class' => $class,
            'file' => '/app/app/Services/UrlShortenerService.php',
            'line' => fake()->numberBetween(10, 400),
            // Long and multi-line on purpose: the detail view has to cope with
            // a real getTraceAsString() payload, not a one-liner.
            'trace' => $this->fakeTrace(),
        ]);
    }

    /**
     * A record attributed to an existing user.
     */
    public function forUser(User $user): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => $user->id,
        ]);
    }

    /**
     * A record whose user_id points at a user row that no longer exists.
     */
    public function orphanUser(int $id = 999999): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => $id,
        ]);
    }

    /**
     * A record written at a specific moment.
     */
    public function at(DateTimeInterface|string $when): static
    {
        return $this->state(fn (array $attributes): array => [
            'created_at' => $when,
        ]);
    }

    /**
     * A record from a specific log channel.
     */
    public function fromChannel(string $channel): static
    {
        return $this->state(fn (array $attributes): array => [
            'channel' => $channel,
        ]);
    }

    /**
     * A record captured during a specific HTTP method.
     */
    public function method(string $method): static
    {
        return $this->state(fn (array $attributes): array => [
            'method' => strtoupper($method),
        ]);
    }

    /**
     * A record captured at a specific URL.
     */
    public function atUrl(string $url): static
    {
        return $this->state(fn (array $attributes): array => [
            'url' => $url,
        ]);
    }

    /**
     * Build a multi-line stack trace of a few thousand characters.
     */
    private function fakeTrace(): string
    {
        $frames = [];

        for ($i = 0; $i < 30; $i++) {
            $frames[] = sprintf(
                '#%d /app/vendor/laravel/framework/src/Illuminate/Foundation/Http/Kernel.php(%d): Illuminate\\Foundation\\Http\\Kernel->%s(Object(Illuminate\\Http\\Request), Object(Closure))',
                $i,
                140 + $i,
                'sendRequestThroughRouter'
            );
        }

        $frames[] = '#'.count($frames).' {main}';

        return implode("\n", $frames);
    }
}
