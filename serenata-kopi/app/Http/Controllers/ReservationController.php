<?php

namespace App\Http\Controllers;

use App\Models\ContactInfo;
use App\Models\Meja;
use App\Models\Menu;
use App\Models\Reservation;
use App\Notifications\ReservasiBerhasil;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class ReservationController extends Controller
{
    /**
     * Saklar pembayaran QRIS lewat website.
     *   false = semua reservasi dibayar di kasir. QRIS dari mesin EDC dibuat kasir
     *           saat pelanggan datang (karena QRIS EDC bersifat dinamis, bukan gambar tetap).
     *   true  = opsi QRIS di website aktif lagi. Ubah ke true HANYA kalau cafe sudah punya
     *           QRIS statis dan fotonya sudah diupload di /admin/kontak.
     */
    private const QRIS_AKTIF = false;

    /**
     * Reservasi terakhir yang diterima: sekian menit sebelum kafe tutup.
     * Contoh: tutup 23.00 dan batas 60 menit -> jam reservasi paling malam 22.00.
     */
    private const MENIT_SEBELUM_TUTUP = 60;

    public function create()
    {
        // Kelompok menu diurutkan: kopi, non-kopi, kudapan, makanan, tambahan (di dalam kelompok: abjad)
        $urutan = ['kopi', 'non-kopi', 'kudapan', 'makanan', 'tambahan'];
        $menusByKategori = Menu::orderBy('nama')->get()->groupBy('kategori')
            ->sortBy(fn ($items, $kategori) => ($i = array_search($kategori, $urutan)) === false ? 99 : $i);

        $qrisAktif = self::QRIS_AKTIF;

        // Dipakai JavaScript di form untuk membatasi pilihan jam sesuai hari yang dipilih
        $kontak = ContactInfo::current();
        $jamOperasional = [
            'weekday' => $this->rentangReservasi($kontak->jam_buka, $kontak->jam_tutup),
            'weekend' => $this->rentangReservasi($kontak->jam_buka_weekend, $kontak->jam_tutup_weekend),
        ];

        // Data semua meja (untuk ringkasan meja terpilih lintas lantai) dan lama satu sesi
        $semuaMeja = Meja::orderBy('lantai')->orderBy('nomor_meja')
            ->get(['id', 'kode', 'lantai', 'kapasitas', 'area', 'fleksibel'])
            ->keyBy('id');
        $durasiMenit = Meja::DURASI_SESI_MENIT;

        return view('reservasi', compact('menusByKategori', 'qrisAktif', 'jamOperasional', 'semuaMeja', 'durasiMenit'));
    }

    /**
     * Tombol "Masuk" / "Daftar" di halaman reservasi: simpan tujuan semula, supaya setelah
     * login atau daftar pelanggan kembali ke form reservasi (bukan ke dashboard).
     */
    public function masuk()
    {
        session()->put('url.intended', route('reservasi.form'));

        return redirect()->route('login');
    }

    public function daftar()
    {
        session()->put('url.intended', route('reservasi.form'));

        return redirect()->route('register');
    }

    /**
     * Endpoint AJAX: cek meja mana yang kosong di lantai + tanggal + jam tertentu.
     */
    public function mejaTersedia(Request $request)
    {
        $request->validate([
            'tanggal' => 'required|date',
            'jam'     => 'required',
            'lantai'  => 'required|in:1,2,3',
        ]);

        $tanggal = $request->tanggal;
        $jam     = $request->jam;

        // Status setiap meja di semua lantai pada jam tersebut, lengkap dengan alasan bila tidak bisa dipesan.
        // Nama pemesan lain tidak pernah dikirim, hanya jam pemakaiannya.
        $semua = Meja::orderBy('lantai')->orderBy('nomor_meja')->get()->map(function ($m) use ($tanggal, $jam) {
            $data = [
                'id'         => $m->id,
                'lantai'     => (int) $m->lantai,
                'kode'       => $m->kode,
                'nomor_meja' => $m->nomor_meja,
                'kapasitas'  => $m->kapasitas,
                'area'       => $m->area,
                'fleksibel'  => (bool) $m->fleksibel,
                'sisa'       => null,
                'tersedia'   => true,
                'alasan'     => null,
            ];

            if ($m->fleksibel) {
                $data['sisa']     = $m->sisaKursi($tanggal, $jam);
                $data['tersedia'] = $data['sisa'] > 0;
                $data['alasan']   = $data['tersedia'] ? null : 'Penuh di jam ini';

                return $data;
            }

            $lain = $m->reservasiBentrok($tanggal, $jam, ['confirmed'])->first();
            if ($lain) {
                $data['tersedia'] = false;
                $data['alasan']   = 'Sudah dipesan ' . str_replace(':', '.', substr($lain->jam, 0, 5))
                    . '–' . str_replace(':', '.', $lain->jamSelesai());
            }

            return $data;
        });

        // Total kursi kosong di semua lantai, supaya pelanggan tahu kalau jumlah orangnya tidak memadai
        $kursiKosong = $semua->where('tersedia', true)->sum(fn ($m) => $m['fleksibel'] ? $m['sisa'] : $m['kapasitas']);

        return response()->json([
            'meja'         => $semua->where('lantai', (int) $request->lantai)->values(),
            'kursi_kosong' => $kursiKosong,
            // Sisa kursi semua area tambahan (dipakai form untuk menghitung pilihan lintas lantai)
            'sisa_area'    => $semua->where('fleksibel', true)->mapWithKeys(fn ($m) => [$m['id'] => $m['sisa']]),
            'per_lantai'   => $semua->where('tersedia', true)->groupBy('lantai')
                ->map(fn ($g) => $g->sum(fn ($m) => $m['fleksibel'] ? $m['sisa'] : $m['kapasitas'])),
        ]);
    }

    public function store(Request $request)
    {
        // Kolom jebakan untuk bot: manusia tidak melihatnya, bot biasanya mengisinya.
        // Kalau terisi, permintaan dibuang diam-diam (tanpa memberi tahu bot).
        if ($request->filled('referensi_internal')) {
            return redirect()->route('home');
        }

        // Nomor WhatsApp dirapikan dulu (spasi, strip, +62 -> 08...) sebelum diperiksa
        $request->merge(['whatsapp' => $this->normalisasiWhatsapp($request->input('whatsapp'))]);

        $validated = $request->validate([
            'nama'         => 'required|string|max:255',
            'whatsapp'     => ['required', 'string', 'regex:/^08\d{8,12}$/'],
            'tanggal'      => 'required|date|after_or_equal:today',
            'jam'          => 'required|date_format:H:i',
            'jumlah_orang' => 'required|integer|min:1|max:200',
            'meja_ids'     => 'required|array|min:1|max:40',
            'meja_ids.*'   => 'integer|distinct|exists:meja,id',
            'catatan'      => 'nullable|string',
            'metode_bayar' => 'nullable|in:qris,cash',
            'menu_id'      => 'required|array|min:1',
            'menu_id.*'    => 'exists:menus,id',
            'qty'          => 'required|array',
            'qty.*'        => 'integer|min:1',
        ], [
            'whatsapp.regex'  => 'Nomor WhatsApp tidak valid. Gunakan nomor HP Indonesia, contoh: 08123456789.',
            'jam.date_format' => 'Format jam tidak valid. Pilih jam lewat kolom jam, contoh 19:00.',
            'meja_ids.required' => 'Pilih minimal satu meja.',
            'meja_ids.max'      => 'Maksimal 40 meja dalam satu reservasi. Untuk acara yang lebih besar, hubungi kami lewat WhatsApp.',
            'jumlah_orang.max'  => 'Maksimal 200 orang dalam satu reservasi. Untuk acara yang lebih besar, hubungi kami lewat WhatsApp.',
        ]);

        // Jam reservasi harus di dalam jam operasional hari itu (weekday / weekend beda jam tutup)
        $pesanJam = $this->cekJamReservasi($validated['tanggal'], $validated['jam']);
        if ($pesanJam !== null) {
            return back()->withErrors(['jam' => $pesanJam])->withInput();
        }

        // Batas reservasi yang masih menunggu konfirmasi kafe. Tamu dihitung per nomor WhatsApp,
        // pemesan yang login dihitung per akun dan diberi batas lebih longgar.
        $maksimal = auth()->check() ? 5 : 2;
        $menunggu = Reservation::where('status', 'pending')
            ->whereDate('tanggal', '>=', today())
            ->when(
                auth()->check(),
                fn ($q) => $q->where('user_id', auth()->id()),
                fn ($q) => $q->where('whatsapp', $validated['whatsapp'])
            )
            ->count();

        if ($menunggu >= $maksimal) {
            $subjek = auth()->check() ? 'Akunmu' : 'Nomor ini';

            return back()
                ->withErrors(['whatsapp' => "{$subjek} masih punya {$menunggu} reservasi yang belum dikonfirmasi kafe. Tunggu konfirmasi dulu, atau hubungi kami lewat WhatsApp."])
                ->withInput();
        }

        // Selama QRIS website nonaktif, semua reservasi otomatis "bayar di kasir" (disimpan sebagai 'cash').
        $metodeBayar = (self::QRIS_AKTIF && ($validated['metode_bayar'] ?? null) === 'qris') ? 'qris' : 'cash';

        // Semua meja yang dipilih (bisa beberapa, boleh beda lantai)
        $mejas = Meja::whereIn('id', $validated['meja_ids'])->orderBy('lantai')->orderBy('nomor_meja')->get();

        // Total kursi harus cukup, tidak boleh ada meja yang berlebih, dan area fleksibel
        // (Lantai 3) otomatis mendapat sisa kursi yang masih dibutuhkan
        $pembagian = Meja::hitungKursi(
            $mejas,
            (int) $validated['jumlah_orang'],
            fn ($area) => $area->sisaKursi($validated['tanggal'], $validated['jam'])
        );
        if ($pembagian['pesan'] !== null) {
            return back()->withErrors(['meja_ids' => $pembagian['pesan']])->withInput();
        }

        // Meja yang sudah terkunci reservasi terkonfirmasi lain di jam tersebut tidak bisa dipilih
        $bentrok = Meja::cariBentrok($mejas, $validated['tanggal'], $validated['jam'], null, $pembagian['kursi']);
        if ($bentrok) {
            return back()
                ->withErrors(['meja_ids' => $bentrok['pesan'] . '. Silakan pilih meja lain atau ubah jam.'])
                ->withInput();
        }

        $total = 0;
        $itemsData = [];
        foreach ($validated['menu_id'] as $i => $menuId) {
            $menu = Menu::findOrFail($menuId);
            $qty = (int) $validated['qty'][$i];
            $total += $menu->harga * $qty;
            $itemsData[] = [
                'menu_id'        => $menu->id,
                'qty'            => $qty,
                'harga_saat_itu' => $menu->harga,
            ];
        }

        $reservation = DB::transaction(function () use ($validated, $total, $itemsData, $metodeBayar, $mejas, $pembagian) {
            $reservation = Reservation::create([
                'user_id'      => auth()->id(),
                'meja_id'      => $mejas->first()->id, // meja pertama (kolom lama)
                'nama'         => $validated['nama'],
                'whatsapp'     => $validated['whatsapp'],
                'tanggal'      => $validated['tanggal'],
                'jam'          => $validated['jam'],
                'jumlah_orang' => $validated['jumlah_orang'],
                'catatan'      => $validated['catatan'] ?? null,
                'status'       => 'pending',
                'metode_bayar' => $metodeBayar,
                'status_bayar' => $metodeBayar === 'qris' ? 'menunggu_konfirmasi' : 'belum_bayar',
                'total_harga'  => $total,
            ]);

            $reservation->mejas()->sync(
                collect($pembagian['kursi'])->map(fn ($n) => ['jumlah_kursi' => $n])->all()
            );

            foreach ($itemsData as $item) {
                $reservation->items()->create($item);
            }

            return $reservation;
        });

        // Notifikasi di dashboard hanya ada untuk pemesan yang login. Pemesan tanpa akun
        // mendapat konfirmasi lewat WhatsApp.
        auth()->user()?->notify(new ReservasiBerhasil($reservation));

        if ($metodeBayar === 'qris') {
            // Halaman konfirmasi dijaga tautan bertanda yang berlaku 3 jam
            return redirect()->to(URL::temporarySignedRoute(
                'reservasi.konfirmasi',
                now()->addHours(3),
                ['reservation' => $reservation->id]
            ));
        }

        return $this->redirectWhatsapp($reservation);
    }

    // Akses ke konfirmasi() dan selesai() dijaga middleware "signed" (tautan bertanda) di routes/web.php,
    // bukan lewat akun, supaya pemesan tanpa login tetap bisa memakainya dan orang lain tidak bisa menebak.
    public function konfirmasi(Reservation $reservation)
    {
        $kontak = ContactInfo::current();

        return view('reservasi-konfirmasi', compact('reservation', 'kontak'));
    }

    public function selesai(Reservation $reservation)
    {
        return $this->redirectWhatsapp($reservation);
    }

    private function redirectWhatsapp(Reservation $reservation)
    {
        $kontak = ContactInfo::current();
        $nomorCafe = preg_replace('/[^0-9]/', '', $kontak->whatsapp);

        $daftarMenu = $reservation->items->map(function ($item) {
            return "- {$item->menu->nama} x{$item->qty} (Rp " . number_format($item->subtotal(), 0, ',', '.') . ")";
        })->implode("\n");

        $labelBayar = $reservation->metode_bayar === 'qris' ? 'QRIS' : 'Bayar di kasir saat datang';

        $reservation->load('mejas', 'meja');

        $pesan = "Halo Serenata Kopi & Space, saya mau konfirmasi reservasi:\n"
            . "Nama: {$reservation->nama}\n"
            . "Meja: " . $reservation->kodeMeja() . " (total {$reservation->kapasitasMeja()} kursi)\n"
            . "Tanggal: {$reservation->tanggal->format('d M Y')}\n"
            . "Jam: " . substr($reservation->jam, 0, 5) . ' - ' . $reservation->jamSelesai() . "\n"
            . "Jumlah orang: {$reservation->jumlah_orang}\n"
            . "Pesanan:\n{$daftarMenu}\n"
            . "Total: Rp " . number_format($reservation->total_harga, 0, ',', '.') . "\n"
            . "Pembayaran: " . $labelBayar . "\n"
            . ($reservation->catatan ? "Catatan: {$reservation->catatan}\n" : '');

        $waUrl = "https://wa.me/{$nomorCafe}?text=" . urlencode($pesan);

        return redirect($waUrl);
    }

    /**
     * Rentang jam yang boleh dipilih untuk reservasi: dari jam buka sampai
     * (jam tutup - MENIT_SEBELUM_TUTUP).
     *
     * @return array{min: string, max: string, buka: string, tutup: string}
     */
    private function rentangReservasi(string $buka, string $tutup): array
    {
        $buka  = substr($buka, 0, 5);
        $tutup = substr($tutup, 0, 5);
        $max   = Carbon::createFromFormat('H:i', $tutup)->subMinutes(self::MENIT_SEBELUM_TUTUP)->format('H:i');

        return ['min' => $buka, 'max' => $max, 'buka' => $buka, 'tutup' => $tutup];
    }

    /**
     * Mengecek jam reservasi terhadap jam operasional hari tersebut.
     * Mengembalikan pesan error, atau null kalau jamnya boleh.
     */
    private function cekJamReservasi(string $tanggal, string $jam): ?string
    {
        $kontak  = ContactInfo::current();
        $jamHari = $kontak->jamPada($tanggal);
        $rentang = $this->rentangReservasi($jamHari['buka'], $jamHari['tutup']);
        $hari    = ContactInfo::adalahWeekend($tanggal) ? 'Sabtu - Minggu' : 'Senin - Jumat';

        if ($jam < $rentang['min'] || $jam > $rentang['max']) {
            return "Jam reservasi untuk {$hari} antara "
                . ContactInfo::formatJam($rentang['min']) . ' dan ' . ContactInfo::formatJam($rentang['max'])
                . ' (kafe buka ' . ContactInfo::formatJam($rentang['buka'])
                . ' - ' . ContactInfo::formatJam($rentang['tutup']) . ').';
        }

        // Reservasi untuk hari ini tidak boleh memilih jam yang sudah lewat
        if (Carbon::parse($tanggal)->isToday() && $jam <= now()->format('H:i')) {
            return 'Jam yang dipilih sudah lewat. Pilih jam yang lebih malam.';
        }

        return null;
    }

    /** Menyeragamkan nomor WhatsApp: hanya angka, dan awalan 62 diubah jadi 0 (62812... -> 0812...). */
    private function normalisasiWhatsapp(?string $nomor): string
    {
        $digit = preg_replace('/\D+/', '', (string) $nomor);

        if (str_starts_with($digit, '62')) {
            $digit = '0' . substr($digit, 2);
        }

        return $digit;
    }
}