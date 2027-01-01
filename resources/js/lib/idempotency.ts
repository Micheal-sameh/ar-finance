import axios from 'axios';
import type { AxiosAdapter, AxiosInstance, InternalAxiosRequestConfig } from 'axios';

/**
 * Client half of the Idempotency-Key pattern (server: EnsureIdempotentRequest).
 *
 * Every write gets a key. Writes with the same method, URL and body that
 * overlap in time share one key, so however they were fired (double click, a
 * handler running twice, Inertia cancelling and re-sending a visit) the server
 * runs the action once. Once a write settles its key is retired, so sending it
 * again later is a new operation.
 *
 * It wraps the adapter rather than using interceptors: the adapter runs exactly
 * once per request actually sent, so a cancelled request cannot leave a key
 * behind to be reused by a later one.
 */

const HEADER = 'Idempotency-Key';
const WRITE_METHODS = new Set(['post', 'put', 'patch', 'delete']);
/** A request with no answer may still be running on the server; its key outlives it this long. */
const RETRY_GRACE_MS = 30_000;

const inFlight = new Map<string, { key: string; users: number }>();

function serializeBody(data: unknown): string {
    if (typeof FormData !== 'undefined' && data instanceof FormData) {
        return JSON.stringify(
            [...data.entries()].map(([name, value]) =>
                typeof value === 'string' ? [name, value] : [name, value.name, value.size, value.lastModified],
            ),
        );
    }

    return typeof data === 'string' ? data : JSON.stringify(data ?? null);
}

/** UUID v4 from getRandomValues: crypto.randomUUID only exists on HTTPS and localhost. */
function newKey(): string {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

function release(print: string, delayMs: number): void {
    const drop = () => {
        const entry = inFlight.get(print);

        if (entry && --entry.users <= 0) {
            inFlight.delete(print);
        }
    };

    if (delayMs > 0) {
        setTimeout(drop, delayMs);
    } else {
        drop();
    }
}

export function installIdempotencyKeys(instance: AxiosInstance = axios): void {
    const original = instance.defaults.adapter;

    instance.defaults.adapter = async (config: InternalAxiosRequestConfig) => {
        const send = (axios.getAdapter as (adapter: typeof original, config: InternalAxiosRequestConfig) => AxiosAdapter)(original, config);
        const method = config.method?.toLowerCase() ?? 'get';

        if (!WRITE_METHODS.has(method) || config.headers.has(HEADER)) {
            return send(config);
        }

        const print = [method, axios.getUri(config), serializeBody(config.data)].join('|');
        const entry = inFlight.get(print) ?? { key: newKey(), users: 0 };
        entry.users++;
        inFlight.set(print, entry);
        config.headers.set(HEADER, entry.key);

        let answered = true;

        try {
            return await send(config);
        } catch (error) {
            answered = Boolean((error as { response?: unknown }).response);
            throw error;
        } finally {
            release(print, answered ? 0 : RETRY_GRACE_MS);
        }
    };
}
