<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keterangan area/jenis tempat duduk, contoh: "Sofa", "Non-Smoking", "Smoking Room".
 * Ditampilkan di tombol meja pada form reservasi dan di halaman admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meja', function (Blueprint $table) {
            $table->string('area', 40)->nullable()->after('kapasitas');
        });
    }

    public function down(): void
    {
        Schema::table('meja', function (Blueprint $table) {
            $table->dropColumn('area');
        });
    }
};
