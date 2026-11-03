<?php

namespace Database\Factories;

use App\Enums\GuestVisitSource;
use App\Enums\GuestVisitStatus;
use App\Models\GuestVisit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GuestVisit>
 */
class GuestVisitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'TMU/'.fake()->unique()->numerify('########/###'),
            'status' => GuestVisitStatus::Scheduled,
            'source' => GuestVisitSource::WebForm,
            'visitor_name' => fake()->name(),
            'company_name' => 'PT '.fake()->company(),
            'phone' => fake()->numerify('0812########'),
            'visitor_count' => 2,
            'host_name' => 'Bagian Purchasing',
            'planned_at' => now()->addDay()->setTime(10, 0),
            'purpose' => 'Presentasi produk tinta',
        ];
    }
}
