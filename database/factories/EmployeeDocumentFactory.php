<?php

namespace Database\Factories;

use App\Enums\DocumentType;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeDocument>
 */
class EmployeeDocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'type' => DocumentType::Ktp,
            'number' => fake()->numerify('36710############'),
            'disk' => 'local',
            'path' => 'dokumen-karyawan/'.fake()->uuid().'.pdf',
            'original_name' => 'ktp.pdf',
        ];
    }
}
