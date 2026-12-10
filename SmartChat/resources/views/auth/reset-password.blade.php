<x-guest-layout>
    <h1>Choose a new password</h1>
    <p class="sub">Use at least 8 characters.</p>

    <form method="POST" action="{{ route('password.store') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <div class="field">
            <label for="email">Email</label>
            <input id="email" class="input" type="email" name="email" value="{{ old('email', $request->email) }}" required autofocus autocomplete="username">
            <x-input-error :messages="$errors->get('email')" />
        </div>
        <div class="field">
            <label for="password">New password</label>
            <input id="password" class="input" type="password" name="password" required autocomplete="new-password">
            <x-input-error :messages="$errors->get('password')" />
        </div>
        <div class="field">
            <label for="password_confirmation">Confirm new password</label>
            <input id="password_confirmation" class="input" type="password" name="password_confirmation" required autocomplete="new-password">
            <x-input-error :messages="$errors->get('password_confirmation')" />
        </div>
        <button class="btn btn-primary btn-block" type="submit">Save new password</button>
    </form>
</x-guest-layout>
