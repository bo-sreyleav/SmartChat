<x-guest-layout>
    <h1>Create your account</h1>
    <p class="sub">It takes less than a minute.</p>

    <form method="POST" action="{{ route('register') }}">
        @csrf
        <div class="field">
            <label for="name">Full name</label>
            <input id="name" class="input" type="text" name="name" value="{{ old('name') }}" required autofocus autocomplete="name">
            <x-input-error :messages="$errors->get('name')" />
        </div>
        <div class="field">
            <label for="email">Email</label>
            <input id="email" class="input" type="email" name="email" value="{{ old('email') }}" required autocomplete="username">
            <x-input-error :messages="$errors->get('email')" />
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input id="password" class="input" type="password" name="password" required autocomplete="new-password">
            <span class="hint">At least 8 characters.</span>
            <x-input-error :messages="$errors->get('password')" />
        </div>
        <div class="field">
            <label for="password_confirmation">Confirm password</label>
            <input id="password_confirmation" class="input" type="password" name="password_confirmation" required autocomplete="new-password">
            <x-input-error :messages="$errors->get('password_confirmation')" />
        </div>
        <button class="btn btn-primary btn-block" type="submit">Create account</button>
    </form>
    <p class="alt">Already have an account? <a href="{{ route('login') }}">Log in</a></p>
</x-guest-layout>
