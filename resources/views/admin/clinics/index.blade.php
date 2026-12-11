@extends('layouts.app')

@section('title', 'Kelola Klinik & Onboarding')
@section('page-title', 'Kelola klinik')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:opacity-80" style="color:var(--klinika-primary)">Beranda</a>
    <span>/</span>
    <span style="color:var(--klinika-text)">Kelola klinik</span>
@endsection

@section('content')
<div class="space-y-5">

    {{-- Page Header --}}
    <div>
        <h2 class="text-2xl font-bold tracking-tight" style="color:var(--klinika-text)">Kelola klinik &amp; onboarding</h2>
        <p class="text-sm klinika-muted mt-1">
            Daftarkan fasyankes/klinik baru yang bergabung ke KLINIKA, buat akun Admin Klinik, dan pantau kesiapan integrasi SATUSEHAT tiap klinik.
        </p>
    </div>

    {{-- KPI Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="klinika-card p-5">
            <p class="text-xs klinika-muted font-medium">Total klinik terdaftar</p>
            <p class="text-3xl font-bold mt-1.5" style="color:var(--klinika-text)">{{ $stats['total'] }}</p>
            <p class="text-xs klinika-muted mt-1">Mitra fasyankes KLINIKA</p>
        </div>
        <div class="klinika-card p-5">
            <p class="text-xs klinika-muted font-medium">Klinik aktif</p>
            <p class="text-3xl font-bold mt-1.5" style="color:var(--klinika-primary)">{{ $stats['active'] }}</p>
            <p class="text-xs klinika-muted mt-1">Dapat mengakses layanan RME</p>
        </div>
        <div class="klinika-card p-5">
            <p class="text-xs klinika-muted font-medium">Terhubung SATUSEHAT</p>
            <p class="text-3xl font-bold mt-1.5 text-emerald-700">{{ $stats['connected'] }}</p>
            <p class="text-xs klinika-muted mt-1">Token terverifikasi</p>
        </div>
        <div class="klinika-card p-5">
            <p class="text-xs klinika-muted font-medium">Mode lokal (nonaktif)</p>
            <p class="text-3xl font-bold mt-1.5" style="color:var(--klinika-muted)">{{ $stats['local_only'] }}</p>
            <p class="text-xs klinika-muted mt-1">Berjalan normal tanpa sinkronisasi</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">

        {{-- LEFT (2/3): Daftar Klinik --}}
        <div class="lg:col-span-2 klinika-card overflow-hidden">
            <div class="p-5 border-b klinika-border">
                <h3 class="font-bold text-base" style="color:var(--klinika-text)">Daftar klinik pada KLINIKA</h3>
                <p class="text-xs klinika-muted mt-0.5">
                    Setiap klinik memiliki ruang data pasien, poli, akun pengguna, dan kredensial SATUSEHAT yang terpisah.
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="font-semibold klinika-muted border-b" style="background:#F4F7F8;border-color:var(--klinika-border)">
                            <th class="py-3 px-4">Klinik &amp; Kode</th>
                            <th class="py-3 px-4">Pengguna</th>
                            <th class="py-3 px-4">Status SATUSEHAT</th>
                            <th class="py-3 px-4 text-right">Aksi cepat</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y" style="border-color:var(--klinika-border)">
                        @foreach($clinics as $c)
                            <tr class="hover:bg-slate-50/60 transition-colors">
                                <td class="py-3.5 px-4 align-top">
                                    <div class="font-bold text-xs" style="color:var(--klinika-text)">
                                        {{ $c->name }}
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[10px]">{{ $c->code }}</span>
                                    </div>
                                    <div class="text-[11px] klinika-muted mt-0.5">
                                        {{ $c->city ?: '—' }}
                                        @if($c->fasyankes_code)
                                            &bull; Kode Fasyankes: {{ $c->fasyankes_code }}
                                        @endif
                                    </div>
                                </td>

                                <td class="py-3.5 px-4 align-top font-semibold" style="color:var(--klinika-text)">
                                    {{ $c->users_count }} akun
                                </td>

                                <td class="py-3.5 px-4 align-top">
                                    @if($c->satusehat_mode === \App\Models\Clinic::MODE_DISABLED)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold text-slate-600 bg-slate-100 border border-slate-200">
                                            Nonaktif (Lokal)
                                        </span>
                                    @elseif($c->isSatusehatEnabled() && $c->satusehat_connected_at)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200">
                                            Terhubung • {{ ucfirst($c->satusehat_mode) }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold text-amber-800 bg-amber-50 border border-amber-200">
                                            Belum dites • {{ ucfirst($c->satusehat_mode) }}
                                        </span>
                                    @endif
                                    <span class="block text-[10px] klinika-muted mt-0.5">Dikelola mandiri oleh Admin Klinik</span>
                                </td>

                                <td class="py-3.5 px-4 align-top text-right">
                                    @php $clinicAdmin = ($adminKlinikByClinic ?? collect())->get($c->code); @endphp
                                    @if($clinicAdmin)
                                        <a href="{{ route('admin.users.show', $clinicAdmin) }}" class="font-semibold hover:underline" style="color:var(--klinika-primary)">
                                            Admin: {{ $clinicAdmin->name }} &rarr;
                                        </a>
                                    @else
                                        <form method="POST" action="{{ route('admin.clinics.manage', $c) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="font-semibold hover:underline cursor-pointer" style="color:var(--klinika-primary)">
                                                + Buat Admin Klinik &rarr;
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- RIGHT (1/3): Form Tambah Klinik Baru (Onboarding) --}}
        <div class="klinika-card p-5 space-y-4">
            <div>
                <h3 class="font-bold text-base" style="color:var(--klinika-text)">Daftarkan klinik baru</h3>
                <p class="text-xs klinika-muted mt-0.5 leading-relaxed">
                    Gunakan form ini saat ada klinik baru menghubungi tim KLINIKA untuk bergabung.
                </p>
            </div>

            <form method="POST" action="{{ route('admin.clinics.store') }}" class="space-y-3.5">
                @csrf

                <div>
                    <label for="code" class="block text-xs font-semibold mb-1" style="color:var(--klinika-text)">
                        Kode klinik unik <span class="text-rose-500">*</span>
                    </label>
                    <input type="text" id="code" name="code" value="{{ old('code') }}" required
                           placeholder="Contoh: KPR-04"
                           class="w-full px-3 py-2 rounded-md border text-sm uppercase font-mono outline-none"
                           style="border-color:var(--klinika-border);background:#F4F7F8;color:var(--klinika-text)">
                </div>

                <div>
                    <label for="name" class="block text-xs font-semibold mb-1" style="color:var(--klinika-text)">
                        Nama resmi klinik <span class="text-rose-500">*</span>
                    </label>
                    <input type="text" id="name" name="name" value="{{ old('name') }}" required
                           placeholder="Klinik Pratama Harapan"
                           class="w-full px-3 py-2 rounded-md border text-sm outline-none"
                           style="border-color:var(--klinika-border);background:#F4F7F8;color:var(--klinika-text)">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="city" class="block text-xs font-semibold mb-1" style="color:var(--klinika-text)">
                            Kota / Kabupaten <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" id="city" name="city" value="{{ old('city') }}" required
                               placeholder="Surabaya"
                               class="w-full px-3 py-2 rounded-md border text-sm outline-none"
                               style="border-color:var(--klinika-border);background:#F4F7F8;color:var(--klinika-text)">
                    </div>

                    <div>
                        <label for="fasyankes_code" class="block text-xs font-semibold mb-1" style="color:var(--klinika-text)">
                            Kode Fasyankes (DFO)
                        </label>
                        <input type="text" id="fasyankes_code" name="fasyankes_code" value="{{ old('fasyankes_code') }}"
                               placeholder="Opsional"
                               class="w-full px-3 py-2 rounded-md border text-sm outline-none"
                               style="border-color:var(--klinika-border);background:#F4F7F8;color:var(--klinika-text)">
                    </div>
                </div>

                <div>
                    <label for="phone" class="block text-xs font-semibold mb-1" style="color:var(--klinika-text)">
                        Telepon / WhatsApp klinik
                    </label>
                    <input type="text" id="phone" name="phone" value="{{ old('phone') }}"
                           placeholder="0812xxxxxxxx"
                           class="w-full px-3 py-2 rounded-md border text-sm outline-none"
                           style="border-color:var(--klinika-border);background:#F4F7F8;color:var(--klinika-text)">
                </div>

                <div>
                    <label for="address" class="block text-xs font-semibold mb-1" style="color:var(--klinika-text)">
                        Alamat singkat
                    </label>
                    <textarea id="address" name="address" rows="2"
                              placeholder="Alamat operasional klinik"
                              class="w-full px-3 py-2 rounded-md border text-xs outline-none resize-none"
                              style="border-color:var(--klinika-border);background:#F4F7F8;color:var(--klinika-text)">{{ old('address') }}</textarea>
                </div>

                <label class="flex items-start gap-2 pt-1 cursor-pointer select-none">
                    <input type="checkbox" name="redirect_to_user_create" value="1" checked
                           class="mt-0.5 rounded" style="accent-color:var(--klinika-primary)">
                    <span class="text-xs leading-relaxed" style="color:var(--klinika-text)">
                        Setelah disimpan, langsung buka form pembuatan akun <strong>Admin Klinik</strong> (kirim aktivasi email).
                    </span>
                </label>

                <button type="submit"
                        class="w-full py-2.5 px-4 rounded-md text-white text-sm font-semibold klinika-primary hover:opacity-90 transition-opacity cursor-pointer">
                    + Simpan Klinik Baru
                </button>
            </form>
        </div>

    </div>

    <div class="flex items-center gap-4 text-[11px] klinika-muted border-t pt-4" style="border-color:var(--klinika-border)">
        <span>Data simulasi • Bukan data pasien nyata</span>
        <span>|</span>
        <span>Klinika RME • Multi-Klinik Onboarding</span>
    </div>

</div>
@endsection
