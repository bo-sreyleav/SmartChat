<x-guest-layout>
    <h1>Welcome back</h1>
    <p class="sub">Log in to pick up your conversations.</p>

    @if (session('status'))
        <div class="flash">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('login') }}">
        @csrf
        <div class="field">
            <label for="email">Email</label>
            <input id="email" class="input" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            <x-input-error :messages="$errors->get('email')" />
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input id="password" class="input" type="password" name="password" required autocomplete="current-password">
            <x-input-error :messages="$errors->get('password')" />
        </div>
        <div class="auth-row">
            <label class="check"><input type="checkbox" name="remember"> Keep me logged in</label>
            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}">Forgot password?</a>
            @endif
        </div>
        <button class="btn btn-primary btn-block" type="submit">Log in</button>
    </form>
    <p class="alt">New to SmartChat? <a href="{{ route('register') }}">Create an account</a></p>
</x-guest-layout>
