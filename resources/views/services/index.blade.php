@extends('layouts.app')

@section('title', 'Master Tarif Layanan')
@section('page-title', 'Tarif layanan')

@section('breadcrumb')
    <span class="klinika-muted">Admin Klinik</span>
    <span class="mx-1">/</span>
    <span style="color:var(--klinika-text)">Tarif layanan</span>
@endsection

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-xl font-bold" style="color:var(--klinika-text)">Master Tarif Layanan</h2>
            <p class="text-sm klinika-muted mt-0.5">
                Atur harga layanan pemeriksaan, konsultasi, dan tindakan klinik. Harga di kasir otomatis mengikuti tarif ini.
            </p>
        </div>
        <a href="{{ route('services.create') }}"
           class="px-4 py-2.5 rounded-lg klinika-primary text-white text-xs font-semibold hover:opacity-90 transition-opacity shrink-0 text-center">
            + Tambah tarif layanan
        </a>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="klinika-card p-5">
            <p class="text-xs klinika-muted font-medium">Total layanan</p>
            <p class="text-2xl font-bold mt-1" style="color:var(--klinika-text)">{{ $stats['total'] }}</p>
            <p class="text-xs klinika-muted mt-1">Katalog tarif klinik</p>
        </div>
        <div class="klinika-card p-5">
            <p class="text-xs klinika-muted font-medium">Layanan aktif</p>
            <p class="text-2xl font-bold mt-1" style="color:var(--klinika-primary)">{{ $stats['active'] }}</p>
            <p class="text-xs klinika-muted mt-1">Berlaku di RME &amp; kasir</p>
        </div>
        <div class="klinika-card p-5">
            <p class="text-xs klinika-muted font-medium">Layanan nonaktif</p>
            <p class="text-2xl font-bold mt-1" style="color:var(--klinika-text)">{{ $stats['inactive'] }}</p>
            <p class="text-xs klinika-muted mt-1">Disembunyikan dari pilihan baru</p>
        </div>
        <div class="klinika-card p-5">
            <p class="text-xs klinika-muted font-medium">Rentang tarif aktif</p>
            <p class="text-lg font-bold mt-1.5" style="color:var(--klinika-text)">{{ $stats['price_range'] }}</p>
            <p class="text-xs klinika-muted mt-1">Perubahan tidak mengubah invoice lunas</p>
        </div>
    </div>

    {{-- Filter & Table --}}
    <div class="klinika-card overflow-hidden">
        <div class="p-5 border-b klinika-border">
            <form method="GET" action="{{ route('services.index') }}" class="flex flex-col sm:flex-row gap-3">
                <div class="relative flex-1">
                    <svg class="w-4 h-4 absolute left-3 top-2.5 klinika-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input type="text"
                           name="search"
                           value="{{ $search }}"
                           placeholder="Cari kode layanan, nama layanan, atau kode ICD-9-CM..."
                           class="w-full pl-9 pr-3 py-2 rounded-lg border klinika-border text-xs bg-white focus:outline-none"
                           style="color:var(--klinika-text)">
                </div>

                <div class="w-full sm:w-52">
                    <select name="category"
                            onchange="this.form.submit()"
                            class="w-full px-3 py-2 rounded-lg border klinika-border text-xs bg-white focus:outline-none"
                            style="color:var(--klinika-text)">
                        <option value="">Semua kategori</option>
                        @foreach($categories as $catValue => $catLabel)
                            <option value="{{ $catValue }}" @selected($category === $catValue)>{{ $catValue }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="w-full sm:w-40">
                    <select name="status"
                            onchange="this.form.submit()"
                            class="w-full px-3 py-2 rounded-lg border klinika-border text-xs bg-white focus:outline-none"
                            style="color:var(--klinika-text)">
                        <option value="">Semua status</option>
                        <option value="active" @selected($status === 'active')>Aktif</option>
                        <option value="inactive" @selected($status === 'inactive')>Nonaktif</option>
                    </select>
                </div>

                <button type="submit"
                        class="px-4 py-2 rounded-lg klinika-primary text-white text-xs font-semibold hover:opacity-90">
                    Cari
                </button>

                @if($search !== '' || $category !== '' || $status !== '')
                    <a href="{{ route('services.index') }}"
                       class="px-3 py-2 rounded-lg border klinika-border text-xs font-medium klinika-muted hover:bg-slate-50 text-center">
                        Reset
                    </a>
                @endif
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-xs font-semibold uppercase tracking-wide border-b klinika-border" style="background:var(--klinika-bg);color:var(--klinika-muted)">
                    <tr>
                        <th class="py-3 px-5 text-left">Kode &amp; Nama Layanan</th>
                        <th class="py-3 px-5 text-left">Kategori</th>
                        <th class="py-3 px-5 text-left">ICD-9-CM</th>
                        <th class="py-3 px-5 text-left">Harga Tarif</th>
                        <th class="py-3 px-5 text-left">Status</th>
                        <th class="py-3 px-5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y klinika-border">
                    @forelse($services as $service)
                        <tr class="hover:bg-slate-50/50 transition-colors">
                            <td class="py-3.5 px-5">
                                <div class="font-semibold text-xs" style="color:var(--klinika-text)">{{ $service->name }}</div>
                                <div class="text-[11px] font-mono klinika-muted mt-0.5">{{ $service->code }}</div>
                                @if($service->description)
                                    <div class="text-[11px] klinika-muted mt-0.5">{{ $service->description }}</div>
                                @endif
                            </td>
                            <td class="py-3.5 px-5 text-xs" style="color:var(--klinika-text)">
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-medium" style="background:#EEF9F9;color:var(--klinika-primary)">
                                    {{ $service->category }}
                                </span>
                            </td>
                            <td class="py-3.5 px-5 font-mono text-xs klinika-muted">{{ $service->icd9_code ?: '—' }}</td>
                            <td class="py-3.5 px-5 text-xs font-bold" style="color:var(--klinika-text)">
                                {{ $service->formatted_price }}
                            </td>
                            <td class="py-3.5 px-5 text-xs">
                                @if($service->is_active)
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-medium" style="background:#dcfce7;color:#166534">Aktif</span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600">Nonaktif</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-5 text-right text-xs">
                                <div class="inline-flex items-center gap-3">
                                    <a href="{{ route('services.edit', $service) }}" class="font-semibold klinika-primary-text hover:underline">Edit</a>

                                    <form method="POST" action="{{ route('services.toggle-status', $service) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="font-medium text-slate-600 hover:underline cursor-pointer">
                                            {{ $service->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>

                                    <form method="POST" action="{{ route('services.destroy', $service) }}" onsubmit="return confirm('Hapus tarif layanan {{ addslashes($service->name) }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="font-medium text-rose-600 hover:underline cursor-pointer">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-xs klinika-muted">
                                Belum ada tarif layanan yang sesuai filter pencarian.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($services->hasPages())
            <div class="px-5 py-4 border-t klinika-border">
                {{ $services->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
