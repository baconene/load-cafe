<?php

namespace Database\Seeders;

use App\Models\Modifier;
use Illuminate\Database\Seeder;

class ModifierSeeder extends Seeder
{
    public function run(): void
    {
        $modifiers = [
            ['name' => 'Extra Shot', 'price' => 25.00],
            ['name' => 'Oat Milk', 'price' => 50.00],
            ['name' => 'Vanilla Syrup', 'price' => 15.00],
            ['name' => 'Caramel Syrup', 'price' => 15.00],
            ['name' => 'Hazelnut Syrup', 'price' => 15.00],
            ['name' => 'Less Sugar', 'price' => 0.00],
            ['name' => 'Caramel Drizzle', 'price' => 30.00],
            ['name' => 'Whipped Cream', 'price' => 25.00],
        ];

        foreach ($modifiers as $modifier) {
            Modifier::create($modifier);
        }
    }
}
