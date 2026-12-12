<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // Accounts made in tests administer the panel, like every account before roles.
            'role' => 'admin',
        ];
    }

    /**
     * A user who works in the buckets assigned to them.
     *
     * @param  list<string>  $buckets
     */
    public function asUser(array $buckets = []): static
    {
        return $this->state(fn () => ['role' => 'user'])
            ->afterCreating(fn ($user) => $buckets === [] ? null : $user->setBuckets($buckets));
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
