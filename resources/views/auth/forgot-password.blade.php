<!DOCTYPE html>
<html lang="id" class="h-full" style="background-color:#F4F7F8">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Kata Sandi — Klinika</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-full flex items-center justify-center p-6" style="background-color:#F4F7F8;color:#182B35">
    <div class="w-full max-w-md bg-white border rounded-xl p-6 space-y-5" style="border-color:#DFE7EA">
        <div>
            <p class="text-sm font-bold" style="color:#087F83">+ Klinika</p>
            <h1 class="text-xl font-bold mt-2">Lupa kata sandi</h1>
            <p class="text-xs mt-1" style="color:#627680">
                Masukkan email akun aktif Anda. Kami akan mengirimkan tautan reset kata sandi yang berlaku 60 menit.
            </p>
        </div>

        @if (session('success'))
            <div class="p-3 rounded-lg border text-xs font-medium" style="background:#ECFDF5;border-color:#A7F3D0;color:#065F46">
                {{ session('success') }}
            </div>
        @endif

        @if (session('error'))
            <div class="p-3 rounded-lg border text-xs font-medium" style="background:#FFF1F2;border-color:#FECDD3;color:#9F1239">
                {{ session('error') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="p-3 rounded-lg border text-xs font-medium" style="background:#FFF1F2;border-color:#FECDD3;color:#9F1239">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
            @csrf

            <div>
                <label for="email" class="block text-xs font-semibold mb-1.5">Email <span class="text-rose-500">*</span></label>
                <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus
                       placeholder="nama@klinika.id"
                       class="w-full px-3.5 py-2.5 rounded-md border text-sm outline-none"
                       style="border-color:#DFE7EA;background:#F4F7F8">
            </div>

            <button type="submit"
                    class="w-full py-2.5 rounded-md text-white text-sm font-semibold cursor-pointer"
                    style="background-color:#087F83">
                Kirim tautan reset
            </button>
        </form>

        <div class="pt-2 border-t text-center" style="border-color:#DFE7EA">
            <a href="{{ route('login') }}" class="text-xs font-semibold hover:underline" style="color:#087F83">
                Kembali ke halaman login
            </a>
        </div>
    </div>
</body>
</html>
