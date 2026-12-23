@extends('layouts.app')

@section('title', $editItem ? 'Edit Jadwal Praktik' : 'Tambah Jadwal Praktik')
@section('page-title', $editItem ? 'Edit jadwal praktik' : 'Tambah jadwal praktik')

@section('breadcrumb')
    <a href="{{ route('admin.operasional') }}" class="hover:underline klinika-primary-text">Beranda</a>
    <span class="mx-1">/</span>
    <a href="{{ route('admin.master.jadwal-dokter') }}" class="hover:underline klinika-primary-text">Jadwal praktik</a>
    <span class="mx-1">/</span>
    <span>{{ $editItem ? 'Edit' : 'Tambah' }}</span>
@endsection

@section('content')
<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
            <h2 class="text-xl font-bold" style="color:var(--klinika-text)">
                {{ $editItem ? 'Edit jadwal praktik' : 'Tambah jadwal praktik' }}
            </h2>
            <p class="text-sm klinika-muted mt-0.5">
                {{ $editItem ? 'Perbarui hari, jam praktik, atau kuota untuk ' . $editItem->practitioner_name . '.' : 'Atur hari, jam praktik, dan kuota tenaga kesehatan pada poli klinik.' }}
            </p>
        </div>
        <a href="{{ route('admin.master.jadwal-dokter') }}"
           class="px-4 py-2 rounded-lg border klinika-border text-xs font-semibold hover:bg-slate-50 transition-colors shrink-0 text-center"
           style="color:var(--klinika-text)">
            Kembali ke daftar
        </a>
    </div>

    @if ($errors->any())
        <div class="p-4 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">
            <p class="font-semibold mb-1">Periksa kembali isian jadwal:</p>
            <ul class="list-disc list-inside text-xs space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="klinika-card p-6">
        <form method="POST"
              action="{{ $editItem ? route('admin.master.jadwal-dokter.update', $editItem->id) : route('admin.master.jadwal-dokter.store') }}"
              class="space-y-5">
            @csrf
            @if($editItem)
                @method('PUT')
            @endif

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label for="practitioner_id" class="block text-xs font-semibold mb-1" style="color:var(--klinika-text)">Tenaga kesehatan *</label>
                    <select id="practitioner_id" name="practitioner_id" required
                            class="w-full px-3 py-2 rounded-lg border klinika-border text-xs bg-white focus:outline-none" style="color:var(--klinika-text)">
                        <option value="">-- Pilih tenaga kesehatan --</option>
                        @foreach($practitioners as $practitioner)
                            <option value="{{ $practitioner->id }}"
                                {{ (string) old('practitioner_id', $editItem?->practitioner_id) === (string) $practitioner->id ? 'selected' : '' }}>
                                {{ $practitioner->name }} ({{ $practitioner->profession_label }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="poli_id" class="block text-xs font-semibold mb-1" style="color:var(--klinika-text)">Poli *</label>
                    <select id="poli_id" name="poli_id" required
                            class="w-full px-3 py-2 rounded-lg border klinika-border text-xs bg-white focus:outline-none" style="color:var(--klinika-text)">
                        <option value="">-- Pilih poli --</option>
                        @foreach($polis as $poli)
                            <option value="{{ $poli->id }}"
                                {{ (string) old('poli_id', $editItem?->poli_id) === (string) $poli->id ? 'selected' : '' }}>
                                {{ $poli->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="day_of_week" class="block text-xs font-semibold mb-1" style="color:var(--klinika-text)">Hari praktik *</label>
                    <select id="day_of_week" name="day_of_week" required
                            class="w-full px-3 py-2 rounded-lg border klinika-border text-xs bg-white focus:outline-none" style="color:var(--klinika-text)">
                        @foreach($days as $dayNum => $dayName)
                            <option value="{{ $dayNum }}"
                                {{ (int) old('day_of_week', $editItem?->day_of_week ?? 1) === (int) $dayNum ? 'selected' : '' }}>
                                {{ $dayName }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="start_time" class="block text-xs font-semibold mb-1" style="color:var(--klinika-text)">Jam mulai *</label>
                    <input id="start_time"
                           type="time"
                           name="start_time"
                           required
                           value="{{ old('start_time', $editItem ? substr((string) $editItem->start_time, 0, 5) : '08:00') }}"
                           class="w-full px-3 py-2 rounded-lg border klinika-border text-xs bg-white focus:outline-none" style="color:var(--klinika-text)">
                </div>

                <div>
                    <label for="end_time" class="block text-xs font-semibold mb-1" style="color:var(--klinika-text)">Jam selesai *</label>
                    <input id="end_time"
                           type="time"
                           name="end_time"
                           required
                           value="{{ old('end_time', $editItem ? substr((string) $editItem->end_time, 0, 5) : '14:00') }}"
                           class="w-full px-3 py-2 rounded-lg border klinika-border text-xs bg-white focus:outline-none" style="color:var(--klinika-text)">
                </div>

                <div>
                    <label for="quota" class="block text-xs font-semibold mb-1" style="color:var(--klinika-text)">Kuota per hari</label>
                    <input id="quota"
                           type="number"
                           name="quota"
                           min="1"
                           max="500"
                           placeholder="Opsional"
                           value="{{ old('quota', $editItem?->quota) }}"
                           class="w-full px-3 py-2 rounded-lg border klinika-border text-xs bg-white focus:outline-none" style="color:var(--klinika-text)">
                </div>
            </div>

            <div class="flex items-center gap-2">
                <input id="is_active"
                       type="checkbox"
                       name="is_active"
                       value="1"
                       {{ old('is_active', $editItem ? (bool) $editItem->is_active : true) ? 'checked' : '' }}
                       class="rounded border-slate-300 text-teal-600 focus:ring-teal-500">
                <label for="is_active" class="text-xs font-medium" style="color:var(--klinika-text)">
                    Jadwal aktif (tampil pada pilihan dokter saat pendaftaran kunjungan)
                </label>
            </div>

            <div class="flex items-center gap-3 pt-2">
                <button type="submit"
                        class="px-5 py-2.5 rounded-lg klinika-primary text-white text-xs font-semibold hover:opacity-90 transition-opacity">
                    {{ $editItem ? 'Simpan perubahan' : 'Simpan jadwal' }}
                </button>
                <a href="{{ route('admin.master.jadwal-dokter') }}"
                   class="px-4 py-2.5 rounded-lg border klinika-border text-xs font-semibold hover:bg-slate-50 transition-colors"
                   style="color:var(--klinika-text)">
                    Batal
                </a>
            </div>
        </form>
    </div>

</div>
@endsection
