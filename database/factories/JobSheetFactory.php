<?php

namespace Database\Factories;

use App\Domain\JobSheets\Enums\JobStatus;
use App\Domain\JobSheets\Enums\ServiceType;
use App\Models\Customer;
use App\Models\JobSheet;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<JobSheet> */
class JobSheetFactory extends Factory
{
    protected $model = JobSheet::class;

    public function definition(): array
    {
        return [
            'job_number' => 'JS-'.now()->format('Y').'-'.fake()->unique()->numerify('######'),
            'customer_id' => Customer::factory(),
            'engineer_id' => User::factory(),
            'customer_name' => fake()->company(),
            'contact_name' => fake()->name(),
            'address' => fake()->address(),
            'email' => fake()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            'service_at' => now(),
            'service_type' => ServiceType::Remote,
            'status' => JobStatus::Active,
            'actual_minutes' => 0,
            'billable_minutes' => 0,
            'discount_minutes' => 0,
            'lock_version' => 1,
        ];
    }

    public function status(JobStatus $status): static
    {
        return $this->state(fn (): array => ['status' => $status]);
    }

    public function onsite(): static
    {
        return $this->state(fn (): array => ['service_type' => ServiceType::Onsite]);
    }
}
