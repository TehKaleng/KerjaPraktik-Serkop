<?php

namespace Database\Seeders;

use App\Models\Meja;
use Illuminate\Database\Seeder;

class MejaSeeder extends Seeder
{
    public function run(): void
    {
        // Lantai 1 & 2 memakai susunan asli kafe (lihat MejaSerenataSeeder).
        // Lantai 3 diatur lewat menu Meja di panel admin.
        $this->call(MejaSerenataSeeder::class);
    }
}
