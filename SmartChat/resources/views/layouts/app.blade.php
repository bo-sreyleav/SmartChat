<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->preference('theme') ?? 'system' }}">
<head>
    @include('partials.head')
    <title>{{ $title ?? 'SmartChat' }}</title>
</head>
<body>
<header class="page-top">
    <x-brand href="{{ route('dashboard') }}" />
    <nav>
        <a class="btn btn-ghost" href="{{ route('dashboard') }}"><i class="bi bi-chat-dots"></i> Chats</a>
        <a class="icon-btn {{ request()->routeIs('profile.*') ? 'is-active' : '' }}" href="{{ route('profile.edit') }}" title="Profile"><i class="bi bi-person"></i></a>
        <a class="icon-btn {{ request()->routeIs('settings.*') ? 'is-active' : '' }}" href="{{ route('settings.edit') }}" title="Settings"><i class="bi bi-gear"></i></a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="icon-btn" title="Log out"><i class="bi bi-box-arrow-right"></i></button>
        </form>
    </nav>
</header>
<main class="page-wrap">
    {{ $slot }}
</main>
</body>
</html>
