@extends('layouts.app')

@section('title', 'Tambah Tarif Layanan')
@section('page-title', 'Tambah tarif layanan')

@section('breadcrumb')
    <span class="klinika-muted">Admin Klinik</span>
    <span class="mx-1">/</span>
    <a href="{{ route('services.index') }}" class="hover:underline klinika-primary-text">Tarif layanan</a>
    <span class="mx-1">/</span>
    <span style="color:var(--klinika-text)">Tambah</span>
@endsection

@section('content')
<div class="space-y-6">
    <div>
        <h2 class="text-xl font-bold" style="color:var(--klinika-text)">Tambah Tarif Layanan</h2>
        <p class="text-sm klinika-muted mt-0.5">Tambahkan layanan baru beserta harga tarif resmi yang berlaku untuk klinik ini.</p>
    </div>

    <div class="klinika-card p-6">
        <form method="POST" action="{{ route('services.store') }}" class="space-y-5">
            @csrf
            @include('services._form')
        </form>
    </div>
</div>
@endsection
