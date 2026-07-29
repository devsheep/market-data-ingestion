<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Instrument;
use Illuminate\Support\Carbon;

class InstrumentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Instrument::insert([
            [
                'symbol' => 'AAPL',
                'name' => 'Apple Inc.',
                'currency' => 'USD',
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
            [
                'symbol' => 'MSFT',
                'name' => 'Microsoft Corporation',
                'currency' => 'USD',
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
            [
                'symbol' => 'GOOGL',
                'name' => 'Alphabet Inc. Class A',
                'currency' => 'USD',
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
            [
                'symbol' => 'AMZN',
                'name' => 'Amazon.com Inc.',
                'currency' => 'USD',
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
            [
                'symbol' => 'META',
                'name' => 'Meta Platforms Inc.',
                'currency' => 'USD',
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
            [
                'symbol' => 'NVDA',
                'name' => 'NVIDIA Corporation',
                'currency' => 'USD',
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
            [
                'symbol' => 'TSLA',
                'name' => 'Tesla Inc.',
                'currency' => 'USD',
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
            [
                'symbol' => 'ENI',
                'name' => 'Eni S.p.A.',
                'currency' => 'EUR',
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
            [
                'symbol' => 'ENEL',
                'name' => 'Enel S.p.A.',
                'currency' => 'EUR',
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
            [
                'symbol' => 'ISP',
                'name' => 'Intesa Sanpaolo S.p.A.',
                'currency' => 'EUR',
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
        ]);
    }
}