<?php

namespace Database\Factories;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Ticket>
 */
class TicketFactory extends Factory
{
    protected $model = Ticket::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'created_by' => User::factory(),
            'title' => fake()->sentence(),
            'category' => fake()->randomElement(['security', 'infrastructure', 'access', 'incident']),
            'priority' => fake()->randomElement(['low', 'medium', 'high', 'critical']),
            'status' => 'open',
            'description' => fake()->paragraph(),
            'sla_hours' => 24,
            'due_at' => now()->addHours(24),
            'assigned_to' => null,
            'admin_response' => null,
            'first_response_at' => null,
            'resolved_at' => null,
            'closed_at' => null,
        ];
    }
}
