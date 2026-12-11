<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;

class Reservation extends Model
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'user_id',
        'meja_id',
        'nama',
        'whatsapp',
        'tanggal',
        'jam',
        'jumlah_orang',
        'catatan',
        'status',
        'metode_bayar',
        'status_bayar',
        'total_harga',
    ];

    protected $casts = [
        'tanggal'              => 'date',
        'pengingat_dikirim_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Meja pertama (kolom lama). Untuk daftar lengkap pakai mejas() / daftarMeja(). */
    public function meja()
    {
        return $this->belongsTo(Meja::class, 'meja_id');
    }

    /** Semua meja yang dipakai reservasi ini (bisa lebih dari satu untuk rombongan). */
    public function mejas()
    {
        return $this->belongsToMany(Meja::class, 'reservation_meja')
            ->withPivot('jumlah_kursi')
            ->orderBy('meja.lantai')
            ->orderBy('meja.nomor_meja');
    }

    /** Daftar meja reservasi ini; data lama yang belum punya baris di reservation_meja memakai meja_id. */
    public function daftarMeja()
    {
        $mejas = $this->mejas;

        if ($mejas->isEmpty() && $this->meja) {
            return collect([$this->meja]);
        }

        return $mejas;
    }

    /** Kursi yang dipakai reservasi ini di sebuah meja (area fleksibel: sesuai jumlah yang dipesan). */
    public function kursiDi(Meja $meja): int
    {
        return (int) ($meja->pivot->jumlah_kursi ?? $meja->kapasitas);
    }

    /** Kode semua meja, contoh: "L1-01, L1-02, L3-AREA (40 kursi)". */
    public function kodeMeja(): string
    {
        $kode = $this->daftarMeja()
            ->map(fn ($m) => $m->fleksibel ? "{$m->kode} ({$this->kursiDi($m)} kursi)" : $m->kode)
            ->implode(', ');

        return $kode !== '' ? $kode : '-';
    }

    /** Total kursi dari semua meja yang dipilih (area fleksibel dihitung sesuai kursi yang dipesan). */
    public function kapasitasMeja(): int
    {
        return (int) $this->daftarMeja()->sum(fn ($m) => $this->kursiDi($m));
    }

    /** Jam selesai sesi (jam mulai + durasi sesi), contoh "17:41". */
    public function jamSelesai(): string
    {
        return $this->waktuMulai()->addMinutes(Meja::DURASI_SESI_MENIT)->format('H:i');
    }

    public function items()
    {
        return $this->hasMany(ReservationItem::class);
    }

    /** Tanggal + jam reservasi dalam satu objek waktu (zona waktu aplikasi, WIB). */
    public function waktuMulai(): Carbon
    {
        return Carbon::parse($this->tanggal->format('Y-m-d') . ' ' . substr($this->jam, 0, 5));
    }
}
