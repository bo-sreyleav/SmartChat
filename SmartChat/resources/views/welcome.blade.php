<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->preference('theme') ?? 'system' }}">
<head>
    @include('partials.head')
    <title>SmartChat — messages, voice and video in one place</title>
    <meta name="description" content="SmartChat is a real-time messaging app with voice messages, file sharing, and voice and video calls.">
</head>
<body>
<header class="site-header">
    <x-brand href="{{ url('/') }}" />
    <nav>
        @auth
            <a class="btn btn-primary" href="{{ route('dashboard') }}">Open chats</a>
        @else
            <a class="btn btn-ghost" href="{{ route('login') }}">Log in</a>
            <a class="btn btn-primary" href="{{ route('register') }}">Create account</a>
        @endauth
    </nav>
</header>

<main>
    <section class="hero">
        <div>
            <h1>Say it now. Hear it live. See them soon.</h1>
            <p class="lead">SmartChat keeps your one-to-one conversations in sync the moment you hit send, with voice notes, files and calls built in.</p>
            <div class="hero-actions">
                @auth
                    <a class="btn btn-primary" href="{{ route('dashboard') }}"><i class="bi bi-chat-dots"></i> Go to your chats</a>
                @else
                    <a class="btn btn-primary" href="{{ route('register') }}"><i class="bi bi-person-plus"></i> Create a free account</a>
                    <a class="btn btn-ghost" href="{{ route('login') }}">I already have an account</a>
                @endauth
            </div>
        </div>

        <div class="hero-demo" aria-label="Example conversation">
            <div class="demo-head">
                <span class="avatar">MS</span>
                <div><strong>Maly Sok</strong><small>online</small></div>
            </div>
            <div class="msg in group-start group-end demo-msg"><div class="bubble"><div class="text">Are we still presenting on Friday?</div><div class="meta">9:41</div></div></div>
            <div class="msg out group-start group-end demo-msg"><div class="bubble"><div class="text">Yes! I just pushed the final slides 🎉</div><div class="meta">9:42 <i class="bi bi-check2-all ticks read"></i></div></div></div>
            <div class="msg in group-start group-end demo-msg"><div class="bubble">
                <div class="voice"><span class="play"><i class="bi bi-play-fill"></i></span><span class="track">@for($i = 0; $i < 22; $i++)<span style="height: {{ 6 + (($i * 7) % 18) }}px" class="{{ $i < 8 ? 'on' : '' }}"></span>@endfor</span><span class="vtime">0:14</span></div>
                <div class="meta">9:43</div></div></div>
            <div class="msg out group-start group-end demo-msg"><div class="bubble"><div class="text">Video call in 5 min to rehearse?</div><div class="meta">9:44 <i class="bi bi-check2-all ticks read"></i></div></div></div>
            <div class="call-note demo-msg"><i class="bi bi-camera-video"></i> Video call · 12:08</div>
        </div>
    </section>

    <section class="features">
        <h2>Everything a conversation needs, nothing it doesn't.</h2>
        <div class="feature-grid">
            <div class="feature"><i class="bi bi-lightning-charge"></i><h3>Live delivery</h3><p>Messages, typing and read receipts appear instantly without refreshing the page.</p></div>
            <div class="feature"><i class="bi bi-mic"></i><h3>Voice messages</h3><p>Record, listen back, then send. Every note shows its length.</p></div>
            <div class="feature"><i class="bi bi-camera-video"></i><h3>Voice and video calls</h3><p>Call straight from a chat, with mute, camera switching and a running timer.</p></div>
            <div class="feature"><i class="bi bi-paperclip"></i><h3>Photos and files</h3><p>Send several images, videos or documents at once. Only your chat partner can open them.</p></div>
            <div class="feature"><i class="bi bi-emoji-smile"></i><h3>Reactions and replies</h3><p>React with any emoji, reply to a specific message, edit or unsend.</p></div>
            <div class="feature"><i class="bi bi-moon-stars"></i><h3>Light and dark</h3><p>Pick a theme or follow your device. Works on phone, tablet and desktop.</p></div>
        </div>
    </section>
</main>

<footer class="site-footer">
    <x-brand href="{{ url('/') }}" />
    <span>&copy; {{ date('Y') }} SmartChat. Built with Laravel.</span>
</footer>
</body>
</html>
