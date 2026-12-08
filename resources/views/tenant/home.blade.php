@extends('layouts.tenant-guest')

@section('title', 'Beranda')
@section('heading')
    Halo, {{ $user->name }}
@endsection

@section('content')
    <p class="role">Role: {{ $roleLabel }}</p>
    <p class="muted">Anda sudah masuk ke {{ $tenant->name }}. Panel staf dan halaman siswa menyusul.</p>
    <form method="POST" action="{{ route('tenant.logout', $tenant) }}">
        @csrf
        <button type="submit">Keluar</button>
    </form>
@endsection
