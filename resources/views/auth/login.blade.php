@extends('layouts.app')

@section('title', 'Log in')

@section('content')
<div class="auth-wrap">
    <div class="card auth-card">
        <div class="brand">Sheets<span>Sync</span></div>
        <p class="muted small" style="margin: 0 0 22px">Google Sheets → MySQL, every day.</p>

        <form method="POST" action="{{ route('login') }}">
            @csrf
            <div class="field">
                <label class="field-label" for="email">Email</label>
                <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus
                       class="input @error('email') is-invalid @enderror">
                @error('email') <span class="error-text">{{ $message }}</span> @enderror
            </div>
            <div class="field">
                <label class="field-label" for="password">Password</label>
                <input type="password" id="password" name="password" class="input" required>
            </div>
            <label class="check" style="margin-bottom: 18px">
                <input type="checkbox" name="remember"> Remember me
            </label>
            <button class="btn btn-primary btn-block">Log in</button>
        </form>
    </div>
</div>
@endsection