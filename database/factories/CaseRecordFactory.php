<?php

namespace Database\Factories;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\Priority;
use App\Models\CaseRecord;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CaseRecord> */
class CaseRecordFactory extends Factory
{
    protected $model = CaseRecord::class;

    public function definition(): array
    {
        return [
            'case_number' => 'CASE-'.fake()->unique()->numerify('########'),
            'title' => fake()->sentence(6),
            'reported_at' => now()->subHours(fake()->numberBetween(1, 72)),
            'customer_id' => Customer::factory(),
            'contact_id' => null,
            'customer_name' => fake()->company(),
            'contact_name' => fake()->name(),
            'address' => fake()->address(),
            'email' => fake()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            'priority' => Priority::Normal,
            'status' => CaseStatus::Acknowledged,
            'description' => fake()->paragraphs(2, true),
            'handler_id' => User::factory(),
            'acknowledged_at' => now(),
            'lock_version' => 1,
        ];
    }

    public function status(CaseStatus $status): static
    {
        return $this->state(fn (): array => [
            'status' => $status,
            'closed_at' => $status === CaseStatus::Closed ? now() : null,
        ]);
    }
}
