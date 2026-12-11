<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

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
        'fleksibel',
    ];

    protected $casts = [
        'fleksibel' => 'boolean',
    ];

    /** Lama 1 sesi reservasi (menit). */
    public const DURASI_SESI_MENIT = 120;

    /** Semua reservasi yang memakai meja ini (lewat tabel reservation_meja). */
    public function reservations()
    {
        return $this->belongsToMany(Reservation::class, 'reservation_meja')->withPivot('jumlah_kursi');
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
     * Sisa kursi area fleksibel pada tanggal & jam tertentu
     * (kapasitas dikurangi kursi reservasi terkonfirmasi lain yang waktunya bentrok).
     */
    public function sisaKursi(string $tanggal, string $jam, ?int $kecualiId = null): int
    {
        $terpakai = $this->reservasiBentrok($tanggal, $jam, ['confirmed'], $kecualiId)
            ->sum(fn ($r) => (int) ($r->pivot->jumlah_kursi ?? $this->kapasitas));

        return max(0, $this->kapasitas - $terpakai);
    }

    /**
     * Meja dianggap terpakai HANYA oleh reservasi yang sudah dikonfirmasi admin.
     * Reservasi yang masih "pending" tidak mengunci meja, jadi beberapa pelanggan
     * bisa mengajukan meja dan jam yang sama; admin memilih mana yang dikonfirmasi.
     * Area fleksibel dianggap tersedia selama masih ada kursi kosong.
     */
    public function tersediaPada(string $tanggal, string $jam, ?int $kecualiId = null): bool
    {
        if ($this->fleksibel) {
            return $this->sisaKursi($tanggal, $jam, $kecualiId) > 0;
        }

        return $this->reservasiBentrok($tanggal, $jam, ['confirmed'], $kecualiId)->isEmpty();
    }

    /**
     * Cek beberapa meja sekaligus. Mengembalikan ['meja' => Meja, 'pesan' => string] untuk meja pertama
     * yang tidak bisa dipakai, atau null kalau semuanya bisa dipakai.
     *
     * @param  iterable<Meja>     $mejas
     * @param  array<int, int>    $kursi  kursi yang dibutuhkan di area fleksibel, per id meja
     */
    public static function cariBentrok(iterable $mejas, string $tanggal, string $jam, ?int $kecualiId = null, array $kursi = []): ?array
    {
        foreach ($mejas as $meja) {
            if ($meja->fleksibel) {
                $butuh = (int) ($kursi[$meja->id] ?? 1);
                $sisa  = $meja->sisaKursi($tanggal, $jam, $kecualiId);

                if ($butuh > $sisa) {
                    return ['meja' => $meja, 'pesan' => "{$meja->kode} hanya tersisa {$sisa} kursi di jam itu, sedangkan dibutuhkan {$butuh} kursi"];
                }

                continue;
            }

            $lain = $meja->reservasiBentrok($tanggal, $jam, ['confirmed'], $kecualiId)->first();

            if ($lain) {
                return ['meja' => $meja, 'pesan' => "Meja {$meja->kode} sudah terkonfirmasi untuk {$lain->nama} pukul " . substr($lain->jam, 0, 5)];
            }
        }

        return null;
    }

    /**
     * Membagi kursi untuk pilihan meja:
     * - meja biasa dihitung penuh sesuai kapasitasnya;
     * - area tambahan (fleksibel, satu per lantai) otomatis mengisi sisa kursi yang masih dibutuhkan,
     *   berurutan dari lantai terendah, sebanyak kursi yang masih kosong di area itu;
     * - total kursi harus cukup, area tambahan yang tidak terpakai tidak boleh ikut dipilih, dan
     *   tidak boleh ada meja biasa yang berlebih (kalau meja terkecil dilepas, kursinya masih cukup),
     *   supaya rombongan kecil tidak mengunci banyak meja.
     *
     * @param  Collection<int, Meja>      $mejas
     * @param  callable(Meja): int|null   $sisa   kursi kosong area tambahan di jam itu (default: kapasitas penuh)
     * @return array{pesan: ?string, kursi: array<int, int>}
     */
    public static function hitungKursi(Collection $mejas, int $jumlahOrang, ?callable $sisa = null): array
    {
        $biasa      = $mejas->reject(fn ($m) => $m->fleksibel);
        $areas      = $mejas->filter(fn ($m) => $m->fleksibel)->sortBy(['lantai', 'nomor_meja'])->values();
        $totalBiasa = (int) $biasa->sum('kapasitas');
        $kursi      = $biasa->mapWithKeys(fn ($m) => [$m->id => (int) $m->kapasitas])->all();

        if ($areas->isNotEmpty()) {
            $butuh = $jumlahOrang - $totalBiasa;

            foreach ($areas as $area) {
                if ($butuh < 1) {
                    return ['pesan' => "Kursi sudah cukup untuk {$jumlahOrang} orang, jadi {$area->kode} tidak perlu dipilih.", 'kursi' => $kursi];
                }

                $kosong = min((int) $area->kapasitas, $sisa ? (int) $sisa($area) : (int) $area->kapasitas);
                if ($kosong < 1) {
                    return ['pesan' => "{$area->kode} sudah penuh di jam itu. Pilih meja atau lantai lain.", 'kursi' => $kursi];
                }

                $kursi[$area->id] = min($butuh, $kosong);
                $butuh -= $kursi[$area->id];
            }

            if ($butuh > 0) {
                return ['pesan' => "Kursi yang dipilih masih kurang {$butuh} untuk {$jumlahOrang} orang. Tambah meja atau area di lantai lain.", 'kursi' => $kursi];
            }

            return ['pesan' => null, 'kursi' => $kursi];
        }

        if ($totalBiasa < $jumlahOrang) {
            $kurang = $jumlahOrang - $totalBiasa;

            return ['pesan' => "Kursi dari meja yang dipilih baru {$totalBiasa}, kurang {$kurang} untuk {$jumlahOrang} orang. Tambah meja lagi.", 'kursi' => $kursi];
        }

        if ($biasa->count() > 1 && $totalBiasa - (int) $biasa->min('kapasitas') >= $jumlahOrang) {
            return ['pesan' => "Meja yang dipilih terlalu banyak: {$totalBiasa} kursi untuk {$jumlahOrang} orang. Lepas salah satu meja.", 'kursi' => $kursi];
        }

        return ['pesan' => null, 'kursi' => $kursi];
    }

    /** Pesan kesalahan pembagian kursi, atau null kalau pilihan meja sudah pas. */
    public static function cekKursi(Collection $mejas, int $jumlahOrang): ?string
    {
        return self::hitungKursi($mejas, $jumlahOrang)['pesan'];
    }
}
