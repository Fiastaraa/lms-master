@extends('layouts.tenant-guest')

@section('title', 'Masuk')
@section('heading', 'Masuk')

@section('content')
    @if ($errors->any())
        <div class="alert" role="alert">{{ $errors->first() }}</div>
    @endif

    @if (session('status'))
        <div class="status" role="status">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('tenant.login.store', $tenant) }}">
        @csrf
        <div class="field">
            <label for="login">Username atau email</label>
            <input id="login" name="login" type="text" value="{{ old('login') }}" autocomplete="username" autofocus required>
        </div>
        <div class="field">
            <label for="password">Kata sandi</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
        </div>
        <label class="check">
            <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
            Ingat saya
        </label>
        <button type="submit">Masuk</button>
    </form>
    <div class="links">
        <a href="{{ route('tenant.password.request', $tenant) }}">Lupa kata sandi</a>
    </div>
@endsection
