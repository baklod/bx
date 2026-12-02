/**
 * Cross-tab authentication synchronization.
 *
 * Laravel session cookies are already shared across same-origin tabs.
 * This module keeps each tab's client UI in sync when login, logout, or
 * session expiry happens in another tab.
 */

const STORAGE_KEY = 'dms-auth-user';
const CHANNEL_NAME = 'dms-auth';

function readStoredUserId() {
    try {
        const value = window.localStorage.getItem(STORAGE_KEY);
        if (value === null || value === '') {
            return null;
        }

        const id = Number(value);
        return Number.isFinite(id) ? id : null;
    } catch {
        return null;
    }
}

function writeStoredUserId(userId) {
    const next = userId ? String(userId) : '';

    try {
        if (window.localStorage.getItem(STORAGE_KEY) === next) {
            return false;
        }

        window.localStorage.setItem(STORAGE_KEY, next);
        return true;
    } catch {
        return false;
    }
}

function broadcast(message) {
    try {
        const channel = new BroadcastChannel(CHANNEL_NAME);
        channel.postMessage(message);
        channel.close();
    } catch {
        // BroadcastChannel may be unavailable in older browsers.
    }
}

/**
 * Persist the current auth user id and notify other tabs when it changes.
 */
export function syncAuthState(userId) {
    const normalized = userId ?? null;
    const changed = writeStoredUserId(normalized);

    if (changed) {
        broadcast({
            type: normalized ? 'login' : 'logout',
            userId: normalized,
            at: Date.now(),
        });
    }

    return normalized;
}

/**
 * Force a logout signal to other tabs (e.g. before a full-page logout redirect).
 */
export function signalLogout() {
    writeStoredUserId(null);
    broadcast({ type: 'logout', userId: null, at: Date.now() });
}

/**
 * Subscribe to auth changes from other same-origin tabs.
 * Returns an unsubscribe function.
 */
export function subscribeAuthSync(onChange) {
    const handle = (userId) => {
        onChange(userId ?? null);
    };

    let channel = null;
    try {
        channel = new BroadcastChannel(CHANNEL_NAME);
        channel.onmessage = (event) => {
            const data = event?.data;
            if (!data || typeof data !== 'object') {
                return;
            }

            if (data.type === 'logout') {
                handle(null);
                return;
            }

            if (data.type === 'login') {
                handle(data.userId ?? readStoredUserId());
            }
        };
    } catch {
        channel = null;
    }

    const onStorage = (event) => {
        if (event.key !== STORAGE_KEY) {
            return;
        }

        handle(readStoredUserId());
    };

    window.addEventListener('storage', onStorage);

    return () => {
        window.removeEventListener('storage', onStorage);
        try {
            channel?.close();
        } catch {
            // ignore
        }
    };
}

/**
 * Ask the server whether the shared session cookie is still authenticated.
 */
export async function fetchSessionStatus() {
    const { data } = await window.axios.get('/session/check', {
        headers: { Accept: 'application/json' },
    });

    return {
        authenticated: Boolean(data?.authenticated),
        userId: data?.user_id ?? null,
    };
}
