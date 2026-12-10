import { $, esc } from './util.js';

const layer = () => $('#layer');

export function toast(message, type = 'info', ms = 4000) {
    const el = document.createElement('div');
    el.className = `toast ${type === 'error' ? 'error' : ''}`;
    el.textContent = message;
    $('#toasts').appendChild(el);
    setTimeout(() => el.remove(), ms);
}

/** Open a modal dialog. Returns { el, close }. */
export function modal({ title, body, footer = '', onClose }) {
    const wrap = document.createElement('div');
    wrap.className = 'modal-backdrop';
    wrap.innerHTML = `
        <div class="modal" role="dialog" aria-modal="true" aria-label="${esc(title)}">
            <div class="modal-head"><h2>${esc(title)}</h2>
                <button class="icon-btn" data-close title="Close"><i class="bi bi-x-lg"></i></button></div>
            <div class="modal-body">${body}</div>
            ${footer ? `<div class="modal-foot">${footer}</div>` : ''}
        </div>`;
    const close = () => {
        wrap.remove();
        document.removeEventListener('keydown', onKey);
        onClose?.();
    };
    const onKey = (e) => e.key === 'Escape' && close();
    wrap.addEventListener('click', (e) => {
        if (e.target === wrap || e.target.closest('[data-close]')) close();
    });
    document.addEventListener('keydown', onKey);
    layer().appendChild(wrap);
    wrap.querySelector('input, button:not([data-close])')?.focus();
    return { el: wrap, close };
}

export function confirmDialog(title, text, confirmLabel = 'Confirm', danger = false) {
    return new Promise((resolve) => {
        let answered = false;
        const m = modal({
            title,
            body: `<p>${esc(text)}</p>`,
            footer: `<button class="btn btn-ghost" data-close>Cancel</button>
                     <button class="btn ${danger ? 'btn-danger' : 'btn-primary'}" data-ok>${esc(confirmLabel)}</button>`,
            onClose: () => !answered && resolve(false),
        });
        m.el.querySelector('[data-ok]').addEventListener('click', () => {
            answered = true;
            m.close();
            resolve(true);
        });
    });
}

let openPop = null;

/** A floating menu next to an element or at a point. */
export function popover(anchor, html, className = '') {
    closePopover();
    const pop = document.createElement('div');
    pop.className = `popover ${className}`;
    pop.innerHTML = html;
    layer().appendChild(pop);

    const rect = anchor instanceof Element ? anchor.getBoundingClientRect() : { left: anchor.x, right: anchor.x, top: anchor.y, bottom: anchor.y };
    const w = pop.offsetWidth;
    const h = pop.offsetHeight;
    let left = Math.min(Math.max(8, rect.left), window.innerWidth - w - 8);
    let top = rect.bottom + 6;
    if (top + h > window.innerHeight - 8) top = Math.max(8, rect.top - h - 6);
    pop.style.left = `${left}px`;
    pop.style.top = `${top}px`;

    openPop = pop;
    setTimeout(() => document.addEventListener('pointerdown', outside), 0);
    document.addEventListener('keydown', escClose);
    return pop;
}

function outside(e) {
    if (openPop && !openPop.contains(e.target)) closePopover();
}
function escClose(e) {
    if (e.key === 'Escape') closePopover();
}
export function closePopover() {
    openPop?.remove();
    openPop = null;
    document.removeEventListener('pointerdown', outside);
    document.removeEventListener('keydown', escClose);
}

export function lightbox(attachment) {
    const media = attachment.kind === 'video'
        ? `<video src="${esc(attachment.url)}" controls autoplay playsinline></video>`
        : `<img src="${esc(attachment.url)}" alt="${esc(attachment.name)}">`;
    const wrap = document.createElement('div');
    wrap.className = 'lightbox';
    wrap.innerHTML = `${media}
        <div class="lb-actions">
            <a class="icon-btn" href="${esc(attachment.download_url)}" title="Download"><i class="bi bi-download"></i></a>
            <button class="icon-btn" data-close title="Close"><i class="bi bi-x-lg"></i></button>
        </div>`;
    const close = () => { wrap.remove(); document.removeEventListener('keydown', onKey); };
    const onKey = (e) => e.key === 'Escape' && close();
    wrap.addEventListener('click', (e) => {
        if (e.target === wrap || e.target.closest('[data-close]')) close();
    });
    document.addEventListener('keydown', onKey);
    layer().appendChild(wrap);
}

/* ---------- Sounds (generated, so no audio files are needed) ---------- */
let ctx;
function audioCtx() {
    ctx ??= new (window.AudioContext || window.webkitAudioContext)();
    if (ctx.state === 'suspended') ctx.resume();
    return ctx;
}

export function beep(freq = 880, duration = 0.12, volume = 0.08) {
    try {
        const c = audioCtx();
        const osc = c.createOscillator();
        const gain = c.createGain();
        osc.frequency.value = freq;
        gain.gain.setValueAtTime(volume, c.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.0001, c.currentTime + duration);
        osc.connect(gain).connect(c.destination);
        osc.start();
        osc.stop(c.currentTime + duration);
    } catch { /* audio not allowed yet */ }
}

export function messageSound() {
    beep(740, 0.09);
    setTimeout(() => beep(990, 0.12), 90);
}

/** Repeating ring. Returns a function that stops it. */
export function ringtone(outgoing = false) {
    const play = () => outgoing
        ? beep(440, 0.6, 0.04)
        : (beep(660, 0.25), setTimeout(() => beep(880, 0.35), 280));
    play();
    const id = setInterval(play, outgoing ? 2500 : 1800);
    return () => clearInterval(id);
}

export function desktopNotify(title, body, onClick) {
    if (!('Notification' in window) || Notification.permission !== 'granted' || document.hasFocus()) return;
    const n = new Notification(title, { body, icon: '/favicon.svg' });
    n.onclick = () => { window.focus(); onClick?.(); n.close(); };
}
