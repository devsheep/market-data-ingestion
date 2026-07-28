<?php

namespace Database\Factories;

use App\Models\Trade;
use App\Models\Instrument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Trade>
 */
class TradeFactory extends Factory
{
    protected $model = Trade::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'instrument_id' => Instrument::factory(),
            'price' => fake()->numberBetween(100, 100000),
            'quantity' => fake()->numberBetween(1, 5000),
            'executed_at' => fake()->dateTimeBetween('-1 year', 'now'),
        ];
    }
}
