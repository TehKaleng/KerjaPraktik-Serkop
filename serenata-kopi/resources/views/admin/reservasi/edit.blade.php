@extends('layouts.admin')
@section('title', 'Ubah Reservasi')

@section('content')

<div class="panel">
  <div class="panel-head">
    <h2>Ubah Reservasi #{{ $reservasi->id }}</h2>
    <span class="badge badge-active">Terkonfirmasi</span>
  </div>

  @if($errors->any())
    <div style="margin:18px 22px 0;padding:12px 16px;border-radius:8px;background:#FDECEA;color:#B42318;font-size:14px;">
      @foreach($errors->all() as $error)
        <div>{{ $error }}</div>
      @endforeach
    </div>
  @endif

  <form method="POST" action="{{ route('admin.reservasi.update', $reservasi) }}">
    @csrf
    @method('PUT')
    <input type="hidden" name="kembali" value="{{ old('kembali', $kembali) }}">

    <div class="form-grid">
      <div class="field">
        <label for="nama">Nama Pemesan</label>
        <input type="text" id="nama" name="nama" value="{{ old('nama', $reservasi->nama) }}" required maxlength="255">
      </div>
      <div class="field">
        <label for="whatsapp">Nomor WhatsApp</label>
        <input type="text" id="whatsapp" name="whatsapp" value="{{ old('whatsapp', $reservasi->whatsapp) }}" required placeholder="08xxxxxxxxxx">
      </div>
      <div class="field">
        <label for="tanggal">Tanggal</label>
        <input type="date" id="tanggal" name="tanggal" value="{{ old('tanggal', $reservasi->tanggal->format('Y-m-d')) }}" required>
      </div>
      <div class="field">
        <label for="jam">Jam</label>
        <input type="time" id="jam" name="jam" value="{{ old('jam', substr($reservasi->jam, 0, 5)) }}" required>
      </div>
      <div class="field">
        <label for="jumlah_orang">Jumlah Orang</label>
        <input type="number" id="jumlah_orang" name="jumlah_orang" min="1" max="200" value="{{ old('jumlah_orang', $reservasi->jumlah_orang) }}" required>
      </div>
      <div class="field span-2">
        <label>Meja <span style="font-weight:400;color:var(--text-gray);">(boleh lebih dari satu untuk rombongan)</span></label>
        @php
          $mejaTerpilih = collect(old('meja_ids', $reservasi->daftarMeja()->pluck('id')->all()))->map(fn ($id) => (int) $id)->all();
        @endphp
        <div class="ubah-meja">
          @foreach($meja->groupBy('lantai') as $lantai => $daftarMeja)
            <div class="ubah-meja-lantai">Lantai {{ $lantai }}</div>
            <div class="ubah-meja-grid">
              @foreach($daftarMeja as $m)
                <label class="ubah-meja-item">
                  <input type="checkbox" name="meja_ids[]" value="{{ $m->id }}" data-kapasitas="{{ $m->kapasitas }}" data-fleksibel="{{ $m->fleksibel ? 1 : 0 }}" @checked(in_array($m->id, $mejaTerpilih, true))>
                  <span><strong>{{ $m->kode }}</strong>@if($m->area)<br><small>{{ $m->area }}</small>@endif<br>{{ $m->fleksibel ? 'per kursi, maks '.$m->kapasitas : $m->kapasitas.' kursi' }}</span>
                </label>
              @endforeach
            </div>
          @endforeach
        </div>
        <div id="ubah-kursi" style="margin-top:8px;font-size:13px;font-weight:600;"></div>
      </div>
      <div class="field span-2">
        <label for="catatan">Catatan</label>
        <textarea id="catatan" name="catatan" rows="3" maxlength="500">{{ old('catatan', $reservasi->catatan) }}</textarea>
      </div>

      <div class="field span-2">
        <label>Pesanan Menu</label>
        @if($reservasi->items->count())
          <ul style="margin:0;padding-left:18px;font-size:14px;color:var(--text-gray);line-height:1.8;">
            @foreach($reservasi->items as $item)
              <li>{{ $item->menu->nama ?? 'Menu dihapus' }} x{{ $item->qty }}</li>
            @endforeach
          </ul>
          <div style="font-size:14px;margin-top:4px;"><strong>Total: Rp {{ number_format($reservasi->total_harga, 0, ',', '.') }}</strong></div>
        @else
          <div style="font-size:14px;color:var(--text-gray);">Tidak ada pesanan menu.</div>
        @endif
      </div>
    </div>

    <div style="padding:0 22px 4px;font-size:13px;color:var(--text-gray);">
      Saat tanggal, jam, atau meja diubah, sistem memeriksa ulang jam operasional, total kursi meja, dan jadwal reservasi terkonfirmasi lain. Setiap reservasi berlaku {{ intdiv(\App\Models\Meja::DURASI_SESI_MENIT, 60) }} jam.
    </div>

    <div class="form-foot">
      <a href="{{ old('kembali', $kembali) }}" class="btn btn-outline">Batal</a>
      <button type="submit" class="btn btn-orange">Simpan Perubahan</button>
    </div>
  </form>
</div>

<style>
  .ubah-meja-lantai{font-size:12.5px;font-weight:700;color:var(--text-gray);margin:10px 0 6px;}
  .ubah-meja-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(96px,1fr));gap:8px;}
  .ubah-meja-item{display:block;cursor:pointer;margin:0;}
  .ubah-meja-item input{position:absolute;opacity:0;pointer-events:none;}
  .ubah-meja-item span{
    display:block;padding:9px 6px;border:1px solid var(--border);border-radius:8px;text-align:center;
    font-size:12.5px;line-height:1.4;font-weight:400;
  }
  .ubah-meja-item input:checked + span{background:var(--orange);border-color:var(--orange);color:#fff;}
  .ubah-meja-item input:focus-visible + span{outline:2px solid var(--orange);outline-offset:2px;}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const kotak = document.querySelectorAll('input[name="meja_ids[]"]');
  const orang = document.getElementById('jumlah_orang');
  const info  = document.getElementById('ubah-kursi');

  function hitung() {
    let total = 0, jumlah = 0;
    const areas = [];
    const butuh = parseInt(orang.value, 10) || 0;
    kotak.forEach(k => {
      if (!k.checked) return;
      jumlah++;
      if (k.dataset.fleksibel === '1') areas.push(parseInt(k.dataset.kapasitas, 10));
      else total += parseInt(k.dataset.kapasitas, 10);
    });
    // Area tambahan otomatis mengisi sisa kursi yang dibutuhkan (urut lantai)
    areas.forEach(kap => { total += Math.max(0, Math.min(kap, butuh - total)); });
    const cukup = total >= butuh;
    info.textContent = jumlah + ' meja dipilih \u00b7 ' + total + ' kursi untuk ' + butuh + ' orang'
      + (cukup ? ' \u2713' : ' \u2013 kurang ' + (butuh - total) + ' kursi');
    info.style.color = cukup ? '#1E7B4A' : '#C0442B';
  }

  kotak.forEach(k => k.addEventListener('change', hitung));
  orang.addEventListener('input', hitung);
  hitung();
});
</script>

@endsection
