@extends('layouts.app')

@section('title', 'Stok Obat')
@section('page-title', 'Stok obat')

@section('breadcrumb')
    <a href="{{ route('apoteker.index') }}" class="hover:underline klinika-primary-text">Beranda</a>
    <span class="mx-1">/</span>
    <span>Stok obat</span>
@endsection

@section('content')
<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-bold" style="color:var(--klinika-text)">Stok obat</h2>
            <p class="text-sm klinika-muted mt-0.5">Persediaan per batch dan catatan mutasi keluar/masuk obat klinik.</p>
        </div>
        <a href="#form-penerimaan"
           class="px-4 py-2 rounded-lg klinika-primary text-white text-sm font-semibold hover:opacity-90 transition-opacity shrink-0 text-center">
            + Penerimaan stok
        </a>
    </div>

    {{-- Amber Alert Box --}}
    @if ($lowStockMedicines->isNotEmpty())
        <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-4 flex items-start gap-3 text-sm">
            <span class="text-amber-500 font-bold shrink-0 mt-0.5">&#9432;</span>
            <div>
                <span class="font-semibold text-amber-900">{{ $lowStockMedicines->count() }} item di bawah minimum</span>
                <span class="text-amber-800 ml-1">
                    {{ $lowStockMedicines->map(fn ($m) => "{$m->full_name}: {$m->stock} {$m->unit} (min {$m->min_stock})")->implode('. ') }}.
                </span>
            </div>
        </div>
    @endif

    {{-- Persediaan per batch Card --}}
    <div class="bg-white rounded-xl border klinika-border overflow-hidden">
        <div class="p-5 border-b klinika-border space-y-4">
            <h3 class="font-bold text-base" style="color:var(--klinika-text)">Persediaan per batch</h3>

            {{-- Search & Filters --}}
            <form method="GET" action="{{ route('apoteker.stok.index') }}" class="flex flex-col sm:flex-row gap-3">
                <div class="flex-1 relative">
                    <span class="absolute left-3.5 top-3 klinika-muted">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </span>
                    <input type="text" name="search" value="{{ $search }}" placeholder="Cari obat atau batch"
                        class="w-full border klinika-border rounded-lg pl-10 pr-3 py-2 text-sm focus:outline-none focus:border-teal-600" style="color:var(--klinika-text)">
                </div>
                <div class="flex gap-3">
                    <select name="stock_status" onchange="this.form.submit()" class="border klinika-border rounded-lg px-3 py-2 text-sm klinika-muted bg-white focus:outline-none focus:border-teal-600">
                        <option value="">Semua stok</option>
                        <option value="low" {{ $stockFilter === 'low' ? 'selected' : '' }}>Stok rendah</option>
                        <option value="ok" {{ $stockFilter === 'ok' ? 'selected' : '' }}>Stok cukup</option>
                    </select>
                    <button type="submit" class="px-4 py-2 rounded-lg klinika-primary text-white text-sm font-semibold">Cari</button>
                </div>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-gray-50/60 border-b klinika-border text-left">
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Obat</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Batch</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Kedaluwarsa</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Batch / total / min</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Status</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y klinika-border">
                    @forelse ($batches as $batch)
                        @php
                            $isLow = $batch->medicine->stock <= $batch->medicine->min_stock;
                        @endphp
                        <tr class="hover:bg-gray-50/50 transition-colors">
                            <td class="py-3.5 px-5 font-semibold" style="color:var(--klinika-text)">{{ $batch->medicine->full_name }}</td>
                            <td class="py-3.5 px-5 klinika-muted">{{ $batch->batch_number }}</td>
                            <td class="py-3.5 px-5 klinika-muted">{{ $batch->expiry_date ? $batch->expiry_date->translatedFormat('j M Y') : '—' }}</td>
                            <td class="py-3.5 px-5 klinika-muted">{{ $batch->quantity }} (total {{ $batch->medicine->stock }} / min {{ $batch->medicine->min_stock }} {{ $batch->medicine->unit }})</td>
                            <td class="py-3.5 px-5 font-medium {{ $isLow ? 'text-orange-600' : 'klinika-muted' }}">
                                {{ $isLow ? 'Stok rendah' : 'Stok cukup' }}
                            </td>
                            <td class="py-3.5 px-5">
                                <a href="{{ route('apoteker.stok.index', ['mutasi' => $batch->batch_number]) }}#mutasi-card" class="font-semibold klinika-primary-text hover:underline">
                                    Mutasi &rarr;
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 px-5 text-center text-xs klinika-muted">
                                Belum ada batch stok tercatat. Gunakan formulir penerimaan batch baru di bawah.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t klinika-border flex items-center justify-between text-xs klinika-muted">
            <span>Menampilkan {{ $batches->count() }} batch persediaan</span>
        </div>
    </div>

    {{-- Mutasi Card --}}
    @if ($selectedMedicine)
        <div id="mutasi-card" class="bg-white rounded-xl border klinika-border overflow-hidden">
            <div class="p-5 border-b klinika-border">
                <h3 class="font-bold text-base" style="color:var(--klinika-text)">Mutasi &bull; {{ $selectedMedicine->full_name }}</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-gray-50/60 border-b klinika-border text-left">
                            <th class="py-3 px-5 text-xs font-semibold klinika-muted">Waktu</th>
                            <th class="py-3 px-5 text-xs font-semibold klinika-muted">Sumber</th>
                            <th class="py-3 px-5 text-xs font-semibold klinika-muted">Batch</th>
                            <th class="py-3 px-5 text-xs font-semibold klinika-muted">Masuk</th>
                            <th class="py-3 px-5 text-xs font-semibold klinika-muted">Keluar</th>
                            <th class="py-3 px-5 text-xs font-semibold klinika-muted">Saldo</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y klinika-border">
                        @forelse ($movements as $mov)
                            <tr class="hover:bg-gray-50/50 transition-colors">
                                <td class="py-3.5 px-5 klinika-muted">{{ $mov->created_at?->format('d M • H.i') }}</td>
                                <td class="py-3.5 px-5 klinika-muted">{{ $mov->reference }}</td>
                                <td class="py-3.5 px-5 klinika-muted">{{ $mov->batch_number ?: '—' }}</td>
                                <td class="py-3.5 px-5 klinika-muted">{{ $mov->qty_in }}</td>
                                <td class="py-3.5 px-5 klinika-muted">{{ $mov->qty_out }}</td>
                                <td class="py-3.5 px-5 font-bold" style="color:var(--klinika-text)">{{ $mov->balance_after }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-6 px-5 text-center text-xs klinika-muted">Belum ada mutasi tercatat untuk obat ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- Penerimaan batch baru Card --}}
    <div id="form-penerimaan" class="bg-white rounded-xl border klinika-border p-6 space-y-4">
        <div>
            <h3 class="font-bold text-base" style="color:var(--klinika-text)">Penerimaan batch baru</h3>
            <p class="text-xs klinika-muted mt-0.5">Cocokkan obat, dokumen sumber, jumlah, batch, dan kedaluwarsa sebelum menyimpan.</p>
        </div>

        <form method="POST" action="{{ route('apoteker.stok.store') }}" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold klinika-muted mb-1.5">Obat *</label>
                    <select name="medicine_id" required class="w-full border klinika-border rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:border-teal-600" style="color:var(--klinika-text)">
                        @forelse ($medicines as $m)
                            <option value="{{ $m->id }}" {{ old('medicine_id') == $m->id ? 'selected' : '' }}>
                                {{ $m->full_name }} ({{ $m->unit }})
                            </option>
                        @empty
                            <option value="">Tambahkan obat di menu Data obat terlebih dahulu</option>
                        @endforelse
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold klinika-muted mb-1.5">Dokumen sumber *</label>
                    <input type="text" name="dokumen" value="{{ old('dokumen', 'PO-' . date('Ymd') . '-001') }}" required
                        class="w-full border klinika-border rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-teal-600" style="color:var(--klinika-text)">
                </div>
                <div>
                    <label class="block text-xs font-semibold klinika-muted mb-1.5">Jumlah *</label>
                    <input type="number" name="jumlah" min="1" value="{{ old('jumlah', 100) }}" required
                        class="w-full border klinika-border rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-teal-600" style="color:var(--klinika-text)">
                </div>
                <div>
                    <label class="block text-xs font-semibold klinika-muted mb-1.5">Batch *</label>
                    <input type="text" name="batch" value="{{ old('batch') }}" placeholder="Contoh: PCM-2612-A" required
                        class="w-full border klinika-border rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-teal-600" style="color:var(--klinika-text)">
                </div>
                <div>
                    <label class="block text-xs font-semibold klinika-muted mb-1.5">Tanggal kedaluwarsa</label>
                    <input type="date" name="kadaluwarsa" value="{{ old('kadaluwarsa') }}"
                        class="w-full border klinika-border rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-teal-600" style="color:var(--klinika-text)">
                </div>
            </div>

            <div class="flex items-center gap-3 pt-2">
                <button type="submit" {{ $medicines->isEmpty() ? 'disabled' : '' }}
                    class="px-5 py-2.5 rounded-lg klinika-primary text-white text-sm font-semibold hover:opacity-90 transition-opacity disabled:opacity-50">
                    Simpan penerimaan
                </button>
                <a href="{{ route('apoteker.stok.index') }}" class="px-5 py-2.5 rounded-lg border klinika-border bg-white text-sm font-semibold klinika-muted hover:bg-gray-50 transition-colors">
                    Batal
                </a>
            </div>
        </form>
    </div>

</div>
@endsection
