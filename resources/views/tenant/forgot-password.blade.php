@extends('layouts.tenant-guest')

@section('title', 'Lupa kata sandi')
@section('heading', 'Lupa kata sandi')

@section('content')
    <p class="muted">Reset lewat email hanya untuk akun yang punya email. Akun tanpa email direset oleh admin tenant.</p>

    @if ($errors->any())
        <div class="alert" role="alert">{{ $errors->first() }}</div>
    @endif

    @if (session('status'))
        <div class="status" role="status">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('tenant.password.email', $tenant) }}">
        @csrf
        <div class="field">
            <label for="login">Username atau email</label>
            <input id="login" name="login" type="text" value="{{ old('login') }}" autocomplete="username" autofocus required>
        </div>
        <button type="submit">Kirim tautan reset</button>
    </form>
    <div class="links">
        <a href="{{ route('tenant.login', $tenant) }}">Kembali masuk</a>
    </div>
@endsection
