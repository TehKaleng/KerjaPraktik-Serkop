<?php

namespace Database\Seeders;

use App\Models\Meja;
use Illuminate\Database\Seeder;

/**
 * Susunan meja asli Serenata Coffee and Space untuk Lantai 1 dan Lantai 2.
 *
 * Jalankan: php artisan db:seed --class=MejaSerenataSeeder
 *
 * - Meja dengan kode yang sama diperbarui (kapasitas & area), jadi riwayat reservasinya tetap utuh.
 * - Meja lain di Lantai 1 & 2 yang tidak ada di daftar ini dihapus, KECUALI masih punya
 *   reservasi aktif (menunggu / terkonfirmasi); meja itu dilewati dan dilaporkan.
 * - Lantai 3 tidak disentuh. Atur meja Lantai 3 lewat menu Meja di panel admin.
 */
class MejaSerenataSeeder extends Seeder
{
    /** [lantai, nomor, kapasitas, area] */
    private const SUSUNAN = [
        // Lantai 1: 4 meja isi 4 orang + 2 sofa
        [1, '01', 4, null],
        [1, '02', 4, null],
        [1, '03', 4, null],
        [1, '04', 4, null],
        [1, '05', 4, 'Sofa'],
        [1, '06', 3, 'Sofa'],

        // Lantai 2: 4 meja non-smoking + 4 meja smoking room, semuanya isi 4 orang
        [2, '01', 4, 'Non-Smoking'],
        [2, '02', 4, 'Non-Smoking'],
        [2, '03', 4, 'Non-Smoking'],
        [2, '04', 4, 'Non-Smoking'],
        [2, '05', 4, 'Smoking Room'],
        [2, '06', 4, 'Smoking Room'],
        [2, '07', 4, 'Smoking Room'],
        [2, '08', 4, 'Smoking Room'],
    ];

    public function run(): void
    {
        $kodeDipakai = [];

        foreach (self::SUSUNAN as [$lantai, $nomor, $kapasitas, $area]) {
            $kode = "L{$lantai}-{$nomor}";
            $kodeDipakai[] = $kode;

            Meja::updateOrCreate(
                ['kode' => $kode],
                ['lantai' => $lantai, 'nomor_meja' => $nomor, 'kapasitas' => $kapasitas, 'area' => $area]
            );
        }

        $sisa = Meja::whereIn('lantai', [1, 2])->whereNotIn('kode', $kodeDipakai)->get();

        foreach ($sisa as $meja) {
            if ($meja->reservations()->whereIn('reservations.status', ['pending', 'confirmed'])->exists()) {
                $this->command?->warn("Meja {$meja->kode} dilewati karena masih punya reservasi aktif. Hapus lewat panel admin setelah reservasinya selesai.");

                continue;
            }

            $meja->delete();
            $this->command?->info("Meja {$meja->kode} dihapus (tidak ada di susunan baru).");
        }

        $this->command?->info('Susunan meja Lantai 1 & 2 sudah diperbarui (' . count($kodeDipakai) . ' meja).');
    }
}
