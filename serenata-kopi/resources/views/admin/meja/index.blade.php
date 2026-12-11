@extends('layouts.admin')
@section('title', 'Kelola Meja')

@section('content')

<div class="panel" style="margin-bottom:24px;">
  <div class="panel-head"><h2>Tambah Meja Baru</h2></div>
  <form method="POST" action="{{ route('admin.meja.store') }}">
    @csrf
    <div class="form-grid">
      <div class="field">
        <label>Lantai</label>
        <select name="lantai" required>
          <option value="1">Lantai 1</option>
          <option value="2">Lantai 2</option>
          <option value="3">Lantai 3</option>
        </select>
      </div>
      <div class="field">
        <label>Nomor Meja</label>
        <input type="text" name="nomor_meja" placeholder="Contoh: 07" required>
      </div>
      <div class="field">
        <label>Kapasitas (orang)</label>
        <input type="number" name="kapasitas" min="1" max="200" value="4" required>
      </div>
      <div class="field">
        <label>Area / Jenis <span style="font-weight:400;color:var(--text-gray);">(opsional)</span></label>
        <input type="text" name="area" list="daftar-area" maxlength="40" placeholder="Contoh: Sofa, Non-Smoking, Smoking Room">
      </div>
      <div class="field span-2">
        <label style="display:flex;gap:8px;align-items:flex-start;font-weight:400;cursor:pointer;">
          <input type="checkbox" name="fleksibel" value="1" style="width:auto;margin-top:3px;">
          <span><strong>Area bebas (dipesan per kursi)</strong><br>
          <span style="color:var(--text-gray);font-size:13px;">Centang untuk ruangan besar seperti Lantai 3: pelanggan memesan sejumlah kursi, dan beberapa rombongan bisa berbagi area selama kursinya cukup.</span></span>
        </label>
      </div>
    </div>
    <div class="form-foot">
      <button type="submit" class="btn btn-orange">Tambah Meja</button>
    </div>
  </form>
</div>

@foreach([1, 2, 3] as $lantai)
  <div class="panel" style="margin-bottom:24px;">
    <div class="panel-head"><h2>Lantai {{ $lantai }}</h2></div>
    <table>
      <thead>
        <tr><th>Kode</th><th>Nomor</th><th>Kapasitas &amp; Area</th><th>Aksi</th></tr>
      </thead>
      <tbody>
        @forelse(($mejaByLantai[$lantai] ?? []) as $meja)
          <tr>
            <td>{{ $meja->kode }}</td>
            <td>{{ $meja->nomor_meja }}</td>
            <td>
              <form method="POST" action="{{ route('admin.meja.update', $meja) }}" style="display:flex;gap:8px;align-items:center;">
                @csrf
                @method('PUT')
                <input type="number" name="kapasitas" value="{{ $meja->kapasitas }}" min="1" max="200" title="Kapasitas (orang)" style="width:70px;padding:6px 10px;border-radius:6px;border:1px solid var(--border);">
                <input type="text" name="area" value="{{ $meja->area }}" list="daftar-area" maxlength="40" placeholder="Area (opsional)" title="Area / jenis tempat duduk" style="width:150px;padding:6px 10px;border-radius:6px;border:1px solid var(--border);">
                <label title="Area bebas: dipesan per kursi" style="display:flex;gap:4px;align-items:center;font-size:12.5px;white-space:nowrap;cursor:pointer;">
                  <input type="checkbox" name="fleksibel" value="1" @checked($meja->fleksibel) style="width:auto;"> Per kursi
                </label>
                <button type="submit" class="btn btn-outline btn-sm">Simpan</button>
              </form>
            </td>
            <td>
              <form method="POST" action="{{ route('admin.meja.destroy', $meja) }}" onsubmit="return confirm('Yakin hapus meja {{ $meja->kode }}?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger-ghost btn-sm">Hapus</button>
              </form>
            </td>
          </tr>
        @empty
          <tr><td colspan="4" style="text-align:center;color:var(--text-gray);">Belum ada meja di lantai ini.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
@endforeach

{{-- Saran isian area yang sudah pernah dipakai --}}
<datalist id="daftar-area">
  @foreach($daftarArea->merge(['Sofa', 'Non-Smoking', 'Smoking Room'])->unique() as $area)
    <option value="{{ $area }}">
  @endforeach
</datalist>

@endsection
