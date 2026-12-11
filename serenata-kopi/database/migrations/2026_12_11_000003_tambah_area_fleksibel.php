<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Area fleksibel (contoh: Lantai 3 yang muat 150+ orang).
 * - meja.fleksibel = true: "meja" ini adalah satu area bersama. Pelanggan memesan sejumlah kursi,
 *   bukan seluruh area, dan beberapa rombongan bisa memakai area yang sama selama kursinya cukup.
 * - reservation_meja.jumlah_kursi: kursi yang dipakai sebuah reservasi di meja/area tersebut.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meja', function (Blueprint $table) {
            $table->boolean('fleksibel')->default(false)->after('area');
        });

        Schema::table('reservation_meja', function (Blueprint $table) {
            $table->unsignedInteger('jumlah_kursi')->nullable()->after('meja_id');
        });
    }

    public function down(): void
    {
        Schema::table('reservation_meja', function (Blueprint $table) {
            $table->dropColumn('jumlah_kursi');
        });

        Schema::table('meja', function (Blueprint $table) {
            $table->dropColumn('fleksibel');
        });
    }
};
