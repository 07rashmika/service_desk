<?php

namespace Database\Factories;

use App\Enums\RoleName;
use App\Models\Project;
use App\Models\User;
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
            'name' => fake()->unique()->words(3, true),
            'description' => fake()->sentence(),
            'project_leader_id' => User::factory()->withRole(RoleName::ProjectLeader),
        ];
    }

    /**
     * Assign a specific leader to the project.
     */
    public function ledBy(User $leader): static
    {
        return $this->for($leader, 'leader');
    }
}
