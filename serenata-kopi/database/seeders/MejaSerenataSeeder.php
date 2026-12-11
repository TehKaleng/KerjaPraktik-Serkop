<?php

namespace Database\Seeders;

use App\Models\Meja;
use Illuminate\Database\Seeder;

/**
 * Susunan meja asli Serenata Coffee and Space.
 *
 * Jalankan: php artisan db:seed --class=MejaSerenataSeeder
 *
 * - Meja dengan kode yang sama diperbarui (kapasitas & area), jadi riwayat reservasinya tetap utuh.
 * - Meja lain yang tidak ada di daftar ini dihapus, KECUALI masih punya reservasi aktif
 *   (menunggu / terkonfirmasi); meja itu dilewati dan dilaporkan.
 * - Setiap lantai punya "Tambahan meja & kursi" (area fleksibel) untuk rombongan:
 *   pelanggan memesan sejumlah kursi, dan beberapa rombongan bisa berbagi selama kursinya cukup.
 *     Lantai 1: 23 kursi meja + 7 tambahan  = maks 30 orang
 *     Lantai 2: 38 kursi meja + 12 tambahan = maks 50 orang
 *     Lantai 3: 20 kursi meja + 100 tambahan
 */
class MejaSerenataSeeder extends Seeder
{
    /** [lantai, nomor, kapasitas, area, fleksibel] */
    private const SUSUNAN = [
        // Lantai 1: 4 meja isi 4 orang + 2 sofa
        [1, '01', 4, null],
        [1, '02', 4, null],
        [1, '03', 4, null],
        [1, '04', 4, null],
        [1, '05', 4, 'Sofa'],
        [1, '06', 3, 'Sofa'],
        [1, 'TAMBAHAN', 7, 'Tambahan meja & kursi', true],

        // Lantai 2: 6 meja non-smoking (satu di antaranya isi 2 orang) + 4 meja smoking room
        [2, '01', 4, 'Non-Smoking'],
        [2, '02', 4, 'Non-Smoking'],
        [2, '03', 4, 'Non-Smoking'],
        [2, '04', 4, 'Non-Smoking'],
        [2, '05', 4, 'Non-Smoking'],
        [2, '06', 2, 'Non-Smoking'],
        [2, '07', 4, 'Smoking Room'],
        [2, '08', 4, 'Smoking Room'],
        [2, '09', 4, 'Smoking Room'],
        [2, '10', 4, 'Smoking Room'],
        [2, 'TAMBAHAN', 12, 'Tambahan meja & kursi', true],

        // Lantai 3: 5 meja isi 4 orang + tambahan 100 kursi
        [3, '01', 4, null],
        [3, '02', 4, null],
        [3, '03', 4, null],
        [3, '04', 4, null],
        [3, '05', 4, null],
        [3, 'TAMBAHAN', 100, 'Tambahan meja & kursi', true],
    ];

    public function run(): void
    {
        $kodeDipakai = [];

        foreach (self::SUSUNAN as $baris) {
            [$lantai, $nomor, $kapasitas, $area] = $baris;
            $fleksibel = $baris[4] ?? false;
            $kode = "L{$lantai}-{$nomor}";
            $kodeDipakai[] = $kode;

            Meja::updateOrCreate(
                ['kode' => $kode],
                ['lantai' => $lantai, 'nomor_meja' => $nomor, 'kapasitas' => $kapasitas, 'area' => $area, 'fleksibel' => $fleksibel]
            );
        }

        $sisa = Meja::whereNotIn('kode', $kodeDipakai)->get();

        foreach ($sisa as $meja) {
            if ($meja->reservations()->whereIn('reservations.status', ['pending', 'confirmed'])->exists()) {
                $this->command?->warn("Meja {$meja->kode} dilewati karena masih punya reservasi aktif. Hapus lewat panel admin setelah reservasinya selesai.");

                continue;
            }

            $meja->delete();
            $this->command?->info("Meja {$meja->kode} dihapus (tidak ada di susunan baru).");
        }

        $this->command?->info('Susunan meja sudah diperbarui: ' . count($kodeDipakai) . ' meja/area (Lantai 1 maks 30, Lantai 2 maks 50, Lantai 3: 5 meja + 100 kursi tambahan).');
    }
}
