<x-app-layout>
    <h1>Your profile</h1>

    @if (session('status') === 'profile-updated')
        <div class="flash">Profile saved.</div>
    @elseif (session('status') === 'password-updated')
        <div class="flash">Password changed.</div>
    @endif

    <section class="panel">
        <h2>Profile details</h2>
        <p class="hint">This is what people see in chats.</p>

        <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data">
            @csrf
            @method('PATCH')

            <div class="avatar-edit">
                <x-user-avatar :user="$user" size="lg" id="avatar-preview" />
                <div>
                    <label class="btn btn-ghost" for="avatar"><i class="bi bi-image"></i> Choose a photo</label>
                    <input id="avatar" name="avatar" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="sr-only"
                           onchange="if (this.files[0]) { const p = document.getElementById('avatar-preview'); p.innerHTML = ''; const i = new Image(); i.src = URL.createObjectURL(this.files[0]); p.appendChild(i); }">
                    @if ($user->avatar_path)
                        <label class="check" style="margin-top:.6rem"><input type="checkbox" name="remove_avatar" value="1"> Remove current photo</label>
                    @endif
                    <p class="hint">JPG, PNG, WebP or GIF, up to 2 MB.</p>
                    <x-input-error :messages="$errors->get('avatar')" />
                </div>
            </div>

            <div class="field">
                <label for="name">Full name</label>
                <input id="name" name="name" class="input" value="{{ old('name', $user->name) }}" required autocomplete="name">
                <x-input-error :messages="$errors->get('name')" />
            </div>
            <div class="field">
                <label for="username">Username</label>
                <input id="username" name="username" class="input" value="{{ old('username', $user->username) }}" placeholder="e.g. sophea_c">
                <span class="hint">Optional. Helps people find you in search.</span>
                <x-input-error :messages="$errors->get('username')" />
            </div>
            <div class="field">
                <label for="email">Email</label>
                <input id="email" name="email" type="email" class="input" value="{{ old('email', $user->email) }}" required autocomplete="username">
                <x-input-error :messages="$errors->get('email')" />
            </div>
            <div class="field">
                <label for="bio">About you</label>
                <textarea id="bio" name="bio" class="textarea" rows="2" maxlength="160">{{ old('bio', $user->bio) }}</textarea>
                <x-input-error :messages="$errors->get('bio')" />
            </div>
            <button class="btn btn-primary" type="submit">Save profile</button>
        </form>
    </section>

    <section class="panel">
        <h2>Change password</h2>
        <p class="hint">Use a long password you don't use anywhere else.</p>
        <form method="POST" action="{{ route('password.update') }}">
            @csrf
            @method('PUT')
            <div class="field">
                <label for="current_password">Current password</label>
                <input id="current_password" name="current_password" type="password" class="input" autocomplete="current-password">
                <x-input-error :messages="$errors->updatePassword->get('current_password')" />
            </div>
            <div class="field">
                <label for="password">New password</label>
                <input id="password" name="password" type="password" class="input" autocomplete="new-password">
                <x-input-error :messages="$errors->updatePassword->get('password')" />
            </div>
            <div class="field">
                <label for="password_confirmation">Confirm new password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" class="input" autocomplete="new-password">
                <x-input-error :messages="$errors->updatePassword->get('password_confirmation')" />
            </div>
            <button class="btn btn-primary" type="submit">Change password</button>
        </form>
    </section>

    <section class="panel">
        <h2>Delete account</h2>
        <p class="hint">Your account and profile are removed permanently. Messages you sent are deleted too.</p>
        <form method="POST" action="{{ route('profile.destroy') }}" onsubmit="return confirm('Delete your SmartChat account permanently?')">
            @csrf
            @method('DELETE')
            <div class="field">
                <label for="delete_password">Confirm with your password</label>
                <input id="delete_password" name="password" type="password" class="input" autocomplete="current-password">
                <x-input-error :messages="$errors->userDeletion->get('password')" />
            </div>
            <button class="btn btn-danger" type="submit">Delete my account</button>
        </form>
    </section>
</x-app-layout>
