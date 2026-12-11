<?php

namespace Database\Seeders;

use App\Models\Meja;
use Illuminate\Database\Seeder;

class MejaSeeder extends Seeder
{
    public function run(): void
    {
        // Susunan asli kafe: meja per lantai + tambahan meja & kursi (lihat MejaSerenataSeeder)
        $this->call(MejaSerenataSeeder::class);
    }
}
