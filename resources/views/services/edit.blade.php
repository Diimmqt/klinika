@extends('layouts.app')

@section('title', 'Edit Tarif Layanan - ' . $service->name)
@section('page-title', 'Edit tarif layanan')

@section('breadcrumb')
    <span class="klinika-muted">Admin Klinik</span>
    <span class="mx-1">/</span>
    <a href="{{ route('services.index') }}" class="hover:underline klinika-primary-text">Tarif layanan</a>
    <span class="mx-1">/</span>
    <span style="color:var(--klinika-text)">Edit</span>
@endsection

@section('content')
<div class="space-y-6">
    <div>
        <h2 class="text-xl font-bold" style="color:var(--klinika-text)">Edit Tarif Layanan</h2>
        <p class="text-sm klinika-muted mt-0.5">Perbarui tarif layanan untuk kunjungan baru tanpa mengubah invoice yang sudah lunas.</p>
    </div>

    <div class="klinika-card p-6">
        <form method="POST" action="{{ route('services.update', $service) }}" class="space-y-5">
            @csrf
            @method('PUT')
            @include('services._form')
        </form>
    </div>
</div>
@endsection
