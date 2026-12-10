<x-guest-layout>
    <h1>Reset your password</h1>
    <p class="sub">Enter your email and we'll send you a reset link.</p>

    @if (session('status'))
        <div class="flash">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('password.email') }}">
        @csrf
        <div class="field">
            <label for="email">Email</label>
            <input id="email" class="input" type="email" name="email" value="{{ old('email') }}" required autofocus>
            <x-input-error :messages="$errors->get('email')" />
        </div>
        <button class="btn btn-primary btn-block" type="submit">Send reset link</button>
    </form>
    <p class="alt"><a href="{{ route('login') }}">Back to log in</a></p>
    <p class="hint">On a local setup, emails are written to <code>storage/logs/laravel.log</code> (MAIL_MAILER=log).</p>
</x-guest-layout>
