<?php

namespace Database\Seeders;

use App\Models\Tree;
use Illuminate\Database\Seeder;

class TreeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $count = app()->environment('testing') ? 1_000 : 10_000;
        Tree::factory($count)->create();
    }
}
