@extends('layouts.app')

@section('title', 'Pelayanan Farmasi')
@section('page-title', 'Pelayanan farmasi')

@section('breadcrumb')
    <span>Beranda</span>
    <span class="mx-1">/</span>
    <span>Pelayanan farmasi</span>
@endsection

@section('content')
<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-bold" style="color:var(--klinika-text)">Pelayanan farmasi</h2>
            <p class="text-sm klinika-muted mt-0.5">Resep final yang masuk dan kesiapan persediaan obat.</p>
        </div>
        <a href="{{ route('apoteker.resep.index') }}"
           class="px-4 py-2 rounded-lg klinika-primary text-white text-sm font-semibold hover:opacity-90 transition-opacity shrink-0 text-center">
            Buka daftar resep
        </a>
    </div>

    {{-- Stats Cards (4) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border klinika-border p-5">
            <p class="text-xs klinika-muted font-medium">Menunggu verifikasi</p>
            <p class="text-3xl font-bold mt-1" style="color:var(--klinika-text)">{{ $stats['menunggu'] }}</p>
            <p class="text-xs klinika-muted mt-1">Resep dari RME final</p>
        </div>
        <div class="bg-white rounded-xl border klinika-border p-5">
            <p class="text-xs klinika-muted font-medium">Sedang diracik / siap</p>
            <p class="text-3xl font-bold mt-1" style="color:var(--klinika-text)">{{ $stats['diracik'] }}</p>
            <p class="text-xs klinika-muted mt-1">Dalam proses apoteker</p>
        </div>
        <div class="bg-white rounded-xl border klinika-border p-5">
            <p class="text-xs klinika-muted font-medium">Diserahkan hari ini</p>
            <p class="text-3xl font-bold mt-1" style="color:var(--klinika-text)">{{ $stats['diserahkan_hari_ini'] }}</p>
            <p class="text-xs klinika-muted mt-1">Stok telah dikurangi</p>
        </div>
        <div class="bg-white rounded-xl border klinika-border p-5">
            <p class="text-xs klinika-muted font-medium">Stok di bawah minimum</p>
            <p class="text-3xl font-bold mt-1" style="color:var(--klinika-text)">{{ $stats['stok_rendah'] }}</p>
            <p class="text-xs klinika-muted mt-1">Perlu pengadaan</p>
        </div>
    </div>

    {{-- Amber Alert Box --}}
    @if ($lowStockMedicines->isNotEmpty())
        <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-4 flex items-start gap-3 text-sm">
            <span class="text-amber-500 font-bold shrink-0 mt-0.5">&#9432;</span>
            <div>
                <span class="font-semibold text-amber-900">Persediaan perlu ditinjau</span>
                <span class="text-amber-800 ml-1">
                    {{ $lowStockMedicines->map(fn ($m) => "{$m->full_name}: {$m->stock} dari minimum {$m->min_stock}")->implode('. ') }}.
                </span>
            </div>
        </div>
    @else
        <div class="rounded-xl border border-teal-200 bg-teal-50/70 p-4 flex items-start gap-3 text-sm">
            <span class="text-teal-600 font-bold shrink-0 mt-0.5">&#9432;</span>
            <div>
                <span class="font-semibold" style="color:var(--klinika-teal)">Persediaan terkendali</span>
                <span class="klinika-muted ml-1">
                    {{ $inventoryStats['active_medicines'] > 0 ? 'Seluruh obat aktif berada di atas stok minimum.' : 'Belum ada data obat di katalog. Tambahkan melalui menu Data obat.' }}
                </span>
            </div>
        </div>
    @endif

    {{-- Resep Terbaru Table Card --}}
    <div class="bg-white rounded-xl border klinika-border overflow-hidden">
        <div class="p-5 border-b klinika-border">
            <h3 class="font-bold text-base" style="color:var(--klinika-text)">Resep terbaru</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-gray-50/60 border-b klinika-border text-left">
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Resep</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Pasien / RM</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Kunjungan</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Status resep</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y klinika-border">
                    @forelse ($resep as $row)
                        @php
                            $actionLabel = match ($row['status']) {
                                'Menunggu verifikasi' => 'Verifikasi resep →',
                                'Diracik' => 'Lanjutkan →',
                                'Siap diserahkan' => 'Serahkan →',
                                default => 'Lihat detail →',
                            };
                        @endphp
                        <tr class="hover:bg-gray-50/50 transition-colors">
                            <td class="py-3.5 px-5">
                                <div class="font-semibold" style="color:var(--klinika-text)">{{ $row['id'] }}</div>
                                <div class="text-xs klinika-muted">{{ $row['tanggal'] }} &bull; {{ $row['masuk'] }}</div>
                            </td>
                            <td class="py-3.5 px-5">
                                <div class="font-medium" style="color:var(--klinika-text)">{{ $row['pasien'] }}</div>
                                <div class="text-xs klinika-muted">{{ $row['rm'] }}</div>
                            </td>
                            <td class="py-3.5 px-5 klinika-muted">{{ $row['kunjungan'] }}</td>
                            <td class="py-3.5 px-5 klinika-muted">{{ $row['status'] }}</td>
                            <td class="py-3.5 px-5">
                                <a href="{{ route('apoteker.resep.show', $row['id']) }}" class="font-semibold klinika-primary-text hover:underline">
                                    {{ $actionLabel }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-8 px-5 text-center text-xs klinika-muted">
                                Belum ada resep final dari dokter di klinik ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t klinika-border flex flex-col sm:flex-row items-center justify-between gap-2 text-xs klinika-muted">
            <span>Menampilkan {{ count($resep) }} resep terbaru</span>
            <a href="{{ route('apoteker.resep.index') }}" class="font-semibold klinika-primary-text hover:underline">Lihat semua resep &rarr;</a>
        </div>
    </div>

    {{-- Bottom 2-col cards --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div class="bg-white rounded-xl border klinika-border p-5">
            <h3 class="font-bold text-base" style="color:var(--klinika-text)">Kontrol persediaan</h3>
            <p class="text-xs klinika-muted mt-2">{{ $inventoryStats['active_medicines'] }} item obat aktif &bull; {{ $inventoryStats['total_batches'] }} batch tersimpan</p>
            <p class="text-xs klinika-muted mt-1">Batch mendekati kedaluwarsa (&le; 90 hari): {{ $inventoryStats['expiring_batches'] }}</p>
            <a href="{{ route('apoteker.stok.index') }}" class="inline-block mt-3 text-sm font-semibold klinika-primary-text hover:underline">
                Buka stok &amp; mutasi &rarr;
            </a>
        </div>
        <div class="bg-white rounded-xl border klinika-border p-5">
            <h3 class="font-bold text-base" style="color:var(--klinika-text)">Aturan penyerahan</h3>
            <p class="text-xs klinika-muted mt-2 leading-relaxed">
                Verifikasi pasien, resep, jumlah, dan batch. Serahkan hanya resep final; pengurangan stok serta perubahan status dicatat dalam satu transaksi.
            </p>
        </div>
    </div>

</div>
@endsection
