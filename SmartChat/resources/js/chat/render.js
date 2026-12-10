import { avatarHtml, esc, fileIcon, fmtBytes, fmtListTime, fmtTime, linkify, lastSeenText } from './util.js';
import { voicePlayer } from './voice.js';

/** Build the DOM element for one message. */
export function messageElement(m, meId) {
    const el = document.createElement('div');
    el.dataset.id = m.id;
    el.dataset.user = m.user_id;
    el.dataset.time = m.created_at;

    if (m.type === 'call') {
        el.className = 'call-note';
        const icon = /missed|declined|cancelled/i.test(m.body) ? 'bi-telephone-x' : (/video/i.test(m.body) ? 'bi-camera-video' : 'bi-telephone');
        el.innerHTML = `<i class="bi ${icon}"></i> ${esc(m.body)} <small>${fmtTime(m.created_at)}</small>`;
        return el;
    }

    const mine = m.user_id === meId;
    el.className = `msg ${mine ? 'out' : 'in'}`;
    el.tabIndex = -1;

    if (m.is_deleted) {
        el.innerHTML = `
            ${avatarHtml(m.sender)}
            <div class="bubble-col"><div class="bubble deleted">
                <i class="bi bi-slash-circle"></i> ${mine ? 'You deleted this message' : 'This message was deleted'}
                <div class="meta">${fmtTime(m.created_at)}</div>
            </div></div>`;
        return el;
    }

    const media = m.attachments.filter((a) => a.kind === 'image' || a.kind === 'video');
    const audios = m.attachments.filter((a) => a.kind === 'audio');
    const files = m.attachments.filter((a) => a.kind === 'file');
    const voices = m.attachments.filter((a) => a.kind === 'voice');

    const read = m.read_by.some((id) => id !== meId);
    const ticks = mine ? `<i class="bi ${read ? 'bi-check2-all read' : 'bi-check2'} ticks" title="${read ? 'Read' : 'Sent'}"></i>` : '';

    const gridClass = media.length === 1 ? 'n1' : media.length <= 4 ? `n${media.length}` : 'many';

    el.innerHTML = `
        ${avatarHtml(m.sender)}
        <div class="bubble-col">
            <div class="bubble">
                ${m.is_forwarded ? '<div class="fwd"><i class="bi bi-forward"></i> Forwarded</div>' : ''}
                ${m.reply_to ? `<button class="reply-quote" data-jump="${m.reply_to.id}"><strong>${esc(m.reply_to.sender_name)}</strong><span>${esc(m.reply_to.preview)}</span></button>` : ''}
                ${media.length ? `<div class="media-grid ${gridClass}">${media.map((a) => a.kind === 'image'
                    ? `<img src="${esc(a.url)}" alt="${esc(a.name)}" loading="lazy" data-open="${a.id}">`
                    : `<video src="${esc(a.url)}" preload="metadata" muted playsinline data-open="${a.id}"></video>`).join('')}</div>` : ''}
                ${voices.map((a) => `<div data-voice="${a.id}"></div>`).join('')}
                ${audios.map((a) => `<audio class="audio-file" controls preload="none" src="${esc(a.url)}"></audio>`).join('')}
                ${[...files, ...audios].map((a) => `
                    <a class="file-chip" href="${esc(a.download_url)}">
                        <i class="bi ${fileIcon(a.name)}"></i>
                        <span><span class="fname">${esc(a.name)}</span><small>${fmtBytes(a.size)} · Download</small></span>
                    </a>`).join('')}
                ${m.body ? `<div class="text">${linkify(m.body)}</div>` : ''}
                <div class="meta">${m.is_edited ? '<span>edited</span>' : ''}<time datetime="${esc(m.created_at)}">${fmtTime(m.created_at)}</time>${ticks}</div>
            </div>
            ${m.reactions.length ? `<div class="reactions">${m.reactions.map((r) => `
                <button class="reaction-pill ${r.user_ids.includes(meId) ? 'mine' : ''}" data-react="${esc(r.emoji)}" title="${r.user_ids.includes(meId) ? 'Remove your reaction' : 'React with ' + esc(r.emoji)}">${esc(r.emoji)}<b>${r.count}</b></button>`).join('')}</div>` : ''}
        </div>
        <div class="msg-tools">
            <button class="icon-btn" data-tool="react" title="React"><i class="bi bi-emoji-smile"></i></button>
            <button class="icon-btn" data-tool="reply" title="Reply"><i class="bi bi-reply"></i></button>
            <button class="icon-btn" data-tool="menu" title="More"><i class="bi bi-three-dots"></i></button>
        </div>`;

    voices.forEach((a) => {
        el.querySelector(`[data-voice="${a.id}"]`).replaceWith(voicePlayer(a.url, a.duration, m.id));
    });

    return el;
}

export function conversationRow(c, { active, online, typing }) {
    const lm = c.last_message;
    const preview = typing
        ? '<span class="convo-preview typing">typing…</span>'
        : `<span class="convo-preview">${lm ? (lm.user_id === window.SmartChat.user.id ? 'You: ' : '') + esc(lm.preview) : 'No messages yet'}</span>`;

    return `
        <a class="convo ${active ? 'is-active' : ''}" href="${esc(c.url)}" data-convo="${c.id}">
            ${avatarHtml(c.user, '', online)}
            <span class="convo-body">
                <span class="convo-top"><strong>${esc(c.user?.name ?? 'Deleted user')}</strong><time>${fmtListTime(lm?.created_at ?? c.last_message_at)}</time></span>
                <span class="convo-bottom">${preview}${c.unread_count ? `<span class="badge">${c.unread_count > 99 ? '99+' : c.unread_count}</span>` : ''}</span>
            </span>
        </a>`;
}

export function personRow(u) {
    return `
        <button class="pick-row convo" data-start="${u.id}">
            ${avatarHtml(u)}
            <span class="convo-body"><strong>${esc(u.name)}</strong><small>${u.username ? '@' + esc(u.username) : esc(u.bio ?? '')}</small></span>
        </button>`;
}

export function statusText(user, online, typing) {
    if (typing) return { text: 'typing…', cls: 'typing' };
    if (online) return { text: 'online', cls: 'online' };
    return { text: lastSeenText(user?.last_seen_at), cls: '' };
}
