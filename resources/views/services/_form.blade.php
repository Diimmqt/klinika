@php
    $isEdit = isset($service);
    $defaultCode = old('code', $service->code ?? ($suggestedCode ?? 'SRV-001'));
    $defaultPrice = old('price', $isEdit ? $service->dot_price : '');
@endphp

<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    <div>
        <label for="code" class="block text-xs font-semibold mb-1.5" style="color:var(--klinika-text)">
            Kode layanan <span class="text-rose-500">*</span>
        </label>
        <input type="text"
               id="code"
               name="code"
               value="{{ $defaultCode }}"
               placeholder="Contoh: SRV-010"
               required
               class="w-full px-3.5 py-2.5 rounded-lg border klinika-border text-sm font-mono uppercase bg-white focus:outline-none"
               style="color:var(--klinika-text)">
        @error('code')
            <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
        @else
            <p class="text-[11px] klinika-muted mt-1">Kode unik layanan di klinik ini (huruf kapital, angka, tanda hubung).</p>
        @enderror
    </div>

    <div>
        <label for="name" class="block text-xs font-semibold mb-1.5" style="color:var(--klinika-text)">
            Nama layanan <span class="text-rose-500">*</span>
        </label>
        <input type="text"
               id="name"
               name="name"
               value="{{ old('name', $service->name ?? '') }}"
               placeholder="Contoh: Konsultasi Medis & KIE"
               required
               class="w-full px-3.5 py-2.5 rounded-lg border klinika-border text-sm bg-white focus:outline-none"
               style="color:var(--klinika-text)">
        @error('name')
            <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
        @enderror
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
    <div>
        <label for="category" class="block text-xs font-semibold mb-1.5" style="color:var(--klinika-text)">
            Kategori layanan <span class="text-rose-500">*</span>
        </label>
        <select id="category"
                name="category"
                required
                class="w-full px-3.5 py-2.5 rounded-lg border klinika-border text-sm bg-white focus:outline-none"
                style="color:var(--klinika-text)">
            @foreach($categories as $value => $label)
                <option value="{{ $value }}" @selected(old('category', $service->category ?? 'Tindakan Medis') === $value)>
                    {{ $label }}
                </option>
            @endforeach
        </select>
        @error('category')
            <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="icd9_code" class="block text-xs font-semibold mb-1.5" style="color:var(--klinika-text)">
            Kode ICD-9-CM (Opsional)
        </label>
        <input type="text"
               id="icd9_code"
               name="icd9_code"
               value="{{ old('icd9_code', $service->icd9_code ?? '') }}"
               placeholder="Contoh: 89.03"
               class="w-full px-3.5 py-2.5 rounded-lg border klinika-border text-sm font-mono bg-white focus:outline-none"
               style="color:var(--klinika-text)">
        @error('icd9_code')
            <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="price" class="block text-xs font-semibold mb-1.5" style="color:var(--klinika-text)">
            Harga tarif <span class="text-rose-500">*</span>
        </label>
        <div class="relative">
            <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-sm font-semibold klinika-muted select-none">Rp</span>
            <input type="text"
                   id="price"
                   name="price"
                   data-rupiah-input
                   inputmode="numeric"
                   autocomplete="off"
                   value="{{ $defaultPrice }}"
                   placeholder="80.000"
                   required
                   class="w-full pl-10 pr-3.5 py-2.5 rounded-lg border klinika-border text-sm font-semibold font-mono bg-white focus:outline-none"
                   style="color:var(--klinika-text)">
        </div>
        @error('price')
            <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
        @else
            <p class="text-[11px] klinika-muted mt-1">Angka otomatis diformat dengan titik pemisah ribuan (contoh: 80.000).</p>
        @enderror
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
    <div class="md:col-span-2">
        <label for="description" class="block text-xs font-semibold mb-1.5" style="color:var(--klinika-text)">
            Keterangan singkat (Opsional)
        </label>
        <input type="text"
               id="description"
               name="description"
               value="{{ old('description', $service->description ?? '') }}"
               placeholder="Deskripsi singkat cakupan layanan"
               class="w-full px-3.5 py-2.5 rounded-lg border klinika-border text-sm bg-white focus:outline-none"
               style="color:var(--klinika-text)">
        @error('description')
            <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="is_active" class="block text-xs font-semibold mb-1.5" style="color:var(--klinika-text)">
            Status layanan <span class="text-rose-500">*</span>
        </label>
        @php
            $activeValue = (string) old('is_active', $isEdit ? ($service->is_active ? '1' : '0') : '1');
        @endphp
        <select id="is_active"
                name="is_active"
                class="w-full px-3.5 py-2.5 rounded-lg border klinika-border text-sm bg-white focus:outline-none"
                style="color:var(--klinika-text)">
            <option value="1" @selected($activeValue === '1')>Aktif</option>
            <option value="0" @selected($activeValue === '0')>Nonaktif</option>
        </select>
        @error('is_active')
            <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
        @enderror
    </div>
</div>

<div class="pt-3 border-t klinika-border flex flex-wrap items-center justify-between gap-3">
    <span class="text-xs klinika-muted">* Wajib diisi</span>
    <div class="flex items-center gap-3">
        <a href="{{ route('services.index') }}"
           class="px-5 py-2.5 rounded-lg border klinika-border text-xs font-semibold hover:bg-slate-50 transition-colors"
           style="color:var(--klinika-text)">
            Batal
        </a>
        <button type="submit"
                class="px-5 py-2.5 rounded-lg klinika-primary text-white text-xs font-semibold hover:opacity-90 transition-opacity cursor-pointer">
            {{ $isEdit ? 'Simpan perubahan tarif' : 'Simpan tarif layanan' }}
        </button>
    </div>
</div>
