<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()->preference('theme') }}">
<head>
    @include('partials.head')
    <title>Chats · SmartChat</title>
    <script>window.SmartChat = @json($clientConfig);</script>
</head>
<body>
<div id="chat-app" class="app {{ $activeConversationId ? 'has-active' : '' }}">

    {{-- ============ LEFT: profile, search, conversation list ============ --}}
    <aside class="sidebar" aria-label="Conversations">
        <div class="sidebar-top">
            <x-brand href="{{ route('dashboard') }}" />
            <button class="icon-btn" data-action="new-chat" title="New chat"><i class="bi bi-pencil-square"></i></button>
        </div>
        <div class="me">
            <x-user-avatar :user="auth()->user()" />
            <div>
                <strong>{{ auth()->user()->name }}</strong>
                <small id="conn-state">Connecting…</small>
            </div>
            <div class="menu">
                <a class="icon-btn" href="{{ route('profile.edit') }}" title="Profile"><i class="bi bi-person"></i></a>
                <a class="icon-btn" href="{{ route('settings.edit') }}" title="Settings"><i class="bi bi-gear"></i></a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="icon-btn" title="Log out"><i class="bi bi-box-arrow-right"></i></button>
                </form>
            </div>
        </div>
        <label class="search">
            <i class="bi bi-search"></i>
            <span class="sr-only">Search chats and people</span>
            <input id="sidebar-search" type="search" placeholder="Search chats or people" autocomplete="off">
        </label>
        <div class="convo-list" id="convo-list">
            <p class="empty-note">Loading chats…</p>
        </div>
    </aside>

    {{-- ============ MIDDLE: the open conversation ============ --}}
    <section class="chat" id="chat" aria-label="Conversation">
        <div class="chat-empty" id="chat-empty">
            <div>
                <x-logo-mark style="width:96px;height:96px" />
                <h2>Pick a chat to start</h2>
                <p>Choose a conversation on the left, or start a new one.</p>
                <button class="btn btn-primary" data-action="new-chat"><i class="bi bi-pencil-square"></i> New chat</button>
            </div>
        </div>

        <div id="chat-view" hidden style="display:contents">
            <header class="chat-header">
                <a class="icon-btn back-btn" href="{{ route('dashboard') }}" title="Back to chats"><i class="bi bi-arrow-left"></i></a>
                <button class="who" data-action="toggle-panel" title="Contact info">
                    <span class="avatar" id="peer-avatar"></span>
                    <span style="min-width:0">
                        <strong id="peer-name"></strong>
                        <span class="status" id="peer-status"></span>
                    </span>
                </button>
                <div class="actions">
                    <button class="icon-btn" data-action="voice-call" title="Voice call"><i class="bi bi-telephone"></i></button>
                    <button class="icon-btn" data-action="video-call" title="Video call"><i class="bi bi-camera-video"></i></button>
                    <button class="icon-btn" data-action="toggle-search" title="Search in chat"><i class="bi bi-search"></i></button>
                    <button class="icon-btn hide-sm" data-action="toggle-panel" title="Contact info"><i class="bi bi-layout-sidebar-reverse"></i></button>
                </div>
            </header>

            <div class="search-bar" id="msg-search" hidden>
                <input class="input" id="msg-search-input" type="search" placeholder="Search messages in this chat (2+ letters)">
                <button class="icon-btn" data-action="toggle-search" title="Close search"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="search-results" id="msg-search-results" hidden></div>

            <div class="messages" id="messages" role="log" aria-live="polite"></div>

            <div class="composer-wrap">
                <p class="composer-error" id="composer-error" hidden></p>
                <div class="composer-context" id="composer-context" hidden>
                    <i class="bi" id="ctx-icon"></i>
                    <div class="ctx-body"><strong id="ctx-title"></strong><span id="ctx-text"></span></div>
                    <button class="icon-btn" data-action="cancel-context" title="Cancel"><i class="bi bi-x-lg"></i></button>
                </div>
                <div class="file-tray" id="file-tray" hidden></div>

                <div class="composer" id="composer">
                    <button class="icon-btn" data-action="emoji" title="Emoji"><i class="bi bi-emoji-smile"></i></button>
                    <button class="icon-btn" data-action="attach" title="Attach files"><i class="bi bi-paperclip"></i></button>
                    <input type="file" id="file-input" multiple hidden>
                    <label class="sr-only" for="message-input">Message</label>
                    <textarea id="message-input" rows="1" placeholder="Write a message…" maxlength="5000"></textarea>
                    <button class="icon-btn" data-action="record" id="record-btn" title="Record voice message"><i class="bi bi-mic"></i></button>
                    <button class="send-btn" id="send-btn" title="Send" disabled><i class="bi bi-send-fill"></i></button>
                </div>

                <div class="recorder" id="recorder" hidden>
                    <button class="icon-btn" data-action="rec-cancel" title="Discard recording"><i class="bi bi-trash3"></i></button>
                    <span class="rec-dot" id="rec-dot"></span>
                    <span class="rec-time" id="rec-time">0:00</span>
                    <span class="grow" id="rec-label">Recording…</span>
                    <div id="rec-preview" hidden></div>
                    <button class="icon-btn" data-action="rec-stop" id="rec-stop" title="Stop and preview"><i class="bi bi-stop-circle"></i></button>
                    <button class="send-btn" data-action="rec-send" id="rec-send" title="Send voice message"><i class="bi bi-send-fill"></i></button>
                </div>
            </div>
        </div>
    </section>

    {{-- ============ RIGHT: contact info + shared content ============ --}}
    <aside class="info-panel" id="info-panel" aria-label="Contact info">
        <div class="info-head">
            <strong>Contact info</strong>
            <button class="icon-btn" data-action="toggle-panel" title="Close"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="info-profile" id="info-profile"></div>
        <div class="info-tabs" role="tablist">
            <button class="is-active" data-tab="media" role="tab">Media</button>
            <button data-tab="files" role="tab">Files</button>
            <button data-tab="links" role="tab">Links</button>
        </div>
        <div class="info-content" id="info-content"></div>
    </aside>
</div>

<div class="toast-stack" id="toasts" aria-live="assertive"></div>
<div id="layer"></div>{{-- modals, popovers, lightbox and call screens are rendered here --}}
</body>
</html>
