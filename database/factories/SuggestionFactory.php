<?php

namespace Database\Factories;

use App\Enums\SuggestionCategory;
use App\Enums\SuggestionStatus;
use App\Models\Suggestion;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Suggestion>
 */
class SuggestionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'SRN-'.Str::upper(Str::random(6)),
            'category' => SuggestionCategory::Suggestion,
            'title' => 'Tambah kipas di area packing',
            'body' => 'Area packing panas sekali di siang hari.',
            'status' => SuggestionStatus::New,
            'submitted_on' => today(),
        ];
    }
}
