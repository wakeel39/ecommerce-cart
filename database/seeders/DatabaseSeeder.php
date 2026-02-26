<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->create(['email' => 'admin@example.com']);

        Product::insert([
            ['name' => 'Widget A', 'slug' => 'widget-a', 'description' => 'Nice widget', 'price' => 9.99, 'stock' => 100, 'image_path' => null, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Widget B', 'slug' => 'widget-b', 'description' => 'Better widget', 'price' => 19.99, 'stock' => 50, 'image_path' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }
}
