export const $ = (sel, root = document) => root.querySelector(sel);
export const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];

export function esc(value) {
    return String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
}

/** Escape text, then turn URLs into safe links. */
export function linkify(text) {
    return esc(text).replace(/https?:\/\/[^\s<]+/g, (url) => {
        const clean = url.replace(/[.,);!?]+$/, '');
        const tail = url.slice(clean.length);
        return `<a href="${clean}" target="_blank" rel="noopener noreferrer">${clean}</a>${tail}`;
    });
}

export function highlight(text, query) {
    const safe = esc(text);
    if (!query) return safe;
    const q = esc(query).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    return safe.replace(new RegExp(q, 'gi'), (m) => `<mark>${m}</mark>`);
}

const sameDay = (a, b) => a.toDateString() === b.toDateString();

export function fmtTime(iso) {
    return iso ? new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '';
}

export function fmtDay(iso) {
    const d = new Date(iso);
    const now = new Date();
    const yesterday = new Date(now);
    yesterday.setDate(now.getDate() - 1);
    if (sameDay(d, now)) return 'Today';
    if (sameDay(d, yesterday)) return 'Yesterday';
    return d.toLocaleDateString([], { weekday: 'long', day: 'numeric', month: 'long', year: d.getFullYear() === now.getFullYear() ? undefined : 'numeric' });
}

export function fmtListTime(iso) {
    if (!iso) return '';
    const d = new Date(iso);
    const now = new Date();
    if (sameDay(d, now)) return fmtTime(iso);
    if (now - d < 6 * 86400000) return d.toLocaleDateString([], { weekday: 'short' });
    return d.toLocaleDateString([], { day: 'numeric', month: 'short' });
}

export function isSameDay(a, b) {
    return sameDay(new Date(a), new Date(b));
}

export function fmtDuration(seconds) {
    const s = Math.max(0, Math.floor(seconds || 0));
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    const r = String(s % 60).padStart(2, '0');
    return h ? `${h}:${String(m).padStart(2, '0')}:${r}` : `${m}:${r}`;
}

export function fmtBytes(bytes) {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1048576) return `${(bytes / 1024).toFixed(0)} KB`;
    return `${(bytes / 1048576).toFixed(1)} MB`;
}

export function fileIcon(nameOrMime = '') {
    const v = nameOrMime.toLowerCase();
    if (v.includes('pdf')) return 'bi-file-earmark-pdf';
    if (/word|docx?$/.test(v)) return 'bi-file-earmark-word';
    if (/sheet|excel|xlsx?$|csv/.test(v)) return 'bi-file-earmark-spreadsheet';
    if (/presentation|powerpoint|pptx?$/.test(v)) return 'bi-file-earmark-slides';
    if (/zip/.test(v)) return 'bi-file-earmark-zip';
    if (/audio|mp3|wav|ogg|m4a/.test(v)) return 'bi-file-earmark-music';
    if (/video|mp4|mov|webm/.test(v)) return 'bi-file-earmark-play';
    if (/image|png|jpe?g|gif|webp/.test(v)) return 'bi-file-earmark-image';
    return 'bi-file-earmark-text';
}

export function lastSeenText(iso) {
    if (!iso) return 'offline';
    const diff = (Date.now() - new Date(iso)) / 1000;
    if (diff < 90) return 'last seen just now';
    if (diff < 3600) return `last seen ${Math.round(diff / 60)} min ago`;
    if (sameDay(new Date(iso), new Date())) return `last seen today at ${fmtTime(iso)}`;
    return `last seen ${fmtListTime(iso)}`;
}

export function avatarHtml(user, extraClass = '', presence = null) {
    const inner = user?.avatar_url ? `<img src="${esc(user.avatar_url)}" alt="">` : esc(user?.initials ?? '?');
    const dot = presence === null ? '' : `<span class="presence ${presence ? 'online' : ''}" data-presence="${user?.id}"></span>`;
    return `<span class="avatar ${extraClass}">${inner}${dot}</span>`;
}

export function debounce(fn, ms) {
    let t;
    return (...args) => {
        clearTimeout(t);
        t = setTimeout(() => fn(...args), ms);
    };
}
