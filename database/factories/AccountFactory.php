<?php

namespace Database\Factories;

use App\Models\Account;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Account>
 */
class AccountFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $email = fake()->unique()->userName().'@company.test';

        return [
            'email' => $email,
            'display_name' => fake()->name(),
            'is_active' => true,
        ];
    }

    public function disabled(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
