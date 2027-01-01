<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(), 'username' => Str::lower(Str::random(16)),
            'password' => Str::password(24), 'must_change' => false, 'status' => 'aktif',
        ];
    }
}
