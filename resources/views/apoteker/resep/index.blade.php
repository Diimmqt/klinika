@extends('layouts.app')

@section('title', 'Daftar Resep')
@section('page-title', 'Daftar resep')

@section('breadcrumb')
    <a href="{{ route('apoteker.index') }}" class="hover:underline klinika-primary-text">Beranda</a>
    <span class="mx-1">/</span>
    <span>Daftar resep</span>
@endsection

@section('content')
<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-bold" style="color:var(--klinika-text)">Daftar resep</h2>
            <p class="text-sm klinika-muted mt-0.5">Hanya resep dari RME final yang masuk ke pelayanan farmasi.</p>
        </div>
        <a href="{{ route('apoteker.resep.index') }}" class="px-4 py-2 rounded-lg border klinika-border bg-white text-sm font-medium klinika-muted hover:bg-gray-50 transition-colors shrink-0">
            Muat ulang
        </a>
    </div>

    {{-- Stats Cards (4) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border klinika-border p-5">
            <p class="text-xs klinika-muted font-medium">Menunggu verifikasi</p>
            <p class="text-3xl font-bold mt-1" style="color:var(--klinika-text)">{{ $stats['menunggu'] }}</p>
            <p class="text-xs klinika-muted mt-1">Perlu pemeriksaan apoteker</p>
        </div>
        <div class="bg-white rounded-xl border klinika-border p-5">
            <p class="text-xs klinika-muted font-medium">Diracik</p>
            <p class="text-3xl font-bold mt-1" style="color:var(--klinika-text)">{{ $stats['diracik'] }}</p>
            <p class="text-xs klinika-muted mt-1">Belum diserahkan</p>
        </div>
        <div class="bg-white rounded-xl border klinika-border p-5">
            <p class="text-xs klinika-muted font-medium">Siap diserahkan</p>
            <p class="text-3xl font-bold mt-1" style="color:var(--klinika-text)">{{ $stats['siap'] }}</p>
            <p class="text-xs klinika-muted mt-1">Konfirmasi identitas pasien</p>
        </div>
        <div class="bg-white rounded-xl border klinika-border p-5">
            <p class="text-xs klinika-muted font-medium">Diserahkan</p>
            <p class="text-3xl font-bold mt-1" style="color:var(--klinika-text)">{{ $stats['diserahkan'] }}</p>
            <p class="text-xs klinika-muted mt-1">Stok dan tagihan diperbarui</p>
        </div>
    </div>

    {{-- Resep Table Card --}}
    <div class="bg-white rounded-xl border klinika-border overflow-hidden">
        <div class="p-5 border-b klinika-border space-y-4">
            <h3 class="font-bold text-base" style="color:var(--klinika-text)">Resep dari RME final</h3>

            {{-- Filters --}}
            <form method="GET" action="{{ route('apoteker.resep.index') }}" class="flex flex-col sm:flex-row gap-3">
                <div class="flex-1 relative">
                    <span class="absolute left-3.5 top-3 klinika-muted">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </span>
                    <input type="text" name="search" value="{{ $search }}" placeholder="Cari nomor resep, pasien, atau RM"
                        class="w-full border klinika-border rounded-lg pl-10 pr-3 py-2 text-sm focus:outline-none focus:border-teal-600" style="color:var(--klinika-text)">
                </div>
                <div class="flex gap-3 flex-wrap">
                    <select name="status" onchange="this.form.submit()" class="border klinika-border rounded-lg px-3 py-2 text-sm klinika-muted bg-white focus:outline-none focus:border-teal-600">
                        <option value="">Semua status</option>
                        @foreach (['Menunggu verifikasi', 'Diracik', 'Siap diserahkan', 'Diserahkan'] as $st)
                            <option value="{{ $st }}" {{ $statusFilter === $st ? 'selected' : '' }}>{{ $st }}</option>
                        @endforeach
                    </select>
                    <input type="date" name="date" value="{{ $dateFilter }}" onchange="this.form.submit()"
                        class="border klinika-border rounded-lg px-3 py-2 text-sm klinika-muted bg-white focus:outline-none focus:border-teal-600">
                    <button type="submit" class="px-4 py-2 rounded-lg klinika-primary text-white text-sm font-semibold">Cari</button>
                </div>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-gray-50/60 border-b klinika-border text-left">
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Resep / masuk</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Pasien / RM</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Kunjungan</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Dokter</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Status resep</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y klinika-border">
                    @forelse ($resep as $row)
                        @php
                            $actionLabel = match ($row['status']) {
                                'Menunggu verifikasi' => 'Buka resep →',
                                'Diracik' => 'Lanjutkan →',
                                'Siap diserahkan' => 'Serahkan →',
                                default => 'Detail →',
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
                            <td class="py-3.5 px-5 klinika-muted">{{ $row['dokter'] }}</td>
                            <td class="py-3.5 px-5 klinika-muted">{{ $row['status'] }}</td>
                            <td class="py-3.5 px-5">
                                <a href="{{ route('apoteker.resep.show', $row['id']) }}" class="font-semibold klinika-primary-text hover:underline">
                                    {{ $actionLabel }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 px-5 text-center text-xs klinika-muted">
                                Tidak ada resep yang sesuai filter di klinik ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t klinika-border flex items-center justify-between text-xs klinika-muted">
            <span>Menampilkan {{ count($resep) }} resep</span>
        </div>
    </div>

    {{-- Info Box --}}
    <div class="rounded-xl border border-teal-200 bg-teal-50/70 p-4 flex items-start gap-3 text-sm">
        <span class="text-teal-600 font-bold shrink-0 mt-0.5">&#9432;</span>
        <div>
            <span class="font-semibold" style="color:var(--klinika-teal)">Resep, antrean, dan tagihan memiliki status berbeda</span>
            <span class="klinika-muted ml-1">&mdash; Resep Diserahkan tidak berarti invoice Lunas. Setelah obat diserahkan, kunjungan berlanjut ke kasir.</span>
        </div>
    </div>

</div>
@endsection
