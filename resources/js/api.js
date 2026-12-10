// Tiny fetch wrapper for the Laravel JSON API (same-origin session cookie + CSRF).

function xsrfToken() {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export class ApiError extends Error {
    constructor(message, status, errors, code) {
        super(message);
        this.status = status;
        this.errors = errors || {};
        this.code = code || null; // e.g. "suspended"
    }

    /** First validation message for a field, or the general message. */
    fieldMessage(field) {
        return this.errors[field]?.[0] || this.message;
    }
}

export async function api(path, { method = 'GET', body } = {}) {
    let res;
    const isForm = body instanceof FormData; // file uploads: the browser sets the multipart boundary itself

    try {
        res = await fetch(`/api${path}`, {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': xsrfToken(),
                ...(body && !isForm ? { 'Content-Type': 'application/json' } : {}),
            },
            body: body ? (isForm ? body : JSON.stringify(body)) : undefined,
        });
    } catch {
        throw new ApiError('Cannot reach the server. Check your internet connection.', 0);
    }

    let data = null;
    try {
        data = await res.json();
    } catch {
        // empty or non-JSON body
    }

    if (!res.ok) {
        // The shop owner suspended this account while it was open: tell the app so it can show the right screen.
        if (res.status === 403 && data?.code === 'suspended') window.dispatchEvent(new Event('account-suspended'));

        throw new ApiError(data?.message || 'Something went wrong. Please try again.', res.status, data?.errors, data?.code);
    }

    return data;
}
