const csrf = () => document.querySelector('meta[name="csrf-token"]').content;

/**
 * Small wrapper around fetch() for our Laravel AJAX routes.
 * Sends the CSRF token, asks for JSON, and turns Laravel errors into readable messages.
 */
export async function api(method, url, data = null) {
    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrf(),
    };
    const socketId = window.Echo?.socketId?.();
    if (socketId) headers['X-Socket-ID'] = socketId;

    let body;
    if (data instanceof FormData) {
        body = data;
    } else if (data !== null && method !== 'GET') {
        headers['Content-Type'] = 'application/json';
        body = JSON.stringify(data);
    }

    if (method === 'GET' && data) {
        const qs = new URLSearchParams(Object.entries(data).filter(([, v]) => v !== null && v !== undefined));
        url += (url.includes('?') ? '&' : '?') + qs;
    }

    let response;
    try {
        response = await fetch(url, { method, headers, body, credentials: 'same-origin' });
    } catch {
        throw new ApiError('No connection to the server. Check that `php artisan serve` is running.', 0);
    }

    if (response.status === 204) return null;
    const json = await response.json().catch(() => ({}));

    if (!response.ok) {
        let message = json.message || `Request failed (${response.status}).`;
        if (response.status === 419) message = 'Your session expired. Reload the page.';
        if (response.status === 413) message = 'That upload is too large for the server. See README → upload limits.';
        if (json.errors) message = Object.values(json.errors).flat().join(' ');
        throw new ApiError(message, response.status, json);
    }
    return json;
}

export class ApiError extends Error {
    constructor(message, status, data = {}) {
        super(message);
        this.status = status;
        this.data = data;
    }
}

/** Fire-and-forget request that survives page unload (used to hang up calls). */
export function beacon(url) {
    const fd = new FormData();
    fd.append('_token', csrf());
    navigator.sendBeacon?.(url, fd);
}
