@extends('layouts.app')

@section('title', 'Resep ' . $rx)
@section('page-title', 'Resep ' . $rx)

@section('breadcrumb')
    <a href="{{ route('apoteker.index') }}" class="hover:underline klinika-primary-text">Beranda</a>
    <span class="mx-1">/</span>
    <a href="{{ route('apoteker.resep.index') }}" class="hover:underline klinika-primary-text">Daftar resep</a>
    <span class="mx-1">/</span>
    <span>{{ $rx }}</span>
@endsection

@section('content')
<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-bold" style="color:var(--klinika-text)">Resep {{ $rx }}</h2>
            <p class="text-sm klinika-muted mt-0.5">
                RME final {{ !empty($exam['examined_at']) ? \Carbon\Carbon::parse($exam['examined_at'])->format('H.i') : '—' }}
                &bull; {{ $exam['doctor_name'] ?? $visit->practitioner?->name ?? 'Dokter Pemeriksa' }}
                &bull; Petugas: {{ auth()->user()?->name ?? 'Apoteker' }}
            </p>
        </div>
        <a href="{{ route('apoteker.resep.index') }}"
           class="px-4 py-2 rounded-lg border klinika-border bg-white text-sm font-medium klinika-muted hover:bg-gray-50 transition-colors shrink-0">
            &larr; Daftar resep
        </a>
    </div>

    {{-- Patient Card --}}
    <div class="bg-white rounded-xl border klinika-border p-5 space-y-3">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h3 class="text-lg font-bold" style="color:var(--klinika-text)">{{ $visit->patient?->name ?? '—' }}</h3>
                <p class="text-xs klinika-muted mt-0.5">
                    {{ $visit->patient?->medical_record_number ?? '—' }}
                    &bull; {{ $visit->patient?->gender_label ?? '—' }}
                    &bull; {{ $visit->patient?->birth_date?->translatedFormat('j F Y') ?? '—' }} ({{ $visit->patient?->age ?? '-' }} tahun)
                    &bull; NIK {{ $visit->patient?->nik ?: '—' }}
                </p>
            </div>
            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold border border-teal-200 bg-teal-50 text-teal-800 self-start sm:self-center">
                {{ $visit->pharmacy_status }}
            </span>
        </div>
        <div class="pt-3 border-t klinika-border flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs">
            <span class="klinika-muted">
                {{ $visit->visit_number }} &bull; {{ $visit->visit_date?->translatedFormat('j M Y') }}
                | {{ $visit->poli?->name ?? '—' }}
                | {{ $exam['doctor_name'] ?? $visit->practitioner?->name ?? '—' }}
                | {{ $visit->queue?->queue_code ?? '—' }}
            </span>
            <a href="{{ route('visits.show', $visit) }}" class="font-semibold klinika-primary-text hover:underline shrink-0">
                Lihat kunjungan &rarr;
            </a>
        </div>
    </div>

    {{-- Status Badges Row --}}
    <div class="flex items-center gap-2.5 flex-wrap text-xs">
        <span class="px-3 py-1 rounded-full font-medium border border-teal-200 bg-teal-50 text-teal-800">
            RME: final
        </span>
        <span class="px-3 py-1 rounded-full font-medium border border-teal-200 bg-teal-50 text-teal-800">
            Resep: {{ strtolower($visit->pharmacy_status) }}
        </span>
        <span class="px-3 py-1 rounded-full font-medium border border-gray-200 bg-white text-gray-600">
            Penyerahan: {{ $visit->medication_dispensed_at ? $visit->medication_dispensed_at->format('d/m/Y H.i') : 'belum dicatat' }}
        </span>
    </div>

    {{-- Item Resep Dokter Card --}}
    <div class="bg-white rounded-xl border klinika-border overflow-hidden">
        <div class="p-5 border-b klinika-border">
            <h3 class="font-bold text-base" style="color:var(--klinika-text)">Item resep dari dokter &bull; hanya-baca</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-gray-50/60 border-b klinika-border text-left">
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Obat / kekuatan</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Jumlah</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Aturan pakai</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Frekuensi</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Harga</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Subtotal</th>
                    </tr>
                </thead>
                <tbody class="divide-y klinika-border">
                    @foreach ($items as $item)
                        <tr class="hover:bg-gray-50/50 transition-colors">
                            <td class="py-3.5 px-5 font-semibold" style="color:var(--klinika-text)">
                                {{ $item['medicine_name'] }}
                                @if ($item['kfa_code'] !== '')
                                    <div class="text-[11px] font-mono klinika-muted">KFA {{ $item['kfa_code'] }}</div>
                                @endif
                            </td>
                            <td class="py-3.5 px-5 klinika-muted">{{ $item['quantity'] }}</td>
                            <td class="py-3.5 px-5">
                                <div class="text-gray-800">{{ $item['dose'] }}</div>
                                <div class="text-xs klinika-muted">{{ $item['instruction'] }}</div>
                            </td>
                            <td class="py-3.5 px-5 klinika-muted">{{ $item['frequency'] }}</td>
                            <td class="py-3.5 px-5 klinika-muted">Rp{{ number_format($item['price'], 0, ',', '.') }}</td>
                            <td class="py-3.5 px-5 font-semibold" style="color:var(--klinika-teal)">Rp{{ number_format($item['subtotal'], 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3.5 border-t klinika-border text-sm klinika-muted">
            Estimasi total obat: <strong class="font-bold text-gray-900">Rp{{ number_format($totalMedicinePrice, 0, ',', '.') }}</strong>
        </div>
    </div>

    {{-- Batch dan Kesiapan Obat Card --}}
    <div class="bg-white rounded-xl border klinika-border overflow-hidden">
        <div class="p-5 border-b klinika-border">
            <h3 class="font-bold text-base" style="color:var(--klinika-text)">Batch dan kesiapan obat</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-gray-50/60 border-b klinika-border text-left">
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Obat</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Batch</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Kedaluwarsa</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Stok tersedia</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Jumlah disiapkan</th>
                        <th class="py-3 px-5 text-xs font-semibold klinika-muted">Kesiapan</th>
                    </tr>
                </thead>
                <tbody class="divide-y klinika-border">
                    @foreach ($batches as $b)
                        <tr class="hover:bg-gray-50/50 transition-colors">
                            <td class="py-3.5 px-5 font-semibold" style="color:var(--klinika-text)">{{ $b['medicine_name'] }}</td>
                            <td class="py-3.5 px-5 klinika-muted">{{ $b['batch_number'] }}</td>
                            <td class="py-3.5 px-5 klinika-muted">{{ $b['expiry_date'] }}</td>
                            <td class="py-3.5 px-5 klinika-muted">{{ $b['available'] }}</td>
                            <td class="py-3.5 px-5 klinika-muted">{{ $b['needed'] }}</td>
                            <td class="py-3.5 px-5 font-semibold" style="color:{{ $b['is_ready'] ? 'var(--klinika-teal)' : '#c2410c' }}">
                                {{ $b['ready'] }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- 2-col Catatan & Linimasa --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div class="bg-white rounded-xl border klinika-border p-5 space-y-3">
            <h3 class="font-bold text-base" style="color:var(--klinika-text)">Catatan apoteker</h3>
            <div>
                <label class="block text-xs font-semibold klinika-muted mb-1.5">Catatan penyerahan</label>
                <textarea id="pharmacist_notes_input" rows="4"
                    class="w-full border klinika-border rounded-lg p-3 text-sm focus:outline-none focus:border-teal-600 leading-relaxed"
                    style="color:var(--klinika-text)"
                    placeholder="Contoh: Resep diverifikasi; identitas dan aturan pakai dikonfirmasi ke pasien.">{{ $pharmacyData['notes'] ?? '' }}</textarea>
            </div>
        </div>

        <div class="bg-white rounded-xl border klinika-border p-5 space-y-3">
            <h3 class="font-bold text-base" style="color:var(--klinika-text)">Linimasa resep</h3>
            <div class="space-y-2 text-sm pt-1">
                @forelse ($timeline as $t)
                    <div class="flex items-center gap-2 text-gray-700">
                        <span class="font-medium">{{ $t['time'] }}</span>
                        <span class="klinika-muted">&bull;</span>
                        <span>{{ $t['label'] }}</span>
                    </div>
                @empty
                    <div class="text-xs klinika-muted">Belum ada catatan aktivitas farmasi.</div>
                @endforelse
                @if (! $visit->medication_dispensed_at)
                    <div class="text-xs klinika-muted italic pt-1">
                        Penyerahan: belum dicatat
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Notice Box & Action Buttons --}}
    @if (! $visit->medication_dispensed_at)
        <div class="rounded-xl border border-teal-200 bg-teal-50/70 p-4 flex items-start gap-3 text-sm">
            <span class="text-teal-600 font-bold shrink-0 mt-0.5">&#9432;</span>
            <div>
                <span class="font-semibold" style="color:var(--klinika-teal)">Catat penyerahan hanya setelah obat diterima pasien</span>
                <span class="klinika-muted ml-1">&mdash; Tindakan mengurangi stok obat terkait, menandai resep Diserahkan, dan memperbarui tagihan kasir.</span>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <form method="POST" action="{{ route('apoteker.resep.status', $visit) }}" class="inline">
                @csrf
                <input type="hidden" name="status" value="diracik">
                <input type="hidden" name="pharmacist_notes" class="synced-notes" value="{{ $pharmacyData['notes'] ?? '' }}">
                <button type="submit" class="px-4 py-2.5 rounded-lg border klinika-border bg-white text-sm font-semibold hover:bg-gray-50 transition-colors" style="color:var(--klinika-text)">
                    Tandai sedang diracik
                </button>
            </form>

            <form method="POST" action="{{ route('apoteker.resep.status', $visit) }}" class="inline">
                @csrf
                <input type="hidden" name="status" value="siap_diserahkan">
                <input type="hidden" name="pharmacist_notes" class="synced-notes" value="{{ $pharmacyData['notes'] ?? '' }}">
                <button type="submit" class="px-4 py-2.5 rounded-lg border klinika-border bg-white text-sm font-semibold hover:bg-gray-50 transition-colors" style="color:var(--klinika-text)">
                    Tandai siap diserahkan
                </button>
            </form>

            <form method="POST" action="{{ route('apoteker.dispense', $visit) }}" class="inline">
                @csrf
                <input type="hidden" name="pharmacist_notes" class="synced-notes" value="{{ $pharmacyData['notes'] ?? '' }}">
                <button type="submit" class="px-5 py-2.5 rounded-lg klinika-primary text-white text-sm font-semibold hover:opacity-90 transition-opacity">
                    Catat penyerahan obat
                </button>
            </form>

            <button type="button" onclick="window.print()" class="px-5 py-2.5 rounded-lg border klinika-border bg-white text-sm font-semibold klinika-muted hover:bg-gray-50 transition-colors">
                Cetak label obat
            </button>
        </div>
    @else
        <div class="flex flex-wrap items-center gap-3">
            <button type="button" onclick="window.print()" class="px-5 py-2.5 rounded-lg border klinika-border bg-white text-sm font-semibold klinika-muted hover:bg-gray-50 transition-colors">
                Cetak label obat
            </button>
            <a href="{{ route('apoteker.resep.index') }}" class="px-5 py-2.5 rounded-lg klinika-primary text-white text-sm font-semibold hover:opacity-90 transition-opacity">
                Kembali ke daftar resep
            </a>
        </div>
    @endif

</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const notesBox = document.getElementById('pharmacist_notes_input');
    const hiddenInputs = document.querySelectorAll('.synced-notes');
    if (notesBox && hiddenInputs.length > 0) {
        notesBox.addEventListener('input', function () {
            hiddenInputs.forEach(inp => inp.value = notesBox.value);
        });
    }
});
</script>
@endpush
