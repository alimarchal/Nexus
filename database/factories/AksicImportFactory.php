<?php

namespace Database\Factories;

use App\Models\AksicImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AksicImport>
 */
class AksicImportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'original_name' => 'aksic-import.xlsx',
            'file_path' => 'aksic-imports/'.fake()->uuid().'.xlsx',
            'status' => AksicImport::QUEUED,
            'last_row' => 1,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => AksicImport::COMPLETED,
            'total_rows' => 10,
            'processed_rows' => 10,
            'imported' => 10,
            'finished_at' => now(),
        ]);
    }
}
