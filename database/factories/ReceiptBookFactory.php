<?php

namespace Database\Factories;

use App\Models\ReceiptBook;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReceiptBook>
 */
class ReceiptBookFactory extends Factory
{
    protected $model = ReceiptBook::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $from = fake()->unique()->numberBetween(0, 9999) * 100 + 1;

        return [
            'tenant_id' => Tenant::factory(),
            'book_number' => fake()->unique()->numberBetween(1, 1000000),
            'serial_from' => $from,
            'serial_to' => $from + 99,
        ];
    }
}
