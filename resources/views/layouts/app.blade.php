<!DOCTYPE html>
<html lang="id" class="h-full" style="background-color:#F4F7F8">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Klinika') - KLINIKA</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        :root {
            --klinika-bg: #F4F7F8;
            --klinika-border: #DFE7EA;
            --klinika-primary: #087F83;
            --klinika-text: #182B35;
            --klinika-muted: #627680;
            --klinika-warn-bg: #FFF5E4;
            --klinika-warn-text: #96611C;
        }
        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            color: var(--klinika-text);
            background-color: var(--klinika-bg);
        }
        .klinika-sidebar { width: 224px; border-color: var(--klinika-border); }
        .klinika-border { border-color: var(--klinika-border); }
        .klinika-primary { background-color: var(--klinika-primary); }
        .klinika-primary:hover { background-color: #066669; }
        .klinika-primary-text { color: var(--klinika-primary); }
        .klinika-muted { color: var(--klinika-muted); }
        .klinika-card { background: #fff; border: 1px solid var(--klinika-border); border-radius: 8px; }
        .klinika-nav-active { background-color: var(--klinika-primary); color: #fff; }
        .klinika-nav-idle { color: var(--klinika-muted); }
        .klinika-nav-idle:hover { background-color: #F4F7F8; color: var(--klinika-text); }
    </style>
</head>
<body class="h-full antialiased flex flex-col md:flex-row">

    <aside class="w-full md:w-56 klinika-sidebar bg-white border-r flex flex-col shrink-0">
        <div class="p-5 border-b klinika-border">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-lg klinika-primary flex items-center justify-center text-white font-bold text-lg">
                    +
                </div>
                <div>
                    <h1 class="font-bold text-base leading-tight" style="color:var(--klinika-text)">Klinika</h1>
                    <p class="text-xs klinika-muted">RME & Pelayanan</p>
                </div>
            </div>
        </div>

        @php
            $clinicOptions = \App\Models\User::clinicOptions();
            $activeClinicCode = \App\Models\User::activeClinicCode();
            $activeClinicInfo = $clinicOptions[$activeClinicCode] ?? reset($clinicOptions) ?: \App\Models\User::CLINICS['KSS-01'];
        @endphp
        <div class="px-4 py-3 border-b klinika-border">
            @if(auth()->check() && auth()->user()->hasRole('super_admin'))
                <form method="POST" action="{{ route('admin.switch-clinic') }}" class="space-y-1">
                    @csrf
                    <label for="sidebar-clinic-switcher" class="block text-[10px] font-semibold uppercase tracking-wider klinika-muted">Kelola Klinik</label>
                    <select id="sidebar-clinic-switcher" name="klinik_id" onchange="this.form.submit()"
                            class="w-full px-2 py-1.5 rounded border klinika-border text-xs font-semibold bg-slate-50 focus:outline-none cursor-pointer"
                            style="color:var(--klinika-text)">
                        @foreach($clinicOptions as $code => $info)
                            <option value="{{ $code }}" {{ $activeClinicCode === $code ? 'selected' : '' }}>
                                {{ $info['name'] }} ({{ $code }})
                            </option>
                        @endforeach
                    </select>
                </form>
            @else
                <p class="text-xs klinika-muted truncate">{{ $activeClinicInfo['name'] }}</p>
                <p class="text-xs font-semibold" style="color:var(--klinika-text)">{{ $activeClinicInfo['city'] }} • {{ $activeClinicCode }}</p>
            @endif
        </div>

        <nav class="flex-1 p-4 space-y-0.5 overflow-y-auto">
            @role('admin_klinik')
            <a href="{{ route('admin.operasional') }}"
               class="flex items-center gap-2 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('admin.operasional') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                @if(request()->routeIs('admin.operasional'))
                    <span class="text-sm font-bold leading-none"></span>
                @endif
                <span>Dashboard</span>
            </a>

            <a href="{{ route('patients.index') }}"
               class="flex items-center gap-2 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('patients.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                @if(request()->routeIs('patients.*'))
                    <span class="text-sm font-bold leading-none"></span>
                @endif
                <span>Data pasien</span>
            </a>

            <a href="{{ route('visits.index') }}"
               class="flex items-center gap-2 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('visits.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                @if(request()->routeIs('visits.*'))
                    <span class="text-sm font-bold leading-none"></span>
                @endif
                <span>Kunjungan</span>
            </a>

            <a href="{{ route('queues.index') }}"
               class="flex items-center gap-2 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('queues.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                @if(request()->routeIs('queues.*'))
                    <span class="text-sm font-bold leading-none"></span>
                @endif
                <span>Antrean</span>
            </a>

            <a href="{{ route('admin.master.poli') }}"
               class="flex items-center gap-2 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('admin.master.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                @if(request()->routeIs('admin.master.*'))
                    <span class="text-sm font-bold leading-none"></span>
                @endif
                <span>Master data</span>
            </a>

            <a href="{{ route('polis.index') }}"
               class="flex items-center gap-2 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('polis.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                @if(request()->routeIs('polis.*'))
                    <span class="text-sm font-bold leading-none"></span>
                @endif
                <span>Data poli</span>
            </a>

            <a href="{{ route('practitioners.index') }}"
               class="flex items-center gap-2 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('practitioners.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                @if(request()->routeIs('practitioners.*'))
                    <span class="text-sm font-bold leading-none"></span>
                @endif
                <span>Tenaga kesehatan</span>
            </a>

            <a href="{{ route('manajemen.index') }}"
               class="flex items-center gap-2 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('manajemen.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                @if(request()->routeIs('manajemen.*'))
                    <span class="text-sm font-bold leading-none"></span>
                @endif
                <span>Laporan</span>
            </a>

            <a href="{{ route('admin.users.index') }}"
               class="flex items-center gap-2 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('admin.users.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                @if(request()->routeIs('admin.users.*'))
                    <span class="text-sm font-bold leading-none"></span>
                @endif
                <span>Pengguna klinik</span>
            </a>

            <a href="{{ route('admin.satusehat.index') }}"
               class="flex items-center gap-2 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('admin.satusehat.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                @if(request()->routeIs('admin.satusehat.*'))
                    <span class="text-sm font-bold leading-none"></span>
                @endif
                <span>Integrasi SATUSEHAT</span>
            </a>
            @endrole

            @role('super_admin')
            <a href="{{ route('admin.dashboard') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('admin.dashboard') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                </svg>
                <span>Dashboard</span>
            </a>

            <a href="{{ route('admin.clinics.index') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('admin.clinics.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                </svg>
                <span>Kelola klinik</span>
            </a>

            <a href="{{ route('admin.users.index') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('admin.users.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                <span>Daftar akun</span>
            </a>

            <a href="{{ route('admin.roles.index') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('admin.roles.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                </svg>
                <span>Hak akses</span>
            </a>

            <a href="{{ route('admin.permissions.index') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('admin.permissions.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7"/>
                </svg>
                <span>Master data</span>
            </a>

            <a href="{{ route('admin.audits.index') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('admin.audits.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                </svg>
                <span>Audit aktivitas</span>
            </a>

            <a href="{{ route('admin.settings.index') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('admin.settings.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                <span>Pengaturan</span>
            </a>
            @endrole

            @role('pendaftaran')
            <a href="{{ route('pendaftaran.dashboard') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('pendaftaran.dashboard') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                </svg>
                <span>Dashboard</span>
            </a>

            <a href="{{ route('patients.index') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('patients.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                <span>Data pasien</span>
            </a>

            <a href="{{ route('visits.index') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('visits.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                </svg>
                <span>Kunjungan</span>
            </a>

            <a href="{{ route('queues.index') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('queues.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/>
                </svg>
                <span>Antrean</span>
            </a>
            @endrole

            @role('dokter')
            <a href="{{ route('dokter.index') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('dokter.index') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                </svg>
                <span>Dashboard Dokter</span>
            </a>

            <a href="{{ route('dokter.queue') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('dokter.queue') || request()->routeIs('dokter.examination') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                </svg>
                <span>Antrean Pemeriksaan</span>
            </a>
            @endrole

            @role('perawat')
            <a href="{{ route('perawat.index') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('perawat.index') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                </svg>
                <span>Dashboard</span>
            </a>

            <a href="{{ route('perawat.queue') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('perawat.queue') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/>
                </svg>
                <span>Antrean</span>
            </a>

            <a href="{{ route('perawat.index') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('perawat.examination') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                </svg>
                <span>Pemeriksaan awal</span>
            </a>

            <a href="{{ route('perawat.queue', ['status' => 'selesai']) }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors klinika-nav-idle">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span>Riwayat pemeriksaan</span>
            </a>
            @endrole

            @role('kasir')
            <a href="{{ route('kasir.index') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('kasir.index') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                </svg>
                <span>Dashboard</span>
            </a>

            <a href="{{ route('kasir.invoices') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('kasir.invoices*') || request()->routeIs('kasir.show') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <span>Invoice</span>
            </a>

            <a href="{{ route('kasir.invoices', ['status' => 'Belum dibayar']) }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('kasir.payment') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                </svg>
                <span>Pembayaran</span>
            </a>

            <a href="{{ route('kasir.rekap') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('kasir.rekap') || request()->routeIs('kasir.tutup-shift') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                </svg>
                <span>Rekap kas</span>
            </a>
            @endrole

            @role('apoteker')
            <a href="{{ route('apoteker.index') }}"
               class="flex items-center gap-2 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('apoteker.index') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                @if(request()->routeIs('apoteker.index'))
                    <span class="text-sm font-bold leading-none"></span>
                @endif
                <span>Dashboard</span>
            </a>
            <a href="{{ route('apoteker.resep.index') }}"
               class="flex items-center gap-2 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('apoteker.resep*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                @if(request()->routeIs('apoteker.resep*'))
                    <span class="text-sm font-bold leading-none"></span>
                @endif
                <span>Daftar resep</span>
            </a>
            <a href="{{ route('apoteker.obat.index') }}"
               class="flex items-center gap-2 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('apoteker.obat*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                @if(request()->routeIs('apoteker.obat*'))
                    <span class="text-sm font-bold leading-none"></span>
                @endif
                <span>Data obat</span>
            </a>
            <a href="{{ route('apoteker.stok.index') }}"
               class="flex items-center gap-2 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('apoteker.stok*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                @if(request()->routeIs('apoteker.stok*'))
                    <span class="text-sm font-bold leading-none"></span>
                @endif
                <span>Stok obat</span>
            </a>
            @endrole

            @if(!auth()->check() && (request()->routeIs('polis.*') || request()->routeIs('practitioners.*')))
            <a href="{{ route('polis.index') }}"
               class="flex items-center gap-2 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('polis.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                @if(request()->routeIs('polis.*'))
                    <span class="text-sm font-bold leading-none"></span>
                @endif
                <span>Data poli</span>
            </a>

            <a href="{{ route('practitioners.index') }}"
               class="flex items-center gap-2 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('practitioners.*') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                @if(request()->routeIs('practitioners.*'))
                    <span class="text-sm font-bold leading-none"></span>
                @endif
                <span>Tenaga kesehatan</span>
            </a>
            @endif

            @if(auth()->user()?->hasRole('manajemen') || (!auth()->check() && request()->is('manajemen*')))
            <a href="{{ route('manajemen.index') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('manajemen.index') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <span>Laporan Klinik</span>
            </a>

            <a href="{{ route('manajemen.visits') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('manajemen.visits') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 8v8m-4-5v5m-4-2v2m-2 4h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
                <span>Statistik Kunjungan</span>
            </a>

            <a href="{{ route('manajemen.transactions') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('manajemen.transactions') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span>Laporan Transaksi</span>
            </a>

            <a href="{{ route('manajemen.pharmacy') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('manajemen.pharmacy') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/>
                </svg>
                <span>Laporan Farmasi</span>
            </a>

            <a href="{{ route('manajemen.operations') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-md font-medium text-sm transition-colors {{ request()->routeIs('manajemen.operations') ? 'klinika-nav-active' : 'klinika-nav-idle' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>
                <span>Operasional Klinik</span>
            </a>
            @endif
        </nav>

        <div class="p-4 border-t klinika-border space-y-3" style="background-color:#F4F7F8">
            <div class="text-xs klinika-muted font-medium">AKSES: {{ auth()->user()?->hasRole('admin_klinik') ? 'Admin Klinik' : (auth()->user()?->hasRole('super_admin') ? 'Super Admin' : (auth()->user()?->hasRole('apoteker') ? 'Apoteker' : (auth()->user()?->getRoleNames()->first() ?? 'Pengguna'))) }}</div>
            @auth
            <a href="{{ route('account.settings') }}"
               class="flex items-center gap-2 px-2.5 py-2 rounded-md border text-xs font-semibold transition-colors {{ request()->routeIs('account.*') ? 'klinika-nav-active border-transparent' : 'bg-white klinika-border hover:bg-slate-50' }}"
               @unless(request()->routeIs('account.*')) style="color:var(--klinika-text)" @endunless>
                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                <span>Pengaturan akun</span>
            </a>
            @endauth
            <a href="#" class="block text-xs klinika-muted hover:opacity-80">Bantuan & panduan</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="text-xs font-medium" style="background:none;border:none;padding:0;cursor:pointer;color:var(--klinika-muted)">
                    Keluar dari aplikasi
                </button>
            </form>
        </div>
    </aside>

    <div class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <header class="bg-white border-b klinika-border px-6 py-3 flex items-center justify-between shrink-0">
            <div class="hidden sm:block">
                <span class="text-sm font-medium" style="color:var(--klinika-text)">{{ \Carbon\Carbon::now()->translatedFormat('l, j F Y') }}</span>
                <span class="text-xs klinika-muted"> • WIB</span>
            </div>
            <div class="flex items-center gap-4">
                {{-- Bell icon with badge --}}
                <button class="relative p-1 rounded-md klinika-nav-idle" style="color:var(--klinika-muted)" aria-label="Notifikasi">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                    </svg>
                    <span class="absolute top-0.5 right-0.5 w-4 h-4 rounded-full text-white flex items-center justify-center text-[9px] font-bold" style="background:var(--klinika-primary)">3</span>
                </button>
                {{-- User info --}}
                <div class="flex items-center gap-2 cursor-pointer">
                    <div class="text-right hidden sm:block">
                        <div class="text-xs font-semibold" style="color:var(--klinika-text)">{{ auth()->user()?->name ?? 'Pengguna' }}</div>
                        <div class="text-[11px] klinika-muted">{{ auth()->user()?->hasRole('admin_klinik') ? 'Admin Klinik' : (auth()->user()?->hasRole('super_admin') ? 'Super Admin' : (auth()->user()?->getRoleNames()->first() ?? 'Pengguna')) }}</div>
                    </div>
                    <svg class="w-3 h-3 klinika-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </div>
            </div>
        </header>

        <main class="flex-1 p-6 md:p-8">
            <div class="max-w-7xl mx-auto space-y-6">
                {{-- Breadcrumb --}}
                @hasSection('breadcrumb')
                <div class="flex items-center gap-1.5 text-xs klinika-muted -mt-2 mb-1">
                    @yield('breadcrumb')
                </div>
                @endif

                @if (session('success'))
                    <div class="p-4 rounded-lg border flex items-start gap-3" style="background:#ecfdf5;border-color:#a7f3d0;color:#065f46">
                        <svg class="w-5 h-5 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <div class="flex-1 text-sm font-medium">{{ session('success') }}</div>
                    </div>
                @endif

                @if (session('error'))
                    <div class="p-4 rounded-lg border flex items-start gap-3" style="background:#fff1f2;border-color:#fecdd3;color:#9f1239">
                        <svg class="w-5 h-5 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <div class="flex-1 text-sm font-medium">{{ session('error') }}</div>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="p-4 rounded-lg border" style="background:var(--klinika-warn-bg);border-color:#f5d9a8;color:var(--klinika-warn-text)">
                        <div class="flex items-center gap-2 font-semibold text-sm mb-1">
                            <span>Periksa kembali isian form Anda:</span>
                        </div>
                        <ul class="list-disc list-inside text-xs space-y-0.5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @yield('content')
            </div>
        </main>
    </div>

    @stack('scripts')
</body>
</html>
