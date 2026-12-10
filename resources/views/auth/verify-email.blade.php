<x-guest-layout>
    <h1>Check your inbox</h1>
    <p class="sub">We sent a verification link to your email address. Click it to continue.</p>

    @if (session('status') == 'verification-link-sent')
        <div class="flash">A new verification link has been sent.</div>
    @endif

    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <button class="btn btn-primary btn-block" type="submit">Resend verification email</button>
    </form>
    <form method="POST" action="{{ route('logout') }}" style="margin-top: .75rem">
        @csrf
        <button class="btn btn-ghost btn-block" type="submit">Log out</button>
    </form>
</x-guest-layout>
