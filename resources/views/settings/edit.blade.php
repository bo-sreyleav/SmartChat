<x-app-layout>
    <h1>Settings</h1>

    @if (session('status'))
        <div class="flash">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('settings.update') }}">
        @csrf
        @method('PATCH')

        <section class="panel">
            <h2>Appearance</h2>
            <p class="hint">Choose how SmartChat looks on this account.</p>
            <div class="theme-choice">
                @foreach (['system' => ['bi-circle-half', 'Match device'], 'light' => ['bi-sun', 'Light'], 'dark' => ['bi-moon-stars', 'Dark']] as $value => [$icon, $label])
                    <label><input type="radio" name="theme" value="{{ $value }}" @checked($prefs['theme'] === $value)
                        onchange="document.documentElement.dataset.theme = this.value"> <i class="bi {{ $icon }}"></i> {{ $label }}</label>
                @endforeach
            </div>
        </section>

        <section class="panel">
            <h2>Chats</h2>
            @php
                $toggles = [
                    'enter_to_send' => ['Press Enter to send', 'Use Shift + Enter for a new line.'],
                ];
            @endphp
            @foreach ($toggles as $key => [$label, $hint])
                <div class="setting-row">
                    <div><strong>{{ $label }}</strong><span class="hint">{{ $hint }}</span></div>
                    <label class="switch"><input type="checkbox" name="{{ $key }}" value="1" @checked($prefs[$key])><span></span><span class="sr-only">{{ $label }}</span></label>
                </div>
            @endforeach
        </section>

        <section class="panel">
            <h2>Notifications</h2>
            <div class="setting-row">
                <div><strong>Sounds</strong><span class="hint">Play a sound for new messages and incoming calls.</span></div>
                <label class="switch"><input type="checkbox" name="sounds" value="1" @checked($prefs['sounds'])><span></span><span class="sr-only">Sounds</span></label>
            </div>
            <div class="setting-row">
                <div><strong>Desktop notifications</strong><span class="hint">Show a notification when a message arrives in another tab. Your browser will ask for permission.</span></div>
                <label class="switch"><input type="checkbox" name="desktop_notifications" value="1" @checked($prefs['desktop_notifications'])
                    onchange="if (this.checked && 'Notification' in window) Notification.requestPermission()"><span></span><span class="sr-only">Desktop notifications</span></label>
            </div>
        </section>

        <button class="btn btn-primary" type="submit">Save settings</button>
    </form>
</x-app-layout>
