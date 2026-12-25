<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Safe for production: roles, category tree, attributes and one store location. No products, no customers. */
    public function run(): void { $this->call(FoundationSeeder::class); }
}
