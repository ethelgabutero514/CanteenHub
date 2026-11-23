<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Holiday;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = env('SEED_PASSWORD', 'ChangeMe123!');

        // forceCreate is used because role and wallet_balance are not fillable.
        $users = [
            ['student_no' => '2026-0001', 'name' => 'Ana Dela Cruz', 'email' => 'ana@example.test',   'role' => 'student', 'wallet_balance' => 150],
            ['student_no' => '2026-0002', 'name' => 'Ben Santos',    'email' => 'ben@example.test',   'role' => 'student', 'wallet_balance' => 80],
            ['student_no' => null,        'name' => 'Carla Reyes',   'email' => 'staff@example.test', 'role' => 'staff',   'wallet_balance' => 0],
            ['student_no' => null,        'name' => 'Admin Canteen', 'email' => 'admin@example.test', 'role' => 'admin',   'wallet_balance' => 0],
        ];

        foreach ($users as $u) {
            User::forceCreate($u + ['password' => $password]);
        }

        $categories = collect(['Meals', 'Snacks', 'Drinks', 'Desserts'])
            ->mapWithKeys(fn ($name) => [$name => Category::create(['name' => $name])->id]);

        $menu = [
            ['Meals',    'Chicken Adobo with Rice', 'Classic adobo, 1 cup rice',   65, 40],
            ['Meals',    'Pork Sinigang',           'Sour soup with rice',         70, 30],
            ['Meals',    'Fried Chicken Meal',      '1 pc chicken, rice, gravy',   75, 35],
            ['Snacks',   'Siomai (4 pcs)',          'Steamed, with chili sauce',   30, 60],
            ['Snacks',   'Banana Cue',              'Caramelized saba on a stick', 15, 50],
            ['Drinks',   'Iced Tea',                '16 oz',                       20, 80],
            ['Drinks',   'Bottled Water',           '500 ml',                      15, 100],
            ['Desserts', 'Leche Flan',              'Single slice',                25, 20],
        ];

        foreach ($menu as [$cat, $name, $desc, $price, $stock]) {
            MenuItem::create([
                'category_id' => $categories[$cat],
                'name' => $name,
                'description' => $desc,
                'price' => $price,
                'stock' => $stock,
            ]);
        }

        Holiday::create(['holiday_date' => '2026-12-25', 'name' => 'Christmas Day']);
        Holiday::create(['holiday_date' => '2026-12-30', 'name' => 'Rizal Day']);
    }
}