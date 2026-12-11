<?php

namespace Database\Factories;

use App\Enums\SurveyStatus;
use App\Models\Survey;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Survey>
 */
class SurveyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Survei kepuasan kerja',
            'questions' => [
                ['text' => 'Seberapa puas Anda bekerja di sini?', 'type' => Survey::TYPE_SCALE, 'options' => []],
                ['text' => 'Fasilitas yang paling perlu diperbaiki', 'type' => Survey::TYPE_CHOICE, 'options' => ['Kantin', 'Toilet', 'Parkir']],
                ['text' => 'Saran Anda', 'type' => Survey::TYPE_TEXT, 'options' => []],
            ],
            'status' => SurveyStatus::Draft,
        ];
    }
}
