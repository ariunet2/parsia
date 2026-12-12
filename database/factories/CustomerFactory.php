<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return ['display_name' => fake()->name()];
    }

    public function assignedTo(User $user): static
    {
        return $this->state(['assigned_user_id' => $user->id]);
    }
}
