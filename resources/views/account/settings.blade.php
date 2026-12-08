@extends('layouts.app')

@section('title', 'Pengaturan Akun')
@section('page-title', 'Pengaturan Akun')

@section('breadcrumb')
    <a href="{{ route('dashboard') }}" class="hover:opacity-80" style="color:var(--klinika-primary)">Beranda</a>
    <span>/</span>
    <span style="color:var(--klinika-text)">Pengaturan akun</span>
@endsection

@section('content')
<div class="space-y-5">

    <div>
        <h2 class="text-2xl font-bold tracking-tight" style="color:var(--klinika-text)">Pengaturan akun</h2>
        <p class="text-sm klinika-muted mt-1">
            Perbarui kata sandi Anda secara langsung atau kirim tautan reset sekali pakai ke email terdaftar.
        </p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

        {{-- LEFT COLUMN: Ganti password & Reset via email --}}
        <div class="lg:col-span-7 space-y-5">

            {{-- Form ubah kata sandi langsung --}}
            <div class="klinika-card p-6 space-y-4">
                <div>
                    <h3 class="font-bold text-sm" style="color:var(--klinika-text)">Ubah kata sandi</h3>
                    <p class="text-xs klinika-muted mt-0.5">Masukkan kata sandi saat ini (atau sandi awal dari email aktivasi) lalu buat kata sandi baru minimal 8 karakter.</p>
                </div>

                <form method="POST" action="{{ route('account.password.update') }}" class="space-y-4">
                    @csrf

                    <div>
                        <label for="current_password" class="block text-xs font-semibold mb-1.5" style="color:var(--klinika-text)">
                            Kata sandi saat ini <span class="text-rose-500">*</span>
                        </label>
                        <input type="password" id="current_password" name="current_password" required autocomplete="current-password"
                               class="w-full px-3.5 py-2.5 rounded-md border text-sm outline-none"
                               style="border-color:var(--klinika-border);background:#F4F7F8;color:var(--klinika-text)">
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="password" class="block text-xs font-semibold mb-1.5" style="color:var(--klinika-text)">
                                Kata sandi baru <span class="text-rose-500">*</span>
                            </label>
                            <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password"
                                   class="w-full px-3.5 py-2.5 rounded-md border text-sm outline-none"
                                   style="border-color:var(--klinika-border);background:#F4F7F8;color:var(--klinika-text)">
                        </div>
                        <div>
                            <label for="password_confirmation" class="block text-xs font-semibold mb-1.5" style="color:var(--klinika-text)">
                                Konfirmasi kata sandi baru <span class="text-rose-500">*</span>
                            </label>
                            <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" autocomplete="new-password"
                                   class="w-full px-3.5 py-2.5 rounded-md border text-sm outline-none"
                                   style="border-color:var(--klinika-border);background:#F4F7F8;color:var(--klinika-text)">
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit"
                                class="px-5 py-2.5 rounded-md text-white text-sm font-medium klinika-primary transition-colors cursor-pointer">
                            Simpan kata sandi baru
                        </button>
                    </div>
                </form>
            </div>

            {{-- Form kirim tautan reset melalui email --}}
            <div class="klinika-card p-6 space-y-4">
                <div>
                    <h3 class="font-bold text-sm" style="color:var(--klinika-text)">Reset kata sandi melalui email</h3>
                    <p class="text-xs klinika-muted mt-0.5">
                        Kirim tautan reset sekali pakai (berlaku 60 menit) ke <strong>{{ $user->email }}</strong>. Setelah reset melalui tautan berhasil, seluruh sesi login aktif akan dicabut.
                    </p>
                </div>

                <form method="POST" action="{{ route('account.password.email') }}">
                    @csrf
                    <button type="submit"
                            class="px-5 py-2.5 rounded-md border text-sm font-medium bg-white hover:bg-slate-50 transition-colors cursor-pointer"
                            style="border-color:var(--klinika-primary);color:var(--klinika-primary)">
                        Kirim tautan reset ke email
                    </button>
                </form>
            </div>

        </div>

        {{-- RIGHT COLUMN: Info akun --}}
        <div class="lg:col-span-5">
            <div class="klinika-card p-6 space-y-4">
                <h3 class="font-bold text-sm" style="color:var(--klinika-text)">Informasi akun</h3>

                <div class="space-y-3 text-xs">
                    <div>
                        <span class="klinika-muted block">Nama lengkap</span>
                        <span class="font-semibold" style="color:var(--klinika-text)">{{ $user->name }}</span>
                    </div>
                    <div>
                        <span class="klinika-muted block">Email</span>
                        <span class="font-semibold" style="color:var(--klinika-primary)">{{ $user->email }}</span>
                    </div>
                    <div>
                        <span class="klinika-muted block">Role</span>
                        <span class="font-semibold" style="color:var(--klinika-text)">{{ $user->roleLabel() }}</span>
                    </div>
                    <div>
                        <span class="klinika-muted block">Klinik penempatan</span>
                        <span class="font-semibold" style="color:var(--klinika-text)">{{ $user->clinicLabel() }}</span>
                    </div>
                    <div>
                        <span class="klinika-muted block">Status kata sandi</span>
                        @if ($user->password_changed_at)
                            <span class="font-semibold text-emerald-700">Diperbarui pada {{ $user->password_changed_at->timezone(config('app.timezone'))->format('d M Y H:i') }} WIB</span>
                        @else
                            <span class="font-semibold text-amber-700">Masih kata sandi awal — disarankan segera diganti</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>

    </div>

</div>
@endsection
