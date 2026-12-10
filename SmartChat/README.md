# SmartChat

A real-time one-to-one messaging app built with **Laravel 12**, **Breeze-style Blade authentication**, **MySQL**, **Laravel Reverb** (WebSockets) and **WebRTC** (voice & video calls).

Messages are saved in MySQL and delivered two ways at once:

* **AJAX (Fetch API)**: sending, loading history, and a polling loop that asks the server for anything new or changed every few seconds. The chat keeps updating even if the WebSocket server is off.
* **Laravel Reverb + Echo**: instant delivery, typing indicators, online status, read receipts, and call signaling.

---

## 1. What you need installed

| Tool | Version | Check with |
|---|---|---|
| PHP | 8.2 or newer, with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd` (optional `pdo_sqlite` for tests) | `php -v` |
| Composer | 2.x | `composer --version` |
| Node.js | 20.19+ or 22.12+ (needed by Vite 7) | `node -v` |
| MySQL / MariaDB | MySQL 8 or MariaDB 10.6+ (XAMPP/Laragon are fine) | phpMyAdmin or `mysql --version` |
| A modern browser | Chrome, Edge or Firefox (Safari works but is less tested) | |

> On Windows with XAMPP, enable `extension=fileinfo` and `extension=gd` in `php.ini` if they are commented out, then restart.

## 2. Installation, step by step

1. **Extract the ZIP** somewhere simple, e.g. `C:\projects\SmartChat` or `~/projects/SmartChat`.
2. **Open the folder in VS Code**: *File → Open Folder… → SmartChat*. Open a terminal with **Ctrl + `**. Run every command below from this folder.
3. **Install PHP packages** (creates `vendor/` and `composer.lock`):
   ```bash
   composer install
   ```
4. **Install JavaScript packages** (creates `node_modules/`):
   ```bash
   npm install
   ```
5. **Create the database.** In phpMyAdmin create a database called `smartchat` with collation `utf8mb4_unicode_ci` (utf8mb4 is required for emoji). Or run in MySQL:
   ```sql
   CREATE DATABASE smartchat CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
6. **Create your `.env` file** from the example:
   ```bash
   cp .env.example .env        # Windows Command Prompt: copy .env.example .env
   ```
   Then open `.env` and check the database lines match your MySQL:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=smartchat
   DB_USERNAME=root
   DB_PASSWORD=          # XAMPP default is empty
   ```
   The `REVERB_*` values are already filled in for local use; you don't need to change them.
7. **Generate the application key** (encrypts sessions and cookies):
   ```bash
   php artisan key:generate
   ```
8. **Make uploaded profile pictures reachable** from the browser:
   ```bash
   php artisan storage:link
   ```
   (Chat files are *not* public. They stay in `storage/app/private` and are served only to the two people in the chat.)
9. **Create the tables and demo data**:
   ```bash
   php artisan migrate --seed
   ```
10. **Build the frontend** (CSS + JavaScript). Do this **after** `.env` exists, because Vite reads the Reverb settings from it:
    ```bash
    npm run build
    ```
11. **Start Laravel** (terminal 1):
    ```bash
    php artisan serve
    ```
12. **Start Reverb**, the WebSocket server (terminal 2, keep it open):
    ```bash
    php artisan reverb:start
    ```
    Optional, during development, terminal 3: `npm run dev` rebuilds CSS/JS as you edit files. Or run all three at once with `composer run dev`.

Open **http://localhost:8000**. Use `localhost`, not `127.0.0.1` or your LAN IP; see the calls section for why.

## 3. Demo accounts

Created by `php artisan migrate --seed`. Every password is **`password`**.

| Name | Email |
|---|---|
| Sophea Chan | sophea@smartchat.test |
| Dara Kim | dara@smartchat.test |
| Maly Sok | maly@smartchat.test |
| Visal Heng | visal@smartchat.test |

## 4. How to test it

You need **two logged-in users at the same time**. Logins share cookies inside one browser profile, so use either two different browsers (Chrome + Edge/Firefox), or one normal window plus one incognito/private window.

1. Log in as **Sophea** in window A and **Dara** in window B. Open their chat.
2. **Messaging**: send from A; it appears in B instantly. B shows "typing…" while A types. Ticks turn to double-tick when B reads.
3. **Without Reverb**: stop `reverb:start`. The sidebar says *Auto-refresh mode*, and messages still arrive within about 3 seconds through AJAX polling.
4. **Message actions**: hover a message (long-press on phones, or right-click) to react, reply, forward, copy, edit (↑ key edits your last message), delete for me, or delete for everyone.
5. **Emoji**: the smiley button in the composer, or "+" in the reaction bar.
6. **Files**: paperclip, drag-and-drop onto the chat, or paste an image. Several files can go in one message. Click images/videos to view them full-size.
7. **Voice message**: mic button → speak → stop to preview → send. The length is shown and playback works.
8. **Calls** (Reverb must be running): phone or camera icon in the chat header. Accept or decline in the other window. Try mute, camera off, switch camera (on phones), and hang up. Each call is added to the chat history.
9. **Profile & settings**: change name, username, bio, photo, password; choose light/dark/device theme, Enter-to-send, sounds and desktop notifications.

### Automated tests

```bash
php artisan test
```
These run against an in-memory SQLite database and need the `pdo_sqlite` PHP extension. `tests/Feature/ChatTest.php` covers sending, privacy, editing and deleting, reactions, file privacy and read receipts. The Breeze tests in `tests/Feature/Auth` cover login, registration and passwords.

## 5. Voice & video calls (WebRTC): what to configure

* **Secure context**: browsers only allow microphone and camera on `https://` pages or on `http://localhost`. Testing two windows on the same computer at `http://localhost:8000` works with no extra setup.
* **Testing from a phone or second computer** on your Wi-Fi needs HTTPS. Easy options:
  * Laravel Herd / Valet: `herd secure` / `valet secure` gives `https://smartchat.test`.
  * A tunnel such as ngrok or Cloudflare Tunnel for port 8000. Reverb (port 8080) must also be reachable over `wss://`, so set `REVERB_HOST`, `REVERB_PORT=443` and `REVERB_SCHEME=https` to the tunnel address, then run `npm run build` again.
* **STUN** (already configured with Google's public servers) lets two devices on ordinary home networks find each other.
* **TURN** is needed when either side is behind a strict NAT or firewall (mobile data, school or office networks). Without it, those calls fail with a message telling you so. Set it in `.env`:
  ```env
  WEBRTC_TURN_URL="turn:your-turn-server.com:3478"
  WEBRTC_TURN_USERNAME=...
  WEBRTC_TURN_CREDENTIAL=...
  ```
  You can self-host **coturn** or use a hosted TURN provider.
* **How signaling works**: the caller POSTs to `/ajax/calls`, and Laravel broadcasts an `invite` to the other user's private channel. When that user accepts, the caller sends an SDP offer through `/ajax/calls/{id}/signal`. The callee answers the same way, and both sides exchange ICE candidates. Audio and video then go directly between the browsers.

## 6. Upload limits

The app allows files up to **25 MB** each (`SMARTCHAT_MAX_UPLOAD_KB` in `.env`) and up to 10 files per message. PHP has its own limits, which are often only 2 MB by default. Raise them in `php.ini` and restart:
```ini
upload_max_filesize = 25M
post_max_size = 260M
```
Allowed types: images (jpg, png, gif, webp), video (mp4, webm, mov), audio (mp3, wav, ogg, m4a, aac), documents (pdf, doc/x, xls/x, ppt/x, txt, csv, zip). Edit the list in `config/smartchat.php`.

## 7. Where things are (project map)

```
app/
  Events/               MessageSent, MessageChanged, MessagesRead, CallSignal (broadcast with Reverb)
  Http/Controllers/
    ChatController      chat page, sidebar list, start chat, shared media/files/links
    MessageController   history, AJAX sync, send, edit, delete, react, forward, read, search
    CallController      start / accept / reject / end calls + WebRTC signaling relay
    AttachmentController  serves private files after a permission check
    UserSearchController, SettingsController, ProfileController, Auth/* (Breeze)
  Http/Middleware/UpdateLastSeen   "last seen" times
  Models/               User, Conversation, Message, MessageAttachment, MessageReaction,
                        MessageRead, MessageHidden, CallLog
  Policies/             who may view / edit / delete conversations, messages and files
  Services/             MessageService (creates messages + files), MessagePresenter (JSON shape)
config/smartchat.php    upload rules, quick reactions, STUN/TURN
database/migrations/    users (+profile fields), conversations, conversation_participants, messages,
                        message_attachments, message_reactions, message_reads, message_hidden, call_logs
routes/web.php          pages + /ajax/* endpoints      routes/channels.php  broadcast channel permissions
resources/views/        welcome, auth/*, chat/index, profile/edit, settings/edit, layouts, components
resources/js/chat/      app.js (chat client), calls.js (WebRTC), voice.js (recorder/player),
                        render.js, ui.js, api.js, util.js
resources/css/app.css   the full design system, light + dark
```

`message_hidden` was added beyond the planned tables. It records "delete for me", hiding a message for one person without touching it for the other.

## 8. Troubleshooting

| Problem | Fix |
|---|---|
| `Vite manifest not found` | Run `npm run build` (or keep `npm run dev` running). |
| Sidebar says *Auto-refresh mode* | Reverb isn't running or `.env` changed after building. Start `php artisan reverb:start`, then run `npm run build` again. |
| Calls say they need the real-time server | Same as above: calls require Reverb. |
| Profile photo not showing | Run `php artisan storage:link`, and set `APP_URL=http://localhost:8000` in `.env`. |
| Upload fails with "too large" | Raise `upload_max_filesize` / `post_max_size` (section 6). |
| "Your session expired" | Reload the page (the CSRF token rotated after logging in or out elsewhere). |
| Mic/camera blocked | Click the lock/camera icon in the address bar → Allow, and make sure you are on `localhost` or HTTPS. |
| `SQLSTATE[HY000] [1045]` | Wrong `DB_USERNAME` / `DB_PASSWORD` in `.env`. Then run `php artisan config:clear`. |
| Emoji show as `?` in the database | The database must be `utf8mb4`. Recreate it as in step 5. |

## 9. Known limitations

* One-to-one chats only (no group chats).
* Calls are one-to-one, and the callee must have SmartChat open in a browser tab. There are no push notifications to closed apps.
* Calls across different networks need a TURN server (section 5).
* Typing indicators, instant online status and calls need Reverb. Messages, edits, reactions and read receipts also work through AJAX polling.
* Desktop notifications appear only while SmartChat is open in some tab.
* Email verification and password-reset emails are written to `storage/logs/laravel.log` unless you configure a real mailer.
