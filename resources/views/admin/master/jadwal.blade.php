@extends('layouts.app')

@section('title', 'Jadwal Praktik')
@section('page-title', 'Jadwal praktik')

@section('breadcrumb')
    <a href="{{ route('admin.operasional') }}" class="hover:underline klinika-primary-text">Beranda</a>
    <span class="mx-1">/</span>
    <span>Jadwal praktik</span>
@endsection

@section('content')
<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
            <h2 class="text-xl font-bold" style="color:var(--klinika-text)">Jadwal praktik</h2>
            <p class="text-sm klinika-muted mt-0.5">Kelola hari, jam praktik, dan kuota tenaga kesehatan per poli klinik.</p>
        </div>
        <a href="{{ route('admin.master.jadwal-dokter.create') }}"
           class="px-4 py-2 rounded-lg klinika-primary text-white text-sm font-semibold hover:opacity-90 transition-opacity shrink-0 text-center">
            + Tambah jadwal
        </a>
    </div>

    @if (session('success'))
        <div class="p-4 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">
            {{ session('success') }}
        </div>
    @endif

    {{-- KPI Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="klinika-card p-4">
            <p class="text-xs klinika-muted font-medium">Total jadwal</p>
            <p class="text-2xl font-bold mt-1" style="color:var(--klinika-text)">{{ $stats['total'] }}</p>
        </div>
        <div class="klinika-card p-4">
            <p class="text-xs klinika-muted font-medium">Jadwal aktif</p>
            <p class="text-2xl font-bold mt-1 text-emerald-700">{{ $stats['aktif'] }}</p>
        </div>
        <div class="klinika-card p-4">
            <p class="text-xs klinika-muted font-medium">Bertugas hari ini ({{ $days[$todayDayNumber] ?? '' }})</p>
            <p class="text-2xl font-bold mt-1" style="color:var(--klinika-primary)">{{ $stats['hari_ini'] }}</p>
        </div>
    </div>

    {{-- Table Card --}}
    <div class="klinika-card overflow-hidden">
        <div class="p-5 border-b klinika-border">
            <h3 class="font-semibold text-sm" style="color:var(--klinika-text)">Daftar jadwal praktik</h3>

            <form method="GET" action="{{ route('admin.master.jadwal-dokter') }}" class="mt-4 grid grid-cols-1 sm:grid-cols-12 gap-3">
                <div class="sm:col-span-4 relative">
                    <svg class="w-4 h-4 absolute left-3 top-2.5 klinika-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input type="text"
                           name="search"
                           value="{{ $search }}"
                           placeholder="Cari nama tenaga kesehatan atau poli"
                           class="w-full pl-9 pr-3 py-2 rounded-lg border klinika-border text-xs bg-white focus:outline-none" style="color:var(--klinika-text)">
                </div>

                <div class="sm:col-span-3">
                    <select name="poli_id" class="w-full px-3 py-2 rounded-lg border klinika-border text-xs bg-white focus:outline-none" style="color:var(--klinika-text)">
                        <option value="">Semua poli</option>
                        @foreach($polis as $poli)
                            <option value="{{ $poli->id }}" {{ (int) $selectedPoliId === (int) $poli->id ? 'selected' : '' }}>
                                {{ $poli->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <select name="day_of_week" class="w-full px-3 py-2 rounded-lg border klinika-border text-xs bg-white focus:outline-none" style="color:var(--klinika-text)">
                        <option value="">Semua hari</option>
                        @foreach($days as $dayNum => $dayName)
                            <option value="{{ $dayNum }}" {{ (int) $selectedDay === (int) $dayNum ? 'selected' : '' }}>
                                {{ $dayName }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <select name="status" class="w-full px-3 py-2 rounded-lg border klinika-border text-xs bg-white focus:outline-none" style="color:var(--klinika-text)">
                        <option value="">Semua status</option>
                        <option value="aktif" {{ $selectedStatus === 'aktif' ? 'selected' : '' }}>Aktif</option>
                        <option value="nonaktif" {{ $selectedStatus === 'nonaktif' ? 'selected' : '' }}>Nonaktif</option>
                    </select>
                </div>

                <div class="sm:col-span-1 flex items-center gap-2">
                    <button type="submit" class="w-full px-3 py-2 rounded-lg klinika-primary text-white text-xs font-semibold hover:opacity-90">
                        Filter
                    </button>
                </div>
            </form>

            @if($search !== '' || $selectedPoliId || $selectedDay || $selectedStatus !== '')
                <div class="mt-2">
                    <a href="{{ route('admin.master.jadwal-dokter') }}" class="text-xs klinika-primary-text hover:underline">Reset filter</a>
                </div>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-xs font-semibold uppercase tracking-wide border-b klinika-border" style="background:var(--klinika-bg);color:var(--klinika-muted)">
                    <tr>
                        <th class="py-3 px-5 text-left">Tenaga kesehatan / Poli</th>
                        <th class="py-3 px-5 text-left">Hari & jam praktik</th>
                        <th class="py-3 px-5 text-left">Kuota / hari</th>
                        <th class="py-3 px-5 text-left">Status</th>
                        <th class="py-3 px-5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y klinika-border">
                    @forelse($schedules as $s)
                    <tr class="hover:bg-slate-50/50 transition-colors">
                        <td class="py-3 px-5">
                            <div class="font-semibold text-xs" style="color:var(--klinika-text)">{{ $s->practitioner_name }}</div>
                            <div class="text-[11px] klinika-muted mt-0.5">{{ $s->poli_name }} ({{ ucfirst((string) $s->practitioner_type) }})</div>
                        </td>
                        <td class="py-3 px-5 text-xs" style="color:var(--klinika-text)">
                            <span class="font-semibold">{{ $days[(int) $s->day_of_week] ?? 'Hari ' . $s->day_of_week }}</span>
                            <span class="klinika-muted">• {{ substr((string) $s->start_time, 0, 5) }}–{{ substr((string) $s->end_time, 0, 5) }}</span>
                        </td>
                        <td class="py-3 px-5 text-xs font-mono" style="color:var(--klinika-text)">
                            {{ $s->quota ? $s->quota . ' pasien' : 'Tidak dibatasi' }}
                        </td>
                        <td class="py-3 px-5 text-xs">
                            @if($s->is_active)
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-800">Aktif</span>
                            @else
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-600">Nonaktif</span>
                            @endif
                        </td>
                        <td class="py-3 px-5 text-right text-xs">
                            <div class="inline-flex items-center gap-3">
                                <a href="{{ route('admin.master.jadwal-dokter.edit', $s->id) }}"
                                   class="font-semibold klinika-primary-text hover:underline">
                                    Edit
                                </a>

                                <form method="POST" action="{{ route('admin.master.jadwal-dokter.toggle', $s->id) }}" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="font-semibold text-slate-600 hover:text-slate-900 hover:underline">
                                        {{ $s->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>

                                <form method="POST" action="{{ route('admin.master.jadwal-dokter.destroy', $s->id) }}" class="inline"
                                      onsubmit="return confirm('Hapus jadwal praktik ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="font-semibold text-rose-600 hover:text-rose-800 hover:underline">
                                        Hapus
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="py-8 px-5 text-center text-xs klinika-muted">
                            @if($polis->isEmpty() || ! $hasPractitioners)
                                Pastikan klinik sudah memiliki <a href="{{ route('polis.index') }}" class="klinika-primary-text font-semibold hover:underline">Data poli</a> dan <a href="{{ route('practitioners.index') }}" class="klinika-primary-text font-semibold hover:underline">Tenaga kesehatan</a> aktif sebelum menambahkan jadwal praktik.
                            @else
                                Belum ada jadwal praktik yang sesuai filter. Klik <a href="{{ route('admin.master.jadwal-dokter.create') }}" class="klinika-primary-text font-semibold hover:underline">+ Tambah jadwal</a> untuk menambahkan jadwal baru.
                            @endif
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="px-5 py-3 border-t klinika-border text-xs klinika-muted">
            Menampilkan {{ $schedules->count() }} jadwal praktik
        </div>
    </div>

</div>
@endsection
