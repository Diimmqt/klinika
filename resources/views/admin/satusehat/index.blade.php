@extends('layouts.app')

@section('title', 'Integrasi SATUSEHAT')
@section('page-title', 'Integrasi SATUSEHAT')

@section('breadcrumb')
    <a href="{{ route('admin.operasional') }}" class="hover:opacity-80" style="color:var(--klinika-primary)">Beranda</a>
    <span>/</span>
    <span style="color:var(--klinika-text)">Integrasi SATUSEHAT</span>
@endsection

@section('content')
@php
    $currentMode = old('satusehat_mode', $clinic->satusehat_mode ?: \App\Models\Clinic::MODE_DISABLED);
    $maskedSecret = $clinic->maskedClientSecret();
    $isConnected = $clinic->isSatusehatEnabled() && $clinic->satusehat_connected_at !== null;
@endphp
<div class="space-y-5">

    {{-- Page Heading --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-bold tracking-tight" style="color:var(--klinika-text)">
                Pengaturan Integrasi SATUSEHAT
            </h2>
            <p class="text-sm klinika-muted mt-1">
                Konfigurasi kredensial resmi Kemenkes khusus untuk <strong>{{ $clinic->display_label }}</strong>.
            </p>
        </div>

        @if($clinic->isSatusehatEnabled())
            <form method="POST" action="{{ route('admin.satusehat.test') }}" class="shrink-0">
                @csrf
                <button type="submit"
                        class="px-4 py-2.5 rounded-md border text-xs font-semibold bg-white hover:bg-slate-50 transition-colors cursor-pointer"
                        style="border-color:var(--klinika-primary);color:var(--klinika-primary)">
                    ⚡ Tes Koneksi Sekarang
                </button>
            </form>
        @endif
    </div>

    {{-- Main 2-Column Grid --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">

        {{-- LEFT (2/3): Form Kredensial Klinik --}}
        <div class="lg:col-span-2 space-y-5">
            <form method="POST" action="{{ route('admin.satusehat.update') }}" class="space-y-5">
                @csrf
                @method('PUT')

                {{-- Card 1: Mode Lingkungan --}}
                <div class="klinika-card p-6 space-y-4">
                    <div>
                        <h3 class="font-bold text-base" style="color:var(--klinika-text)">Mode integrasi klinik</h3>
                        <p class="text-xs klinika-muted mt-0.5">
                            Jika klinik belum memiliki akun SATUSEHAT dari Kemenkes, pilih <strong>Nonaktif</strong> agar seluruh pelayanan RME lokal tetap berjalan normal.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="satusehat_mode" class="block text-xs font-semibold mb-1.5" style="color:var(--klinika-text)">
                                Lingkungan SATUSEHAT <span class="text-rose-500">*</span>
                            </label>
                            <select id="satusehat_mode" name="satusehat_mode" onchange="toggleCredentialRequirement(this.value)"
                                    class="w-full px-3.5 py-2.5 rounded-md border text-sm outline-none"
                                    style="border-color:var(--klinika-border);background:#F4F7F8;color:var(--klinika-text)">
                                <option value="disabled" {{ $currentMode === 'disabled' ? 'selected' : '' }}>Nonaktif (Hanya RME Lokal)</option>
                                <option value="sandbox" {{ $currentMode === 'sandbox' ? 'selected' : '' }}>Sandbox / Staging (Uji Coba Kemenkes)</option>
                                <option value="production" {{ $currentMode === 'production' ? 'selected' : '' }}>Production (Live Fasyankes)</option>
                            </select>
                        </div>

                        <div>
                            <label for="fasyankes_code" class="block text-xs font-semibold mb-1.5" style="color:var(--klinika-text)">
                                Kode Registrasi Fasyankes (DFO)
                            </label>
                            <input type="text" id="fasyankes_code" name="fasyankes_code"
                                   value="{{ old('fasyankes_code', $clinic->fasyankes_code) }}"
                                   placeholder="Contoh: 1029384"
                                   class="w-full px-3.5 py-2.5 rounded-md border text-sm outline-none"
                                   style="border-color:var(--klinika-border);background:#F4F7F8;color:var(--klinika-text)">
                        </div>
                    </div>
                </div>

                {{-- Card 2: Kredensial Akun SATUSEHAT Klinik --}}
                <div class="klinika-card p-6 space-y-4">
                    <div>
                        <h3 class="font-bold text-base" style="color:var(--klinika-text)">Kredensial API SATUSEHAT milik {{ $clinic->name }}</h3>
                        <p class="text-xs klinika-muted mt-0.5">
                            Salin ketiga kunci berikut dari akun portal <em>satusehat.kemkes.go.id/platform</em> milik klinik ini. Kredensial disimpan terisolasi per klinik.
                        </p>
                    </div>

                    <div>
                        <label for="satusehat_organization_id" class="block text-xs font-semibold mb-1.5" style="color:var(--klinika-text)">
                            Organization ID <span class="cred-req text-rose-500 {{ $currentMode === 'disabled' ? 'hidden' : '' }}">*</span>
                        </label>
                        <input type="text" id="satusehat_organization_id" name="satusehat_organization_id"
                               value="{{ old('satusehat_organization_id', $clinic->satusehat_organization_id) }}"
                               placeholder="Contoh: 100028608 atau UUID Organization Kemenkes"
                               class="w-full px-3.5 py-2.5 rounded-md border text-sm font-mono outline-none"
                               style="border-color:var(--klinika-border);background:#F4F7F8;color:var(--klinika-text)">
                    </div>

                    <div>
                        <label for="satusehat_client_id" class="block text-xs font-semibold mb-1.5" style="color:var(--klinika-text)">
                            Client ID <span class="cred-req text-rose-500 {{ $currentMode === 'disabled' ? 'hidden' : '' }}">*</span>
                        </label>
                        <input type="text" id="satusehat_client_id" name="satusehat_client_id"
                               value="{{ old('satusehat_client_id', $clinic->satusehat_client_id) }}"
                               placeholder="Masukkan Client ID dari portal SATUSEHAT"
                               autocomplete="off"
                               class="w-full px-3.5 py-2.5 rounded-md border text-sm font-mono outline-none"
                               style="border-color:var(--klinika-border);background:#F4F7F8;color:var(--klinika-text)">
                    </div>

                    <div>
                        <label for="satusehat_client_secret" class="block text-xs font-semibold mb-1.5" style="color:var(--klinika-text)">
                            Client Secret
                            @if(!$maskedSecret)
                                <span class="cred-req text-rose-500 {{ $currentMode === 'disabled' ? 'hidden' : '' }}">*</span>
                            @endif
                        </label>
                        <input type="password" id="satusehat_client_secret" name="satusehat_client_secret"
                               value=""
                               placeholder="{{ $maskedSecret ? 'Tersimpan terenkripsi (' . $maskedSecret . ') — kosongkan jika tidak diubah' : 'Masukkan Client Secret dari portal SATUSEHAT' }}"
                               autocomplete="new-password"
                               class="w-full px-3.5 py-2.5 rounded-md border text-sm font-mono outline-none"
                               style="border-color:var(--klinika-border);background:#F4F7F8;color:var(--klinika-text)">
                        <p class="text-[11px] klinika-muted mt-1">
                            Demi keamanan, <em>Client Secret</em> dienkripsi AES-256 di database dan tidak pernah ditampilkan kembali ke layar.
                        </p>
                    </div>
                </div>

                {{-- Action Buttons --}}
                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <span class="text-xs klinika-muted">Token OAuth2 otomatis diperbarui di latar belakang per klinik.</span>
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="submit" name="submit_action" value="save_only"
                                class="px-4 py-2.5 rounded-md border text-sm font-semibold bg-white hover:bg-slate-50 transition-colors cursor-pointer"
                                style="border-color:var(--klinika-border);color:var(--klinika-text)">
                            Simpan Pengaturan
                        </button>
                        <button type="submit" name="submit_action" value="save_and_test"
                                class="px-5 py-2.5 rounded-md text-white text-sm font-semibold klinika-primary hover:opacity-90 transition-opacity cursor-pointer">
                            Simpan &amp; Tes Koneksi
                        </button>
                    </div>
                </div>
            </form>
        </div>

        {{-- RIGHT (1/3): Status Koneksi & Panduan Onboarding --}}
        <div class="space-y-4">

            {{-- Status Card --}}
            <div class="klinika-card p-5 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="font-bold text-sm" style="color:var(--klinika-text)">Status koneksi klinik</h3>
                    @if($clinic->satusehat_mode === \App\Models\Clinic::MODE_DISABLED)
                        <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                            Nonaktif
                        </span>
                    @elseif($isConnected)
                        <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            Terhubung
                        </span>
                    @else
                        <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                            Belum Terverifikasi
                        </span>
                    @endif
                </div>

                <div class="text-xs space-y-2 pt-1 border-t klinika-border">
                    <div class="flex justify-between gap-2">
                        <span class="klinika-muted">Klinik aktif</span>
                        <span class="font-semibold text-right" style="color:var(--klinika-text)">{{ $clinic->name }} ({{ $clinic->code }})</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="klinika-muted">Lingkungan</span>
                        <span class="font-semibold uppercase" style="color:var(--klinika-text)">{{ $clinic->satusehat_mode ?: 'disabled' }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="klinika-muted">Client Secret</span>
                        <span class="font-mono text-[11px]" style="color:var(--klinika-text)">{{ $maskedSecret ?: 'Belum diatur' }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="klinika-muted">Verifikasi terakhir</span>
                        <span class="font-medium text-right" style="color:var(--klinika-text)">
                            {{ $clinic->satusehat_connected_at ? $clinic->satusehat_connected_at->translatedFormat('j M Y, H.i') . ' WIB' : 'Belum pernah dites' }}
                        </span>
                    </div>
                </div>

                <div class="pt-2 border-t klinika-border text-[11px] klinika-muted space-y-1">
                    <p class="font-semibold" style="color:var(--klinika-text)">Endpoint aktif:</p>
                    <p class="font-mono break-all">
                        {{ $clinic->satusehat_mode === 'production' ? ($endpoints['production']['fhir_url'] ?? '') : ($endpoints['sandbox']['fhir_url'] ?? '') }}
                    </p>
                </div>
            </div>

            {{-- Guide Card --}}
            <div class="rounded-lg border p-4 space-y-2" style="background:#EEF9F9;border-color:#B2DEDE">
                <p class="text-xs font-semibold" style="color:var(--klinika-primary)">Alur aktivasi SATUSEHAT klinik</p>
                <ol class="list-decimal list-inside text-[11px] space-y-1.5 leading-relaxed" style="color:var(--klinika-primary)">
                    <li>Masuk ke portal <strong>SATUSEHAT Platform</strong> milik fasyankes Anda.</li>
                    <li>Salin <em>Organization ID</em>, <em>Client ID</em>, dan <em>Client Secret</em> (mulai dari <em>Sandbox</em> untuk uji coba).</li>
                    <li>Klik <strong>Simpan &amp; Tes Koneksi</strong> hingga status berubah menjadi <strong>Terhubung</strong>.</li>
                    <li>Lanjutkan sinkronisasi <strong>Data Poli</strong> dan <strong>Tenaga Kesehatan</strong> klinik Anda.</li>
                </ol>
            </div>

        </div>

    </div>

    {{-- Tahap 8: Ringkasan & Panel Pemantauan Sinkronisasi per Klinik --}}
    <div class="space-y-4 pt-2">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="font-bold text-base" style="color:var(--klinika-text)">Pemantauan &amp; Kirim Ulang Sinkronisasi ({{ $clinic->code }})</h3>
                <p class="text-xs klinika-muted">Pengiriman berjalan di latar belakang (<code class="px-1.5 py-0.5 rounded bg-slate-100 font-mono">php artisan queue:work</code>).</p>
            </div>
            @if($clinic->isSatusehatEnabled())
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('admin.satusehat.sync-locations') }}">
                    @csrf
                    <button type="submit" class="px-3 py-2 rounded-md border text-xs font-semibold bg-white hover:bg-slate-50 cursor-pointer" style="border-color:var(--klinika-border);color:var(--klinika-text)">
                        Sinkronkan Location Poli
                    </button>
                </form>
                <form method="POST" action="{{ route('admin.satusehat.sync-pending') }}">
                    @csrf
                    <button type="submit" class="px-3 py-2 rounded-md text-xs font-semibold text-white klinika-primary cursor-pointer">
                        Proses Antrean Pending
                    </button>
                </form>
            </div>
            @endif
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-6 gap-3">
            <div class="klinika-card p-4">
                <p class="text-[11px] klinika-muted">Terkirim</p>
                <p class="text-xl font-bold mt-1 text-emerald-700">{{ $syncStats['synced'] }}</p>
            </div>
            <div class="klinika-card p-4">
                <p class="text-[11px] klinika-muted">Menunggu</p>
                <p class="text-xl font-bold mt-1 text-amber-600">{{ $syncStats['pending'] }}</p>
            </div>
            <div class="klinika-card p-4">
                <p class="text-[11px] klinika-muted">Gagal</p>
                <p class="text-xl font-bold mt-1 text-rose-600">{{ $syncStats['failed'] }}</p>
            </div>
            <div class="klinika-card p-4">
                <p class="text-[11px] klinika-muted">Pasien ber-IHS</p>
                <p class="text-xl font-bold mt-1" style="color:var(--klinika-primary)">{{ $syncStats['patients_ihs'] }}/{{ $syncStats['patients_total'] }}</p>
            </div>
            <div class="klinika-card p-4">
                <p class="text-[11px] klinika-muted">Poli ber-Location</p>
                <p class="text-xl font-bold mt-1" style="color:var(--klinika-primary)">{{ $syncStats['polis_mapped'] }}/{{ $syncStats['polis_total'] }}</p>
            </div>
            <div class="klinika-card p-4">
                <p class="text-[11px] klinika-muted">Nakes ber-IHS</p>
                <p class="text-xl font-bold mt-1" style="color:var(--klinika-primary)">{{ $syncStats['practitioners_ihs'] }}/{{ $syncStats['practitioners_total'] }}</p>
            </div>
        </div>

        {{-- Daftar Status Sinkronisasi Kunjungan --}}
        <div class="klinika-card overflow-hidden">
            <div class="px-5 py-4 border-b klinika-border">
                <h4 class="font-semibold text-sm" style="color:var(--klinika-text)">Status Sinkronisasi Kunjungan</h4>
                <p class="text-xs klinika-muted mt-0.5">20 kunjungan terbaru milik {{ $clinic->name }}. Klik Kirim Ulang (Retry) jika NIK pasien baru dilengkapi atau koneksi sempat terganggu.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 border-b klinika-border text-slate-600">
                        <tr>
                            <th class="px-4 py-3">Kunjungan</th>
                            <th class="px-4 py-3">Pasien</th>
                            <th class="px-4 py-3">Poli</th>
                            <th class="px-4 py-3">Status SATUSEHAT</th>
                            <th class="px-4 py-3">Resource</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($visitRows as $row)
                        <tr>
                            <td class="px-4 py-3 font-mono font-semibold">{{ $row['visit']->visit_number }}</td>
                            <td class="px-4 py-3">{{ $row['visit']->patient?->name ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $row['visit']->poli?->name ?? '—' }}</td>
                            <td class="px-4 py-3">
                                @if($row['state'])
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $row['state'] === 'Terkirim' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $row['state'] }}</span>
                                @else
                                    <span class="klinika-muted">Nonaktif</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 klinika-muted">
                                <span class="text-emerald-700">{{ $row['synced'] }} terkirim</span> •
                                <span class="text-amber-700">{{ $row['pending'] }} menunggu</span> •
                                <span class="text-rose-700">{{ $row['failed'] }} gagal</span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if($clinic->isSatusehatEnabled() && ($row['state'] !== 'Terkirim' || $row['pending'] || $row['failed']))
                                <form method="POST" action="{{ route('admin.satusehat.retry-visit', $row['visit']) }}">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-1 rounded border text-[11px] font-semibold hover:bg-slate-50 cursor-pointer" style="border-color:var(--klinika-border)">
                                        Kirim Ulang (Retry)
                                    </button>
                                </form>
                                @elseif($row['state'] === 'Terkirim')
                                    <span class="text-emerald-700 font-medium">Selesai</span>
                                @else
                                    <span class="klinika-muted">—</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center klinika-muted">Belum ada kunjungan di klinik ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Log Resource FHIR --}}
        <div class="klinika-card overflow-hidden">
            <div class="px-5 py-4 border-b klinika-border flex flex-wrap items-center justify-between gap-3">
                <h4 class="font-semibold text-sm" style="color:var(--klinika-text)">Log Pengiriman FHIR R4</h4>
                <form method="GET" class="flex items-center gap-2 text-xs">
                    <select name="resource" onchange="this.form.submit()" class="px-2.5 py-1.5 rounded border klinika-border bg-white">
                        <option value="">Semua Resource</option>
                        @foreach(['Patient','Practitioner','Location','Encounter','Condition','Observation','Procedure','Medication','MedicationRequest','MedicationDispense'] as $r)
                            <option value="{{ $r }}" @selected($resource === $r)>{{ $r }}</option>
                        @endforeach
                    </select>
                    <select name="status" onchange="this.form.submit()" class="px-2.5 py-1.5 rounded border klinika-border bg-white">
                        <option value="">Semua Status</option>
                        @foreach(['synced','pending','failed'] as $st)
                            <option value="{{ $st }}" @selected($status === $st)>{{ ucfirst($st) }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 border-b klinika-border text-slate-600">
                        <tr>
                            <th class="px-4 py-3">Waktu</th>
                            <th class="px-4 py-3">Resource</th>
                            <th class="px-4 py-3">ID SATUSEHAT</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Detail / Error</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($logs as $log)
                        <tr>
                            <td class="px-4 py-3 whitespace-nowrap klinika-muted">{{ $log->updated_at?->format('d/m/Y H:i') }}</td>
                            <td class="px-4 py-3 font-mono font-semibold">{{ $log->resource_type }} <span class="klinika-muted font-normal">#{{ $log->local_id }}</span></td>
                            <td class="px-4 py-3 font-mono text-[11px]">{{ $log->satusehat_id ?? '—' }}</td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $log->status === 'synced' ? 'bg-emerald-100 text-emerald-800' : ($log->status === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') }}">
                                    {{ strtoupper($log->status) }} ({{ $log->attempts }}x)
                                </span>
                            </td>
                            <td class="px-4 py-3 max-w-sm">
                                @if($log->error_message)
                                    <p class="text-rose-700 truncate" title="{{ $log->error_message }}">{{ $log->error_message }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if($log->status !== 'synced' && $clinic->isSatusehatEnabled())
                                <form method="POST" action="{{ route('admin.satusehat.retry', $log) }}">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-1 rounded border text-[11px] font-semibold hover:bg-slate-50 cursor-pointer" style="border-color:var(--klinika-border)">
                                        Kirim Ulang
                                    </button>
                                </form>
                                @elseif($log->status === 'synced')
                                    <span class="text-emerald-700 font-medium">Selesai</span>
                                @else
                                    <span class="klinika-muted">—</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center klinika-muted">Belum ada log sinkronisasi untuk klinik ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($logs->hasPages())
            <div class="px-5 py-3 border-t klinika-border">{{ $logs->links() }}</div>
            @endif
        </div>
    </div>

    <div class="flex items-center gap-4 text-[11px] klinika-muted border-t pt-4" style="border-color:var(--klinika-border)">
        <span>Data simulasi • Bukan data pasien nyata</span>
        <span>|</span>
        <span>Klinika RME • Kredensial Terenkripsi per Klinik</span>
    </div>

</div>

@push('scripts')
<script>
function toggleCredentialRequirement(mode) {
    const reqBadges = document.querySelectorAll('.cred-req');
    reqBadges.forEach(el => {
        if (mode === 'disabled') {
            el.classList.add('hidden');
        } else {
            el.classList.remove('hidden');
        }
    });
}
</script>
@endpush
@endsection
