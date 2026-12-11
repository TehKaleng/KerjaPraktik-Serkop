<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Meja extends Model
{
    use HasFactory;

    protected $table = 'meja';

    protected $fillable = [
        'lantai',
        'nomor_meja',
        'kode',
        'kapasitas',
        'area',
    ];

    /** Lama 1 sesi reservasi (menit). */
    public const DURASI_SESI_MENIT = 120;

    /** Semua reservasi yang memakai meja ini (lewat tabel reservation_meja). */
    public function reservations()
    {
        return $this->belongsToMany(Reservation::class, 'reservation_meja');
    }

    /**
     * Reservasi lain di meja ini yang waktunya bentrok (selisih < durasi sesi) dengan tanggal & jam tertentu.
     * Dibandingkan sebagai datetime penuh, jadi aman untuk jam mendekati tengah malam.
     *
     * @param  array<int, string>  $status    status reservasi yang diperhitungkan
     * @param  int|null            $kecualiId reservasi yang tidak dihitung (mis. reservasi yang sedang diperiksa)
     */
    public function reservasiBentrok(string $tanggal, string $jam, array $status, ?int $kecualiId = null)
    {
        $target = Carbon::parse($tanggal . ' ' . substr($jam, 0, 5));

        return $this->reservations()
            ->whereDate('reservations.tanggal', $tanggal)
            ->whereIn('reservations.status', $status)
            ->when($kecualiId, fn ($q) => $q->where('reservations.id', '!=', $kecualiId))
            ->get()
            ->filter(function ($r) use ($target) {
                $mulai = Carbon::parse($r->tanggal->format('Y-m-d') . ' ' . substr($r->jam, 0, 5));

                return abs($target->diffInMinutes($mulai)) < self::DURASI_SESI_MENIT;
            })
            ->values();
    }

    /**
     * Meja dianggap terpakai HANYA oleh reservasi yang sudah dikonfirmasi admin.
     * Reservasi yang masih "pending" tidak mengunci meja, jadi beberapa pelanggan
     * bisa mengajukan meja dan jam yang sama; admin memilih mana yang dikonfirmasi.
     */
    public function tersediaPada(string $tanggal, string $jam, ?int $kecualiId = null): bool
    {
        return $this->reservasiBentrok($tanggal, $jam, ['confirmed'], $kecualiId)->isEmpty();
    }

    /**
     * Cek beberapa meja sekaligus. Mengembalikan [meja, reservasi yang bentrok] untuk meja pertama
     * yang sudah terkunci reservasi terkonfirmasi lain, atau null kalau semua meja kosong.
     *
     * @param  iterable<Meja>  $mejas
     */
    public static function cariBentrok(iterable $mejas, string $tanggal, string $jam, ?int $kecualiId = null): ?array
    {
        foreach ($mejas as $meja) {
            $bentrok = $meja->reservasiBentrok($tanggal, $jam, ['confirmed'], $kecualiId)->first();

            if ($bentrok) {
                return [$meja, $bentrok];
            }
        }

        return null;
    }

    /**
     * Aturan jumlah kursi untuk pilihan banyak meja:
     * - total kapasitas harus cukup untuk jumlah orang;
     * - tidak boleh ada meja "berlebih" (kalau meja terkecil dilepas, kursinya masih cukup),
     *   supaya rombongan kecil tidak mengunci banyak meja.
     * Mengembalikan pesan kesalahan, atau null kalau pilihan meja sudah pas.
     *
     * @param  \Illuminate\Support\Collection<int, Meja>  $mejas
     */
    public static function cekKursi($mejas, int $jumlahOrang): ?string
    {
        $total = (int) $mejas->sum('kapasitas');

        if ($total < $jumlahOrang) {
            $kurang = $jumlahOrang - $total;

            return "Kursi dari meja yang dipilih baru {$total}, kurang {$kurang} untuk {$jumlahOrang} orang. Tambah meja lagi.";
        }

        if ($mejas->count() > 1 && $total - (int) $mejas->min('kapasitas') >= $jumlahOrang) {
            return "Meja yang dipilih terlalu banyak: {$total} kursi untuk {$jumlahOrang} orang. Lepas salah satu meja.";
        }

        return null;
    }
}
