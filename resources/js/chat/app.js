import { api } from './api.js';
import { CallManager } from './calls.js';
import { conversationRow, messageElement, personRow, statusText } from './render.js';
import { closePopover, confirmDialog, desktopNotify, lightbox, messageSound, modal, popover, toast } from './ui.js';
import { $, $$, avatarHtml, debounce, esc, fileIcon, fmtBytes, fmtDay, fmtDuration, highlight, isSameDay, fmtListTime } from './util.js';
import { VoiceRecorder, voicePlayer } from './voice.js';

const cfg = window.SmartChat;
const ME = cfg.user.id;

/* ===================================================================
   State
   =================================================================== */
const S = {
    conversations: new Map(), // id -> conversation summary
    activeId: null,
    messages: new Map(),      // id -> message (active conversation only)
    hasMore: false,
    lastSync: null,
    replyTo: null,
    editing: null,
    files: [],
    online: new Set(),
    typing: new Map(),        // conversationId -> timeout id
    live: false,              // WebSocket connected?
    panelTab: 'media',
    sending: false,
    convChannel: null,
    lastWhisper: 0,
};

let calls;
let recorder = null;
let recording = null; // { blob, duration, extension } after stopping

const el = {
    app: $('#chat-app'),
    list: $('#convo-list'),
    search: $('#sidebar-search'),
    chatView: $('#chat-view'),
    empty: $('#chat-empty'),
    messages: $('#messages'),
    input: $('#message-input'),
    send: $('#send-btn'),
    fileInput: $('#file-input'),
    tray: $('#file-tray'),
    ctx: $('#composer-context'),
    error: $('#composer-error'),
    composer: $('#composer'),
    recorder: $('#recorder'),
    panel: $('#info-panel'),
};

/* ===================================================================
   Boot
   =================================================================== */
export function boot() {
    calls = new CallManager({
        iceServers: cfg.iceServers,
        getPeerForConversation: (id) => S.conversations.get(id)?.user,
    });

    bindUi();
    connectRealtime();
    loadConversations().then(() => {
        if (cfg.activeConversationId) openConversation(cfg.activeConversationId, false);
    });

    // AJAX polling keeps everything fresh, even without the WebSocket server.
    setInterval(poll, 3000);
    setInterval(() => loadConversations(true), 15000);
    setInterval(refreshHeader, 30000);

    window.addEventListener('popstate', () => {
        const m = location.pathname.match(/\/chat\/(\d+)/);
        if (m) openConversation(Number(m[1]), false);
        else closeConversation(false);
    });

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && S.activeId) markRead();
    });
}

/* ===================================================================
   Real-time (Laravel Reverb via Echo)
   =================================================================== */
function connectRealtime() {
    const state = $('#conn-state');
    if (!window.Echo) {
        state.textContent = 'Auto-refresh mode';
        return;
    }

    const conn = window.Echo.connector.pusher.connection;
    const setLive = () => {
        S.live = conn.state === 'connected';
        state.textContent = S.live ? 'Online' : 'Auto-refresh mode';
    };
    conn.bind('state_change', setLive);
    setLive();

    window.Echo.private(`user.${ME}`)
        .listen('.message.sent', ({ message }) => onIncomingMessage(message))
        .listen('.message.changed', ({ message }) => onChangedMessage(message))
        .listen('.messages.read', onMessagesRead)
        .listen('.call.signal', (payload) => calls.handle(payload));

    window.Echo.join('online')
        .here((users) => {
            S.online = new Set(users.map((u) => u.id));
            paintPresence();
        })
        .joining((u) => {
            S.online.add(u.id);
            paintPresence();
        })
        .leaving((u) => {
            S.online.delete(u.id);
            const c = [...S.conversations.values()].find((x) => x.user?.id === u.id);
            if (c) c.user.last_seen_at = new Date().toISOString();
            paintPresence();
        });
}

function isOnline(user) {
    if (!user) return false;
    if (S.live) return S.online.has(user.id);
    // Without WebSockets we estimate from recent activity.
    return !!user.last_seen_at && Date.now() - new Date(user.last_seen_at) < 120000;
}

function subscribeConversation(id) {
    if (!window.Echo) return;
    if (S.convChannel) window.Echo.leave(`conversation.${S.convChannel}`);
    S.convChannel = id;
    window.Echo.private(`conversation.${id}`).listenForWhisper('typing', (e) => {
        if (e.user_id !== ME) showTyping(id);
    });
}

function whisperTyping() {
    if (!window.Echo || !S.activeId || Date.now() - S.lastWhisper < 2500) return;
    S.lastWhisper = Date.now();
    window.Echo.private(`conversation.${S.activeId}`).whisper('typing', { user_id: ME });
}

function showTyping(conversationId) {
    clearTimeout(S.typing.get(conversationId));
    S.typing.set(conversationId, setTimeout(() => {
        S.typing.delete(conversationId);
        renderSidebar();
        refreshHeader();
    }, 3500));
    renderSidebar();
    refreshHeader();
}

/* ===================================================================
   Sidebar
   =================================================================== */
async function loadConversations(quiet = false) {
    try {
        const { conversations } = await api('GET', '/ajax/conversations');
        S.conversations = new Map(conversations.map((c) => [c.id, c]));
        if (S.activeId && S.conversations.has(S.activeId)) S.conversations.get(S.activeId).unread_count = 0;
        renderSidebar();
    } catch (e) {
        if (!quiet) toast(e.message, 'error');
    }
}

async function renderSidebar() {
    const q = el.search.value.trim().toLowerCase();
    const convs = [...S.conversations.values()]
        .filter((c) => !q || c.user?.name.toLowerCase().includes(q) || (c.user?.username ?? '').toLowerCase().includes(q))
        .sort((a, b) => new Date(b.last_message?.created_at ?? b.last_message_at) - new Date(a.last_message?.created_at ?? a.last_message_at));

    let html = convs.map((c) => conversationRow(c, {
        active: c.id === S.activeId,
        online: isOnline(c.user),
        typing: S.typing.has(c.id),
    })).join('');

    if (!convs.length && !q) {
        html = `<p class="empty-note">No chats yet.<br><button class="btn btn-primary" data-action="new-chat" style="margin-top:1rem">Start a chat</button></p>`;
    }

    if (q) {
        html = (convs.length ? '<div class="list-label">Chats</div>' : '') + html + '<div class="list-label">People</div><div id="people-results"><p class="empty-note">Searching…</p></div>';
    }
    el.list.innerHTML = html;
    if (q) searchPeople(q);

    const unread = [...S.conversations.values()].reduce((n, c) => n + c.unread_count, 0);
    document.title = (unread ? `(${unread}) ` : '') + 'Chats · SmartChat';
}

const searchPeople = debounce(async (q) => {
    const box = $('#people-results');
    if (!box) return;
    try {
        const { users } = await api('GET', '/ajax/users', { q });
        const known = new Set([...S.conversations.values()].map((c) => c.user?.id));
        const fresh = users.filter((u) => !known.has(u.id));
        box.innerHTML = fresh.length ? fresh.map(personRow).join('') : '<p class="empty-note">No other people found.</p>';
    } catch (e) {
        box.innerHTML = `<p class="empty-note">${esc(e.message)}</p>`;
    }
}, 300);

async function startChatWith(userId) {
    try {
        const { conversation } = await api('POST', '/ajax/conversations', { user_id: userId });
        S.conversations.set(conversation.id, conversation);
        el.search.value = '';
        renderSidebar();
        openConversation(conversation.id);
    } catch (e) {
        toast(e.message, 'error');
    }
}

function newChatModal() {
    const m = modal({
        title: 'New chat',
        body: `<label class="search" style="margin:0 0 .75rem"><i class="bi bi-search"></i>
                 <input type="search" id="nc-q" placeholder="Search by name, username or email" autocomplete="off"></label>
               <div id="nc-list"><p class="empty-note">Loading people…</p></div>`,
    });
    const load = async (q = '') => {
        const { users } = await api('GET', '/ajax/users', { q });
        m.el.querySelector('#nc-list').innerHTML = users.length ? users.map(personRow).join('') : '<p class="empty-note">Nobody matches that search.</p>';
    };
    load().catch((e) => toast(e.message, 'error'));
    m.el.querySelector('#nc-q').addEventListener('input', debounce((e) => load(e.target.value), 250));
    m.el.addEventListener('click', (e) => {
        const id = e.target.closest('[data-start]')?.dataset.start;
        if (id) {
            m.close();
            startChatWith(Number(id));
        }
    });
}

/* ===================================================================
   Opening a conversation
   =================================================================== */
async function openConversation(id, push = true) {
    id = Number(id);
    if (S.activeId === id && el.messages.childElementCount) return;

    S.activeId = id;
    S.messages.clear();
    S.replyTo = S.editing = null;
    clearFiles();
    cancelRecording();
    setContext();
    el.messages.innerHTML = '';
    el.app.classList.add('has-active');
    el.empty.hidden = true;
    el.chatView.hidden = false;
    $('#msg-search').hidden = true;
    $('#msg-search-results').hidden = true;
    if (push) history.pushState({}, '', `/chat/${id}`);

    if (!S.conversations.has(id)) {
        try {
            const { conversation } = await api('GET', `/ajax/conversations/${id}`);
            S.conversations.set(id, conversation);
        } catch (e) {
            toast(e.message, 'error');
            return closeConversation();
        }
    }
    const c = S.conversations.get(id);
    c.unread_count = 0;
    renderSidebar();
    refreshHeader();
    renderPanel();
    subscribeConversation(id);

    try {
        const res = await api('GET', `/ajax/conversations/${id}/messages`);
        if (S.activeId !== id) return;
        S.hasMore = res.has_more;
        S.lastSync = res.server_time;
        res.messages.forEach((m) => S.messages.set(m.id, m));
        renderAllMessages();
        scrollToBottom(true);
        markRead();
    } catch (e) {
        toast(e.message, 'error');
    }
    if (window.matchMedia('(min-width: 761px)').matches) el.input.focus();
}

function closeConversation(push = true) {
    S.activeId = null;
    el.app.classList.remove('has-active');
    el.chatView.hidden = true;
    el.empty.hidden = false;
    if (push) history.pushState({}, '', cfg.routes.chat);
    renderSidebar();
}

function refreshHeader() {
    const c = S.conversations.get(S.activeId);
    if (!c) return;
    $('#peer-avatar').outerHTML = avatarHtml(c.user, '', isOnline(c.user)).replace('class="avatar', 'id="peer-avatar" class="avatar');
    $('#peer-name').textContent = c.user?.name ?? 'Deleted user';
    const st = statusText(c.user, isOnline(c.user), S.typing.has(c.id));
    const s = $('#peer-status');
    s.textContent = st.text;
    s.className = `status ${st.cls}`;
}

function paintPresence() {
    renderSidebar();
    refreshHeader();
}

/* ===================================================================
   Messages
   =================================================================== */
function renderAllMessages() {
    el.messages.innerHTML = '';
    if (S.hasMore) {
        el.messages.insertAdjacentHTML('beforeend', '<button class="btn btn-ghost load-more" data-action="load-more">Load earlier messages</button>');
    }
    const sorted = [...S.messages.values()].sort((a, b) => a.id - b.id);
    let prev = null;
    for (const m of sorted) {
        if (!prev || !isSameDay(prev.created_at, m.created_at)) {
            el.messages.insertAdjacentHTML('beforeend', `<div class="day-sep">${fmtDay(m.created_at)}</div>`);
        }
        el.messages.appendChild(messageElement(m, ME));
        prev = m;
    }
    if (!sorted.length) {
        el.messages.insertAdjacentHTML('beforeend', '<p class="empty-note">No messages yet. Say hello 👋</p>');
    }
    regroup();
}

/** Insert a new message or replace an existing one, without re-rendering the whole list. */
function upsertMessage(m) {
    const existing = el.messages.querySelector(`[data-id="${m.id}"]`);
    const old = S.messages.get(m.id);
    S.messages.set(m.id, m);

    if (existing) {
        if (old && old.updated_at === m.updated_at && JSON.stringify(old) === JSON.stringify(m)) return;
        existing.replaceWith(messageElement(m, ME));
        regroup();
        return;
    }

    const nearBottom = el.messages.scrollHeight - el.messages.scrollTop - el.messages.clientHeight < 160;
    const ids = [...S.messages.keys()].sort((a, b) => a - b);
    const isLast = ids[ids.length - 1] === m.id;

    if (!isLast) {
        renderAllMessages(); // arrived out of order (rare): rebuild
        return;
    }
    el.messages.querySelector('.empty-note')?.remove();
    const lastEl = [...el.messages.querySelectorAll('[data-id]')].pop();
    if (!lastEl || !isSameDay(lastEl.dataset.time, m.created_at)) {
        el.messages.insertAdjacentHTML('beforeend', `<div class="day-sep">${fmtDay(m.created_at)}</div>`);
    }
    el.messages.appendChild(messageElement(m, ME));
    regroup();
    if (nearBottom || m.user_id === ME) scrollToBottom();
}

/** Bubbles from the same person within 5 minutes are grouped visually. */
function regroup() {
    const nodes = [...el.messages.children];
    nodes.forEach((n, i) => {
        if (!n.classList.contains('msg')) return;
        const prev = nodes[i - 1];
        const next = nodes[i + 1];
        const joins = (a, b) => a && b && a.classList.contains('msg') && b.classList.contains('msg')
            && a.dataset.user === b.dataset.user
            && Math.abs(new Date(b.dataset.time) - new Date(a.dataset.time)) < 300000;
        n.classList.toggle('group-start', !joins(prev, n));
        n.classList.toggle('group-end', !joins(n, next));
    });
}

function scrollToBottom(instant = false) {
    requestAnimationFrame(() => el.messages.scrollTo({ top: el.messages.scrollHeight, behavior: instant ? 'instant' : 'smooth' }));
}

async function loadMore() {
    const oldest = Math.min(...S.messages.keys());
    const res = await api('GET', `/ajax/conversations/${S.activeId}/messages`, { before_id: oldest });
    const prevHeight = el.messages.scrollHeight;
    res.messages.forEach((m) => S.messages.set(m.id, m));
    S.hasMore = res.has_more;
    renderAllMessages();
    el.messages.scrollTop = el.messages.scrollHeight - prevHeight;
}

/** Scroll to a message, loading older pages if needed (used by replies and search). */
async function jumpTo(id) {
    for (let i = 0; i < 20 && !S.messages.has(id) && S.hasMore; i++) await loadMore();
    const node = el.messages.querySelector(`[data-id="${id}"]`);
    if (!node) return toast('That message is no longer available.');
    node.scrollIntoView({ behavior: 'smooth', block: 'center' });
    node.classList.remove('is-highlight');
    void node.offsetWidth;
    node.classList.add('is-highlight');
}

function onIncomingMessage(m) {
    const c = S.conversations.get(m.conversation_id);
    if (!c) {
        loadConversations(true);
    } else {
        c.last_message = { id: m.id, user_id: m.user_id, preview: previewOf(m), created_at: m.created_at };
        c.last_message_at = m.created_at;
    }

    if (m.user_id !== ME) {
        S.typing.delete(m.conversation_id);
        const viewing = m.conversation_id === S.activeId && !document.hidden;
        if (!viewing && c) c.unread_count += 1;
        if (!viewing || !document.hasFocus()) {
            if (cfg.preferences.sounds) messageSound();
            if (cfg.preferences.desktop_notifications) desktopNotify(m.sender.name, previewOf(m), () => openConversation(m.conversation_id));
        }
    }

    if (m.conversation_id === S.activeId) {
        upsertMessage(m);
        if (m.user_id !== ME) markRead();
    }
    renderSidebar();
    refreshHeader();
}

function onChangedMessage(m) {
    if (m.conversation_id === S.activeId && S.messages.has(m.id)) upsertMessage(m);
    const c = S.conversations.get(m.conversation_id);
    if (c?.last_message?.id === m.id) {
        c.last_message.preview = previewOf(m);
        renderSidebar();
    }
}

function onMessagesRead({ conversation_id, reader_id, message_ids }) {
    if (conversation_id !== S.activeId) return;
    message_ids.forEach((id) => {
        const m = S.messages.get(id);
        if (m && !m.read_by.includes(reader_id)) {
            upsertMessage({ ...m, read_by: [...m.read_by, reader_id] });
        }
    });
}

function previewOf(m) {
    if (m.is_deleted) return 'Message deleted';
    if (m.body) return m.body.slice(0, 80);
    const a = m.attachments[0];
    return { voice: '🎤 Voice message', image: '🖼 Photo', video: '🎬 Video', audio: '🎵 Audio', file: `📄 ${a?.name}` }[a?.kind] ?? '';
}

const markRead = debounce(async () => {
    if (!S.activeId || document.hidden) return;
    const id = S.activeId;
    try {
        await api('POST', `/ajax/conversations/${id}/read`);
        const c = S.conversations.get(id);
        if (c) c.unread_count = 0;
        renderSidebar();
    } catch { /* non-critical */ }
}, 400);

/** The AJAX part of "real time": ask the server what changed since last time. */
let polling = false;
let pollCount = 0;
async function poll() {
    pollCount++;
    // With a live WebSocket, a slow safety-net poll is enough.
    if (polling || !S.activeId || !S.lastSync || (S.live && pollCount % 7 !== 0)) return;
    polling = true;
    const id = S.activeId;
    try {
        const res = await api('GET', `/ajax/conversations/${id}/sync`, { since: S.lastSync });
        if (S.activeId !== id) return;
        S.lastSync = res.server_time;
        let newFromOthers = false;
        for (const m of res.messages) {
            if (!S.messages.has(m.id) && m.user_id !== ME) newFromOthers = true;
            upsertMessage(m);
        }
        if (newFromOthers) {
            markRead();
            if (!S.live) loadConversations(true);
        }
    } catch { /* try again next tick */ } finally {
        polling = false;
    }
    if (!S.live && pollCount % 3 === 0) loadConversations(true);
}

/* ===================================================================
   Composer: text, replies, edits, files
   =================================================================== */
function setContext() {
    const m = S.editing || S.replyTo;
    el.ctx.hidden = !m;
    if (!m) return;
    $('#ctx-icon').className = `bi ${S.editing ? 'bi-pencil' : 'bi-reply'}`;
    $('#ctx-title').textContent = S.editing ? 'Edit message' : `Reply to ${m.user_id === ME ? 'yourself' : m.sender.name}`;
    $('#ctx-text').textContent = previewOf(m);
}

function updateSendState() {
    el.send.disabled = S.sending || (!el.input.value.trim() && !S.files.length);
    el.input.style.height = 'auto';
    el.input.style.height = `${Math.min(el.input.scrollHeight, 160)}px`;
}

function showError(msg) {
    el.error.textContent = msg ?? '';
    el.error.hidden = !msg;
}

async function send() {
    const body = el.input.value.trim();
    if (S.sending || (!body && !S.files.length) || !S.activeId) return;
    S.sending = true;
    updateSendState();
    showError(null);

    try {
        if (S.editing) {
            const { message } = await api('PATCH', `/ajax/messages/${S.editing.id}`, { body });
            upsertMessage(message);
            S.editing = null;
        } else {
            const fd = new FormData();
            if (body) fd.append('body', body);
            if (S.replyTo) fd.append('reply_to_id', S.replyTo.id);
            S.files.forEach((f) => fd.append('files[]', f.file));
            const { message } = await api('POST', `/ajax/conversations/${S.activeId}/messages`, fd);
            upsertMessage(message);
            onIncomingMessage(message);
            S.replyTo = null;
            clearFiles();
        }
        el.input.value = '';
        setContext();
    } catch (e) {
        showError(e.message);
    } finally {
        S.sending = false;
        updateSendState();
        el.input.focus();
    }
}

function addFiles(list) {
    const allowed = new Set(cfg.allowedExtensions);
    for (const file of list) {
        const ext = file.name.split('.').pop().toLowerCase();
        if (S.files.length >= cfg.maxFiles) {
            showError(`You can send up to ${cfg.maxFiles} files at once.`);
            break;
        }
        if (!allowed.has(ext)) {
            showError(`“${file.name}” is not an allowed file type.`);
            continue;
        }
        if (file.size > cfg.maxUploadKb * 1024) {
            showError(`“${file.name}” is larger than ${Math.round(cfg.maxUploadKb / 1024)} MB.`);
            continue;
        }
        S.files.push({ file, url: URL.createObjectURL(file) });
    }
    renderTray();
}

function renderTray() {
    el.tray.hidden = !S.files.length;
    el.tray.innerHTML = S.files.map((f, i) => {
        const t = f.file.type;
        const preview = t.startsWith('image/') ? `<img src="${f.url}" alt="">`
            : t.startsWith('video/') ? `<video src="${f.url}" muted></video>`
            : `<span><i class="bi ${fileIcon(f.file.name)}"></i>${esc(f.file.name.slice(0, 18))}<br>${fmtBytes(f.file.size)}</span>`;
        return `<div class="tray-item">${preview}<button class="rm" data-remove-file="${i}" title="Remove"><i class="bi bi-x"></i></button></div>`;
    }).join('');
    updateSendState();
}

function clearFiles() {
    S.files.forEach((f) => URL.revokeObjectURL(f.url));
    S.files = [];
    renderTray();
}

/* ===================================================================
   Voice messages
   =================================================================== */
async function startRecording() {
    if (!VoiceRecorder.supported()) return toast('Voice recording is not supported in this browser.', 'error');
    if (!window.isSecureContext) return toast('Recording only works on https:// or http://localhost.', 'error', 6000);
    recorder = new VoiceRecorder();
    recording = null;
    try {
        await recorder.start((sec) => {
            $('#rec-time').textContent = fmtDuration(sec);
            if (sec >= 600) stopRecording(); // 10 minute limit
        });
    } catch (e) {
        recorder = null;
        return toast(e.name === 'NotAllowedError' ? 'Microphone permission was blocked. Allow it in the address bar.' : 'No microphone was found.', 'error', 6000);
    }
    el.composer.hidden = true;
    el.recorder.hidden = false;
    $('#rec-dot').hidden = false;
    $('#rec-label').hidden = false;
    $('#rec-label').textContent = 'Recording… tap stop to preview';
    $('#rec-stop').hidden = false;
    $('#rec-preview').hidden = true;
    $('#rec-time').textContent = '0:00';
}

async function stopRecording() {
    if (!recorder) return;
    recording = await recorder.stop();
    recorder = null;
    if (!recording) return cancelRecording();
    $('#rec-dot').hidden = true;
    $('#rec-label').hidden = true;
    $('#rec-stop').hidden = true;
    $('#rec-time').textContent = fmtDuration(recording.duration);
    const preview = $('#rec-preview');
    preview.innerHTML = '';
    recording.url = URL.createObjectURL(recording.blob);
    preview.appendChild(voicePlayer(recording.url, recording.duration, 7));
    preview.hidden = false;
}

function cancelRecording() {
    recorder?.cancel();
    recorder = null;
    if (recording?.url) URL.revokeObjectURL(recording.url);
    recording = null;
    el.recorder.hidden = true;
    el.composer.hidden = false;
}

async function sendRecording() {
    if (recorder) await stopRecording();
    if (!recording || !S.activeId) return;
    const btn = $('#rec-send');
    btn.disabled = true;
    try {
        const fd = new FormData();
        fd.append('voice', new File([recording.blob], `voice.${recording.extension}`, { type: recording.blob.type }));
        fd.append('voice_duration', recording.duration);
        if (S.replyTo) fd.append('reply_to_id', S.replyTo.id);
        const { message } = await api('POST', `/ajax/conversations/${S.activeId}/messages`, fd);
        upsertMessage(message);
        onIncomingMessage(message);
        S.replyTo = null;
        setContext();
        cancelRecording();
    } catch (e) {
        toast(e.message, 'error', 6000);
    } finally {
        btn.disabled = false;
    }
}

/* ===================================================================
   Message actions: react, reply, edit, delete, forward, copy
   =================================================================== */
function messageFromEvent(target) {
    const node = target.closest('.msg[data-id]');
    return node ? S.messages.get(Number(node.dataset.id)) : null;
}

async function react(m, emoji) {
    closePopover();
    try {
        const { message } = await api('POST', `/ajax/messages/${m.id}/reactions`, { emoji });
        upsertMessage(message);
    } catch (e) {
        toast(e.message, 'error');
    }
}

function quickReactHtml() {
    return `<div class="quick-reacts">${cfg.quickReactions.map((e) => `<button data-emoji="${e}" title="React ${e}">${e}</button>`).join('')}
            <button data-emoji-more title="More emoji"><i class="bi bi-plus-lg" style="font-size:1rem"></i></button></div>`;
}

function openReactPicker(m, anchor) {
    const pop = popover(anchor, quickReactHtml());
    pop.addEventListener('click', (e) => {
        const emoji = e.target.closest('[data-emoji]')?.dataset.emoji;
        if (emoji) return react(m, emoji);
        if (e.target.closest('[data-emoji-more]')) emojiPicker(anchor, (em) => react(m, em));
    });
}

function openMessageMenu(m, anchor) {
    if (m.is_deleted) {
        return menu(anchor, [['bi-trash3', 'Delete for me', () => deleteMessage(m, 'me'), true]]);
    }
    const mine = m.user_id === ME;
    const items = [
        ['bi-reply', 'Reply', () => startReply(m)],
        ['bi-forward', 'Forward', () => forwardModal(m)],
    ];
    if (m.body) items.push(['bi-clipboard', 'Copy text', () => navigator.clipboard?.writeText(m.body).then(() => toast('Copied.'))]);
    if (mine && m.type !== 'voice') items.push(['bi-pencil', 'Edit', () => startEdit(m)]);
    items.push(['bi-eye-slash', 'Delete for me', () => deleteMessage(m, 'me'), true]);
    if (mine) items.push(['bi-trash3', 'Delete for everyone', () => deleteMessage(m, 'everyone'), true]);
    menu(anchor, items, m);
}

function menu(anchor, items, reactTo = null) {
    const pop = popover(anchor, (reactTo ? quickReactHtml() : '') + items.map(([icon, label, , danger], i) =>
        `<button class="item ${danger ? 'danger' : ''}" data-i="${i}"><i class="bi ${icon}"></i>${label}</button>`).join(''));
    pop.addEventListener('click', (e) => {
        const emoji = e.target.closest('[data-emoji]')?.dataset.emoji;
        if (emoji && reactTo) return react(reactTo, emoji);
        if (e.target.closest('[data-emoji-more]') && reactTo) return emojiPicker(anchor, (em) => react(reactTo, em));
        const i = e.target.closest('[data-i]')?.dataset.i;
        if (i !== undefined) {
            closePopover();
            items[i][2]();
        }
    });
}

function startReply(m) {
    S.editing = null;
    S.replyTo = m;
    setContext();
    el.input.focus();
}

function startEdit(m) {
    S.replyTo = null;
    S.editing = m;
    clearFiles();
    el.input.value = m.body ?? '';
    setContext();
    updateSendState();
    el.input.focus();
}

async function deleteMessage(m, scope) {
    if (scope === 'everyone') {
        const ok = await confirmDialog('Delete for everyone?', 'The message and its files will be removed for both of you.', 'Delete', true);
        if (!ok) return;
    }
    try {
        const res = await api('DELETE', `/ajax/messages/${m.id}?scope=${scope}`);
        if (scope === 'me') {
            S.messages.delete(m.id);
            el.messages.querySelector(`[data-id="${m.id}"]`)?.remove();
            regroup();
        } else {
            upsertMessage(res.message);
        }
        loadConversations(true);
    } catch (e) {
        toast(e.message, 'error');
    }
}

function forwardModal(m) {
    const convs = [...S.conversations.values()];
    const md = modal({
        title: 'Forward to…',
        body: convs.map((c) => `
            <label class="pick-row">${avatarHtml(c.user)}<span><strong>${esc(c.user?.name)}</strong><small>${esc(c.user?.username ? '@' + c.user.username : '')}</small></span>
            <input type="checkbox" value="${c.id}"></label>`).join('') || '<p class="empty-note">You have no chats yet.</p>',
        footer: '<button class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" data-forward>Forward</button>',
    });
    md.el.querySelector('[data-forward]').addEventListener('click', async () => {
        const ids = $$('input:checked', md.el).map((i) => Number(i.value));
        if (!ids.length) return toast('Choose at least one chat.');
        try {
            await api('POST', `/ajax/messages/${m.id}/forward`, { conversation_ids: ids });
            md.close();
            toast(`Forwarded to ${ids.length} chat${ids.length > 1 ? 's' : ''}.`);
            loadConversations(true);
        } catch (e) {
            toast(e.message, 'error');
        }
    });
}

/* ===================================================================
   Emoji picker (emoji-picker-element, loaded on first use)
   =================================================================== */
let pickerReady;
async function emojiPicker(anchor, onPick) {
    pickerReady ??= import('emoji-picker-element');
    await pickerReady;
    const pop = popover(anchor, '', 'emoji-pop');
    const picker = document.createElement('emoji-picker');
    picker.dataSource = cfg.emojiDataUrl; // served locally from public/vendor/emoji
    picker.classList.toggle('dark', document.documentElement.dataset.theme === 'dark' || document.documentElement.classList.contains('system-dark') && document.documentElement.dataset.theme === 'system');
    picker.classList.toggle('light', !picker.classList.contains('dark'));
    picker.addEventListener('emoji-click', (e) => {
        onPick(e.detail.unicode);
        if (onPick !== insertEmoji) closePopover();
    });
    pop.appendChild(picker);
    // Re-position now that the popover has its real size.
    const r = pop.getBoundingClientRect();
    if (r.bottom > window.innerHeight - 8) pop.style.top = `${Math.max(8, window.innerHeight - r.height - 8)}px`;
    if (r.right > window.innerWidth - 8) pop.style.left = `${Math.max(8, window.innerWidth - r.width - 8)}px`;
}

function insertEmoji(emoji) {
    const { selectionStart: s, selectionEnd: e, value } = el.input;
    el.input.value = value.slice(0, s) + emoji + value.slice(e);
    el.input.selectionStart = el.input.selectionEnd = s + emoji.length;
    updateSendState();
}

/* ===================================================================
   Search inside a conversation
   =================================================================== */
const runSearch = debounce(async (q) => {
    const box = $('#msg-search-results');
    if (q.length < 2) {
        box.hidden = true;
        return;
    }
    try {
        const { results } = await api('GET', `/ajax/conversations/${S.activeId}/search`, { q });
        box.hidden = false;
        box.innerHTML = results.length
            ? results.map((m) => `<button class="search-hit" data-jump="${m.id}"><small>${esc(m.sender.name)} · ${fmtListTime(m.created_at)}</small>${highlight(m.body, q)}</button>`).join('')
            : '<p class="empty-note">No messages match that search.</p>';
    } catch (e) {
        toast(e.message, 'error');
    }
}, 300);

/* ===================================================================
   Right panel: contact info + shared media/files/links
   =================================================================== */
async function renderPanel() {
    const c = S.conversations.get(S.activeId);
    if (!c || !el.app.classList.contains('panel-open')) return;
    $('#info-profile').innerHTML = `
        ${avatarHtml(c.user, 'lg')}
        <h3>${esc(c.user?.name)}</h3>
        <p>${c.user?.username ? '@' + esc(c.user.username) : ''}</p>
        ${c.user?.bio ? `<p class="bio">${esc(c.user.bio)}</p>` : ''}`;

    const box = $('#info-content');
    box.innerHTML = '<p class="empty-note">Loading…</p>';
    try {
        const data = await api('GET', `/ajax/conversations/${S.activeId}/shared`);
        S.shared = data;
        const tab = S.panelTab;
        if (tab === 'media') {
            box.innerHTML = data.media.length ? `<div class="shared-media">${data.media.map((a) => `
                <a href="${esc(a.url)}" data-open-shared="${a.id}">${a.kind === 'image'
                    ? `<img src="${esc(a.url)}" alt="" loading="lazy">`
                    : `<video src="${esc(a.url)}" preload="metadata" muted></video><span class="vid-ico"><i class="bi bi-play-circle-fill"></i></span>`}</a>`).join('')}</div>`
                : '<p class="empty-note">Photos and videos you share appear here.</p>';
        } else if (tab === 'files') {
            box.innerHTML = data.files.length ? data.files.map((a) => `
                <a class="file-chip" href="${esc(a.download_url)}"><i class="bi ${a.kind === 'voice' ? 'bi-mic' : fileIcon(a.name)}"></i>
                <span><span class="fname">${esc(a.name)}</span><small>${fmtBytes(a.size)}</small></span></a>`).join('')
                : '<p class="empty-note">Documents and audio you share appear here.</p>';
        } else {
            box.innerHTML = data.links.length ? data.links.map((l) => `<a class="shared-link" href="${esc(l.url)}" target="_blank" rel="noopener noreferrer">${esc(l.url)}</a>`).join('')
                : '<p class="empty-note">Links you share appear here.</p>';
        }
    } catch (e) {
        box.innerHTML = `<p class="empty-note">${esc(e.message)}</p>`;
    }
}

/* ===================================================================
   Event wiring
   =================================================================== */
function bindUi() {
    // Global buttons with data-action
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-action]');
        if (!btn) return;
        const a = btn.dataset.action;
        if (a === 'new-chat') newChatModal();
        if (a === 'voice-call') calls.start(S.activeId, 'voice');
        if (a === 'video-call') calls.start(S.activeId, 'video');
        if (a === 'toggle-panel') {
            el.app.classList.toggle('panel-open');
            renderPanel();
        }
        if (a === 'toggle-search') {
            const bar = $('#msg-search');
            bar.hidden = !bar.hidden;
            $('#msg-search-results').hidden = true;
            if (!bar.hidden) $('#msg-search-input').focus();
        }
        if (a === 'emoji') emojiPicker(btn, insertEmoji);
        if (a === 'attach') el.fileInput.click();
        if (a === 'cancel-context') {
            if (S.editing) el.input.value = '';
            S.editing = S.replyTo = null;
            setContext();
            updateSendState();
        }
        if (a === 'record') startRecording();
        if (a === 'rec-stop') stopRecording();
        if (a === 'rec-cancel') cancelRecording();
        if (a === 'rec-send') sendRecording();
        if (a === 'load-more') loadMore().catch((err) => toast(err.message, 'error'));
    });

    // Sidebar: open chats without a full page load; start chats from search
    el.list.addEventListener('click', (e) => {
        const start = e.target.closest('[data-start]');
        if (start) return startChatWith(Number(start.dataset.start));
        const row = e.target.closest('[data-convo]');
        if (row && !e.ctrlKey && !e.metaKey) {
            e.preventDefault();
            openConversation(Number(row.dataset.convo));
        }
    });
    el.search.addEventListener('input', () => renderSidebar());

    // Messages area
    el.messages.addEventListener('click', (e) => {
        const jump = e.target.closest('[data-jump]');
        if (jump) return jumpTo(Number(jump.dataset.jump));
        const m = messageFromEvent(e.target);
        if (!m) return;
        const openId = e.target.closest('[data-open]')?.dataset.open;
        if (openId) return lightbox(m.attachments.find((a) => a.id === Number(openId)));
        const pill = e.target.closest('[data-react]');
        if (pill) return react(m, pill.dataset.react);
        const tool = e.target.closest('[data-tool]')?.dataset.tool;
        if (tool === 'react') openReactPicker(m, e.target.closest('button'));
        if (tool === 'reply') startReply(m);
        if (tool === 'menu') openMessageMenu(m, e.target.closest('button'));
    });
    el.messages.addEventListener('contextmenu', (e) => {
        const m = messageFromEvent(e.target);
        if (!m || e.target.closest('a, video, audio')) return;
        e.preventDefault();
        openMessageMenu(m, { x: e.clientX, y: e.clientY });
    });
    // Long-press on touch screens opens the same menu
    let pressTimer;
    el.messages.addEventListener('touchstart', (e) => {
        const m = messageFromEvent(e.target);
        if (!m) return;
        const t = e.touches[0];
        pressTimer = setTimeout(() => openMessageMenu(m, { x: t.clientX, y: t.clientY }), 500);
    }, { passive: true });
    ['touchend', 'touchmove'].forEach((ev) => el.messages.addEventListener(ev, () => clearTimeout(pressTimer), { passive: true }));
    el.messages.addEventListener('scroll', () => {
        if (el.messages.scrollTop < 40 && S.hasMore && !S.loadingMore) {
            S.loadingMore = true;
            loadMore().finally(() => (S.loadingMore = false));
        }
    });

    // Search results
    $('#msg-search-input').addEventListener('input', (e) => runSearch(e.target.value.trim()));
    $('#msg-search-results').addEventListener('click', (e) => {
        const id = e.target.closest('[data-jump]')?.dataset.jump;
        if (id) jumpTo(Number(id));
    });

    // Composer
    el.input.addEventListener('input', () => {
        updateSendState();
        if (el.input.value.trim()) whisperTyping();
    });
    el.input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey && cfg.preferences.enter_to_send && !e.isComposing) {
            e.preventDefault();
            send();
        }
        if (e.key === 'Escape' && (S.editing || S.replyTo)) {
            if (S.editing) el.input.value = '';
            S.editing = S.replyTo = null;
            setContext();
            updateSendState();
        }
        if (e.key === 'ArrowUp' && !el.input.value) {
            const lastMine = [...S.messages.values()].filter((m) => m.user_id === ME && !m.is_deleted && m.type !== 'voice' && m.type !== 'call').pop();
            if (lastMine) {
                e.preventDefault();
                startEdit(lastMine);
            }
        }
    });
    el.send.addEventListener('click', send);
    el.fileInput.addEventListener('change', () => {
        addFiles(el.fileInput.files);
        el.fileInput.value = '';
    });
    el.tray.addEventListener('click', (e) => {
        const i = e.target.closest('[data-remove-file]')?.dataset.removeFile;
        if (i === undefined) return;
        URL.revokeObjectURL(S.files[i].url);
        S.files.splice(Number(i), 1);
        renderTray();
    });

    // Drag & drop and paste files
    const chat = $('#chat');
    chat.addEventListener('dragover', (e) => {
        if (S.activeId && e.dataTransfer?.types.includes('Files')) e.preventDefault();
    });
    chat.addEventListener('drop', (e) => {
        if (!S.activeId || !e.dataTransfer?.files.length) return;
        e.preventDefault();
        addFiles(e.dataTransfer.files);
    });
    el.input.addEventListener('paste', (e) => {
        const files = [...(e.clipboardData?.files ?? [])];
        if (files.length) {
            e.preventDefault();
            addFiles(files);
        }
    });

    // Right panel tabs and media viewer
    $$('.info-tabs button').forEach((b) => b.addEventListener('click', () => {
        S.panelTab = b.dataset.tab;
        $$('.info-tabs button').forEach((x) => x.classList.toggle('is-active', x === b));
        renderPanel();
    }));
    $('#info-content').addEventListener('click', (e) => {
        const id = e.target.closest('[data-open-shared]')?.dataset.openShared;
        if (!id) return;
        e.preventDefault();
        lightbox(S.shared.media.find((a) => a.id === Number(id)));
    });
}
