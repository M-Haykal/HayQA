<?php

namespace Database\Factories;

use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'base_url' => fake()->url(),
            'login_config' => null,
            'max_pages' => 50,
            'max_depth' => 3,
            'request_delay_ms' => 1000,
            'respect_robots_txt' => true,
        ];
    }
}
