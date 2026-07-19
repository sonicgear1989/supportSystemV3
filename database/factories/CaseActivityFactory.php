<?php

namespace Database\Factories;

use App\Domain\Cases\Enums\ActivityAudience;
use App\Domain\Cases\Enums\ActivityType;
use App\Models\CaseActivity;
use App\Models\CaseRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CaseActivity> */
class CaseActivityFactory extends Factory
{
    protected $model = CaseActivity::class;

    public function definition(): array
    {
        return [
            'case_id' => CaseRecord::factory(),
            'type' => ActivityType::InternalNote,
            'audience' => ActivityAudience::Internal,
            'body' => fake()->paragraph(),
            'is_important' => false,
            'is_system' => false,
            'created_by' => User::factory(),
        ];
    }
}
