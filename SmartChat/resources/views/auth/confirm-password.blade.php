<x-guest-layout>
    <h1>Confirm your password</h1>
    <p class="sub">This is a secure area. Enter your password to continue.</p>

    <form method="POST" action="{{ route('password.confirm') }}">
        @csrf
        <div class="field">
            <label for="password">Password</label>
            <input id="password" class="input" type="password" name="password" required autocomplete="current-password">
            <x-input-error :messages="$errors->get('password')" />
        </div>
        <button class="btn btn-primary btn-block" type="submit">Confirm</button>
    </form>
</x-guest-layout>
