@extends('layouts.app')

@section('title', 'Penyusunan Tagihan')
@section('page-title', 'Invoice')

@section('breadcrumb')
    <a href="{{ route('dashboard') }}" class="hover:underline klinika-primary-text">Beranda</a>
    <span class="mx-1">/</span>
    <a href="{{ route('kasir.invoices') }}" class="hover:underline klinika-primary-text">Invoice</a>
    <span class="mx-1">/</span>
    <span>Penyusunan tagihan</span>
@endsection

@section('content')
<div class="space-y-5">

    {{-- Header & Tombol Kembali --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold" style="color:var(--klinika-text)">Penyusunan tagihan</h2>
            <p class="text-sm klinika-muted mt-0.5">
                Tinjau sumber layanan final dan obat yang diserahkan sebelum penerbitan otomatis.
            </p>
        </div>
        <div>
            <a href="{{ route('kasir.invoices') }}"
               class="inline-flex items-center justify-center px-4 py-2 rounded-lg border text-sm font-medium transition-colors hover:bg-gray-50 bg-white"
               style="border-color:var(--klinika-border);color:var(--klinika-text)">
                &larr; Daftar invoice
            </a>
        </div>
    </div>

    @if ($billingData)
        {{-- Kartu: Pilih kunjungan layak tagih --}}
        <div class="klinika-card p-5 space-y-4">
            <h3 class="font-semibold text-sm" style="color:var(--klinika-text)">Pilih kunjungan layak tagih</h3>

            <form method="GET" action="{{ route('kasir.billing.create') }}" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium klinika-muted mb-1">
                        Kunjungan &bull; Belum lunas
                    </label>
                    <select name="visit_id" onchange="this.form.submit()"
                            class="w-full px-3 py-2 text-xs rounded-lg border bg-white focus:outline-none focus:ring-1 focus:ring-[#087F83]"
                            style="border-color:var(--klinika-border)">
                        @foreach ($eligibleVisits as $ev)
                            <option value="{{ $ev->id }}" {{ $ev->id === $billingData['visit_id'] ? 'selected' : '' }}>
                                {{ $ev->visit_number }} &bull; {{ $ev->patient?->name }} &bull; {{ $ev->poli?->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium klinika-muted mb-1">
                        Penjamin
                    </label>
                    <input type="text"
                           value="{{ $billingData['insurance'] }}"
                           disabled
                           class="w-full px-3 py-2 text-xs rounded-lg border bg-gray-100 text-gray-700 cursor-not-allowed"
                           style="border-color:var(--klinika-border)">
                </div>
            </form>

            <div class="pt-3 border-t space-y-1 text-xs" style="border-color:var(--klinika-border)">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                    <p class="font-bold text-sm" style="color:var(--klinika-text)">
                        {{ $billingData['patient_name'] }} &bull; {{ $billingData['mrn'] }}
                    </p>
                    <span class="inline-flex items-center px-3 py-0.5 rounded-full text-xs font-semibold" style="background:#E6F7F7;color:#087F83">
                        Siap ditagih
                    </span>
                </div>
                <p class="klinika-muted">
                    {{ $billingData['date'] }} &bull; {{ $billingData['clinic'] }} &bull; Antrean {{ $billingData['queue_code'] }} &bull; Kasir: {{ $billingData['cashier'] }}
                </p>
            </div>
        </div>

        {{-- Layout Dua Kolom: Rincian (Kiri) & Ringkasan (Kanan) --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            {{-- Kolom Kiri: Layanan Final & Obat Diserahkan --}}
            <div class="lg:col-span-2 space-y-5">
                {{-- Tabel 1: Layanan dan tindakan final --}}
                <div class="klinika-card overflow-hidden">
                    <div class="p-4 border-b klinika-border">
                        <h3 class="font-semibold text-sm" style="color:var(--klinika-text)">Layanan dan tindakan final</h3>
                        <p class="text-xs klinika-muted mt-0.5">
                            Sumber: RME {{ $billingData['visit_number'] }}.
                        </p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr style="background:#F4F7F8">
                                    <th class="px-4 py-3 text-left text-xs font-semibold klinika-muted">Item layanan</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold klinika-muted">Jumlah</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold klinika-muted">Harga</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold klinika-muted">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y" style="border-color:var(--klinika-border)">
                                @foreach ($billingData['services'] as $srv)
                                    <tr class="hover:bg-gray-50 transition-colors">
                                        <td class="px-4 py-3 text-xs font-medium" style="color:var(--klinika-text)">
                                            {{ $srv['name'] }}
                                            @if(!empty($srv['is_cashier_added']))
                                                <span class="ml-1.5 px-1.5 py-0.5 rounded bg-teal-50 text-teal-700 text-[10px] font-semibold">Tambahan Kasir</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-xs" style="color:var(--klinika-text)">{{ $srv['qty'] }}</td>
                                        <td class="px-4 py-3 text-xs" style="color:var(--klinika-text)">{{ $srv['price'] }}</td>
                                        <td class="px-4 py-3 text-xs font-medium" style="color:var(--klinika-text)">
                                            <div class="flex items-center justify-between gap-2">
                                                <span>{{ $srv['subtotal'] }}</span>
                                                @if(!empty($srv['is_cashier_added']) && !empty($billingData['invoice_number']))
                                                    <form method="POST" action="{{ route('kasir.items.remove', [$billingData['invoice_number'], $srv['index']]) }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="text-[11px] font-medium text-rose-600 hover:underline cursor-pointer">
                                                            Hapus
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if(!empty($billingData['invoice_number']) && $availableServices->isNotEmpty())
                        <div class="p-4 border-t klinika-border bg-[#FAFCFC]">
                            <form method="POST" action="{{ route('kasir.items.add', $billingData['invoice_number']) }}" class="flex flex-col sm:flex-row sm:items-end gap-3">
                                @csrf
                                <div class="flex-1">
                                    <label for="billing_clinic_service_id" class="block text-[11px] font-semibold mb-1" style="color:var(--klinika-text)">
                                        Tambah layanan dari Master Tarif
                                    </label>
                                    <select id="billing_clinic_service_id" name="clinic_service_id" required
                                            class="w-full px-3 py-2 text-xs rounded-lg border bg-white focus:outline-none"
                                            style="border-color:var(--klinika-border);color:var(--klinika-text)">
                                        @foreach($availableServices as $srvOption)
                                            <option value="{{ $srvOption->id }}">{{ $srvOption->name }} — {{ $srvOption->formatted_price }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="w-full sm:w-20">
                                    <label for="billing_service_qty" class="block text-[11px] font-semibold mb-1" style="color:var(--klinika-text)">
                                        Qty
                                    </label>
                                    <input type="number" id="billing_service_qty" name="quantity" value="1" min="1" max="99"
                                           class="w-full px-3 py-2 text-xs rounded-lg border bg-white focus:outline-none"
                                           style="border-color:var(--klinika-border);color:var(--klinika-text)">
                                </div>
                                <button type="submit"
                                        class="px-4 py-2 rounded-lg klinika-primary text-white text-xs font-semibold hover:opacity-90 transition-opacity cursor-pointer shrink-0">
                                    + Tambah layanan
                                </button>
                            </form>
                            <p class="text-[11px] klinika-muted mt-1.5">
                                Harga satuan terkunci mengikuti Master Tarif Layanan yang diatur Admin Klinik.
                            </p>
                        </div>
                    @endif
                </div>

                {{-- Tabel 2: Obat --}}
                <div class="klinika-card overflow-hidden">
                    <div class="p-4 border-b klinika-border">
                        <h3 class="font-semibold text-sm" style="color:var(--klinika-text)">Obat yang diserahkan</h3>
                        <p class="text-xs klinika-muted mt-0.5">
                            Sumber: {{ $billingData['rx_number'] }} &bull; {{ $billingData['dispensed'] ? 'Penyerahan tercatat' : 'Dari resep dokter' }}.
                        </p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr style="background:#F4F7F8">
                                    <th class="px-4 py-3 text-left text-xs font-semibold klinika-muted">Obat</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold klinika-muted">Jumlah</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold klinika-muted">Harga</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold klinika-muted">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y" style="border-color:var(--klinika-border)">
                                @forelse ($billingData['medicines'] as $med)
                                    <tr class="hover:bg-gray-50 transition-colors">
                                        <td class="px-4 py-3 text-xs font-medium" style="color:var(--klinika-text)">{{ $med['name'] }}</td>
                                        <td class="px-4 py-3 text-xs" style="color:var(--klinika-text)">{{ $med['qty'] }}</td>
                                        <td class="px-4 py-3 text-xs" style="color:var(--klinika-text)">{{ $med['price'] }}</td>
                                        <td class="px-4 py-3 text-xs font-medium" style="color:var(--klinika-text)">{{ $med['subtotal'] }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-4 py-6 text-center text-xs klinika-muted">Tidak ada item obat pada kunjungan ini.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Kolom Kanan: Ringkasan Penyusunan & Pemeriksaan Penerbitan --}}
            <div class="lg:col-span-1 space-y-5">
                <div class="klinika-card p-5 space-y-4">
                    <h3 class="font-semibold text-sm" style="color:var(--klinika-text)">Ringkasan penyusunan</h3>

                    <div class="space-y-2 text-xs">
                        <div class="flex justify-between">
                            <span class="klinika-muted">Subtotal layanan</span>
                            <span class="font-medium" style="color:var(--klinika-text)">{{ $billingData['services_subtotal'] }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="klinika-muted">Subtotal obat</span>
                            <span class="font-medium" style="color:var(--klinika-text)">{{ $billingData['medicines_subtotal'] }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="klinika-muted">Diskon</span>
                            <span class="font-medium" style="color:var(--klinika-text)">{{ $billingData['discount'] }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="klinika-muted">Pajak</span>
                            <span class="font-medium" style="color:var(--klinika-text)">{{ $billingData['tax'] }}</span>
                        </div>
                        <div class="pt-3 border-t" style="border-color:var(--klinika-border)">
                            <p class="text-xs klinika-muted">Total disiapkan</p>
                            <p class="text-2xl font-bold mt-1" style="color:var(--klinika-text)">{{ $billingData['total'] }}</p>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('kasir.billing.store') }}" class="pt-3 border-t space-y-2" style="border-color:var(--klinika-border)">
                        @csrf
                        <input type="hidden" name="visit_id" value="{{ $billingData['visit_id'] }}">
                        <button type="submit"
                                class="w-full inline-flex items-center justify-center px-4 py-2.5 rounded-lg text-sm font-semibold text-white transition-opacity hover:opacity-90 klinika-primary">
                            Simpan penyusunan
                        </button>
                        <a href="{{ route('kasir.invoices') }}"
                           class="w-full inline-flex items-center justify-center px-4 py-2 rounded-lg border text-sm font-medium hover:bg-gray-50 bg-white"
                           style="border-color:var(--klinika-border);color:var(--klinika-text)">
                            Batal
                        </a>
                    </form>
                </div>

                <div class="klinika-card p-5 space-y-3">
                    <h3 class="font-semibold text-sm" style="color:var(--klinika-text)">Pemeriksaan penerbitan</h3>
                    <div class="space-y-2 text-xs">
                        <div class="flex items-center gap-2">
                            <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                            </svg>
                            <span style="color:var(--klinika-text)">Layanan dan tindakan final</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                            </svg>
                            <span style="color:var(--klinika-text)">{{ $billingData['dispensed'] ? 'Penyerahan obat tercatat' : 'Resep RME terhubung' }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @else
        <div class="klinika-card p-8 text-center text-sm klinika-muted">
            Belum ada kunjungan selesai yang menunggu penyusunan tagihan di klinik ini.
        </div>
    @endif

</div>
@endsection
