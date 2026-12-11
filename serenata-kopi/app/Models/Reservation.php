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

    /** Kode semua meja, contoh: "L1-01, L1-02". */
    public function kodeMeja(): string
    {
        $kode = $this->daftarMeja()->pluck('kode')->implode(', ');

        return $kode !== '' ? $kode : '-';
    }

    /** Total kursi dari semua meja yang dipilih. */
    public function kapasitasMeja(): int
    {
        return (int) $this->daftarMeja()->sum('kapasitas');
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
