<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="system">
<head>
    @include('partials.head')
    <title>{{ $title ?? 'SmartChat' }}</title>
</head>
<body>
<div class="auth-shell">
    <aside class="auth-aside">
        <x-brand href="{{ url('/') }}" />
        <blockquote>Conversations that feel close, wherever your people are.</blockquote>
        <svg class="bubbles" viewBox="0 0 200 200" aria-hidden="true">
            <rect x="10" y="20" width="120" height="90" rx="36" fill="#fff"/>
            <rect x="70" y="90" width="120" height="90" rx="36" fill="#fff"/>
        </svg>
        <small>&copy; {{ date('Y') }} SmartChat</small>
    </aside>
    <main class="auth-main">
        <div class="auth-card">
            {{ $slot }}
        </div>
    </main>
</div>
</body>
</html>
