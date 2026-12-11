<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Satu reservasi bisa memakai beberapa meja sekaligus (rombongan).
 * Tabel penghubung reservation_meja menyimpan semua meja milik sebuah reservasi.
 *
 * Kolom reservations.meja_id tetap ada dan diisi meja pertama, supaya data lama
 * dan tampilan lama tetap terbaca.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservation_meja', function (Blueprint $table) {
            $table->foreignId('reservation_id')->constrained('reservations')->cascadeOnDelete();
            $table->foreignId('meja_id')->constrained('meja')->cascadeOnDelete();
            $table->primary(['reservation_id', 'meja_id']);
            $table->index('meja_id');
        });

        // Pindahkan data lama: setiap reservasi yang sudah punya meja_id dimasukkan ke tabel baru
        DB::table('reservation_meja')->insertUsing(
            ['reservation_id', 'meja_id'],
            DB::table('reservations')->select('id', 'meja_id')->whereNotNull('meja_id')
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_meja');
    }
};
