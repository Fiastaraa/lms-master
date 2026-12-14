@extends('layouts.student')

@section('title', 'Kursus Saya')

@section('content')
    <section class="welcome-banner">
        <h1>Halo, {{ $user->name }}</h1>
        <p>Selamat datang di {{ $tenant->name }}. Pilih kursusmu di bawah ini untuk mulai belajar!</p>
    </section>

    <livewire:student.my-courses :tenant-id="$tenant->id" />
@endsection
