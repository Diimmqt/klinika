@extends('layouts.app')

@section('title', 'Data Obat')
@section('page-title', 'Data obat')

@section('breadcrumb')
    <a href="{{ route('apoteker.index') }}" class="hover:underline klinika-primary-text">Beranda</a>
    <span class="mx-1">/</span>
    <span>Data obat</span>
@endsection

@section('content')
<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-bold" style="color:var(--klinika-text)">Data obat</h2>
            <p class="text-sm klinika-muted mt-0.5">Katalog obat, satuan, batas stok, dan tarif penjualan.</p>
        </div>
        <a href="#form-obat"
           class="px-4 py-2 rounded-lg klinika-primary text-white text-sm font-semibold hover:opacity-90 transition-opacity shrink-0 text-center">
            + Tambah obat
        </a>
    </div>

    {{-- Katalog Obat Card --}}
    <div class="bg-white rounded-xl border klinika-border overflow-hidden">
        <div class="p-5 border-b klinika-border space-y-4">
            <h3 class="font-bold text-base" style="color:var(--klinika-text)">Katalog obat</h3>

            {{-- Search & Filters --}}
            <form method="GET" action="{{ route('apoteker.obat.index') }}" class="flex flex-col sm:flex-row gap-3">
                <div class="flex-1 relative">
                    <span class="absolute left-3.5 top-3 klinika-muted">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </span>
                    <input type="text" name="search" value="{{ $search }}" placeholder="Cari kode, nama obat, atau KFA"
                        class="w-full border klinika-border rounded-lg pl-10 pr-3 py-2 text-sm focus:outline-none focus:border-teal-600" style="color:var(--klinika-text)">
                </div>
                <div class="flex gap-3">
                    <select name="status" onchange="this.form.submit()" class="border klinika-border rounded-lg px-3 py-2 text-sm klinika-muted bg-white focus:outline-none focus:border-teal-600">
                        <option value="active" {{ $statusFilter === 'active' ? 'selected' : '' }}>Aktif</option>
                        <option value="inactive" {{ $statusFilter === 'inactive' ? 'selected' : '' }}>Nonaktif</option>
                        <option value="all" {{ $statusFilter === 'all' ? 'selected' : '' }}>Semua</option>
                    </select>
                    <select name="unit" onchange="this.form.submit()" class="border klinika-border rounded-lg px-3 py-2 text-sm klinika-muted bg-white focus:outline-none focus:border-teal-600">
                        <option value="">Semua bentuk</option>
                        @foreach ($units as $u)
                            <option value="{{ $u }}" {{ $unitFilter === $u ? 'selected' : '' }}>{{ $u }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="px-4 py-2 rounded-lg klinika-primary text-white text-sm font-semibold">Cari</button>
                </div>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-gray-50/60 border-b klinika-border text-left">
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Kode / nama</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Bentuk / satuan</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Kekuatan</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Stok / min</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Harga jual</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Status</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y klinika-border">
                    @forelse ($obat as $med)
                        <tr class="hover:bg-gray-50/50 transition-colors">
                            <td class="py-3.5 px-5 font-bold" style="color:var(--klinika-text)">{{ $med->code }} &bull; {{ $med->name }}</td>
                            <td class="py-3.5 px-5 klinika-muted">{{ $med->unit }}</td>
                            <td class="py-3.5 px-5 klinika-muted">{{ $med->strength ?: '—' }}</td>
                            <td class="py-3.5 px-5 klinika-muted">{{ $med->stock }} / {{ $med->min_stock }}</td>
                            <td class="py-3.5 px-5 klinika-muted">Rp{{ number_format($med->price, 0, ',', '.') }}</td>
                            <td class="py-3.5 px-5 klinika-muted">{{ $med->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                            <td class="py-3.5 px-5">
                                <a href="{{ route('apoteker.obat.index', ['edit' => $med->code]) }}#form-obat" class="font-semibold klinika-primary-text hover:underline">
                                    Edit &rarr;
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 px-5 text-center text-xs klinika-muted">
                                Belum ada data obat di katalog klinik ini. Gunakan formulir di bawah untuk menambahkan obat.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t klinika-border flex items-center justify-between text-xs klinika-muted">
            <span>Menampilkan {{ $obat->count() }} item obat</span>
        </div>
    </div>

    {{-- Form Tambah / Edit Obat Card --}}
    <div id="form-obat" class="bg-white rounded-xl border klinika-border p-6 space-y-4">
        <div>
            <h3 class="font-bold text-base" style="color:var(--klinika-text)">
                {{ $editMedicine ? 'Edit obat • ' . $editMedicine->code : 'Tambah obat baru' }}
            </h3>
            <p class="text-xs klinika-muted mt-0.5">Perubahan harga tidak menimpa invoice yang sudah dibayar.</p>
        </div>

        <form method="POST" action="{{ route('apoteker.obat.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="medicine_id" value="{{ $editMedicine?->id }}">

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold klinika-muted mb-1.5">Nama generik *</label>
                    <input type="text" name="nama" value="{{ old('nama', $editMedicine?->name ?? '') }}" required placeholder="Contoh: Paracetamol"
                        class="w-full border klinika-border rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-teal-600" style="color:var(--klinika-text)">
                </div>
                <div>
                    <label class="block text-xs font-semibold klinika-muted mb-1.5">Kekuatan</label>
                    <input type="text" name="kekuatan" value="{{ old('kekuatan', $editMedicine?->strength ?? '') }}" placeholder="Contoh: 500 mg"
                        class="w-full border klinika-border rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-teal-600" style="color:var(--klinika-text)">
                </div>
                <div>
                    <label class="block text-xs font-semibold klinika-muted mb-1.5">Bentuk / satuan *</label>
                    <select name="bentuk" class="w-full border klinika-border rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:border-teal-600" style="color:var(--klinika-text)">
                        @foreach (['Tablet', 'Kapsul', 'Sachet', 'Botol', 'Tube', 'Ampul'] as $unitOpt)
                            <option value="{{ $unitOpt }}" {{ old('bentuk', $editMedicine?->unit ?? 'Tablet') === $unitOpt ? 'selected' : '' }}>{{ $unitOpt }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold klinika-muted mb-1.5">Harga jual (Rp) *</label>
                    <input type="number" name="harga" min="0" value="{{ old('harga', $editMedicine?->price ?? 0) }}" required
                        class="w-full border klinika-border rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-teal-600" style="color:var(--klinika-text)">
                </div>
                <div>
                    <label class="block text-xs font-semibold klinika-muted mb-1.5">Stok minimum *</label>
                    <input type="number" name="min" min="0" value="{{ old('min', $editMedicine?->min_stock ?? 10) }}" required
                        class="w-full border klinika-border rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-teal-600" style="color:var(--klinika-text)">
                </div>
                <div>
                    <label class="block text-xs font-semibold klinika-muted mb-1.5">Kode KFA (opsional)</label>
                    <input type="text" name="kfa_code" value="{{ old('kfa_code', $editMedicine?->kfa_code ?? '') }}" placeholder="Contoh: 93000095"
                        class="w-full border klinika-border rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-teal-600" style="color:var(--klinika-text)">
                </div>
                <div>
                    <label class="block text-xs font-semibold klinika-muted mb-1.5">Status katalog *</label>
                    <select name="status" class="w-full border klinika-border rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:border-teal-600" style="color:var(--klinika-text)">
                        <option value="Aktif" {{ old('status', ($editMedicine?->is_active ?? true) ? 'Aktif' : 'Nonaktif') === 'Aktif' ? 'selected' : '' }}>Aktif</option>
                        <option value="Nonaktif" {{ old('status', ($editMedicine?->is_active ?? true) ? 'Aktif' : 'Nonaktif') === 'Nonaktif' ? 'selected' : '' }}>Nonaktif</option>
                    </select>
                </div>
            </div>

            <div class="flex items-center gap-3 pt-2">
                <button type="submit" class="px-5 py-2.5 rounded-lg klinika-primary text-white text-sm font-semibold hover:opacity-90 transition-opacity">
                    Simpan obat
                </button>
                @if ($editMedicine)
                    <a href="{{ route('apoteker.obat.index') }}" class="px-5 py-2.5 rounded-lg border klinika-border bg-white text-sm font-semibold klinika-muted hover:bg-gray-50 transition-colors">
                        Batal edit
                    </a>
                @endif
            </div>
        </form>
    </div>

</div>
@endsection
