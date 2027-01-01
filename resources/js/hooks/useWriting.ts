import { router } from '@inertiajs/react';
import { useSyncExternalStore } from 'react';

/** Whether a write (anything but a GET visit) is on its way to the server. */
let writes = 0;
const listeners = new Set<() => void>();

function count(method: string, step: 1 | -1): void {
    if (method === 'get') {
        return;
    }

    writes = Math.max(0, writes + step);
    listeners.forEach((listener) => listener());
}

router.on('start', (event) => count(event.detail.visit.method, 1));
router.on('finish', (event) => count(event.detail.visit.method, -1));

export const isWriting = () => writes > 0;

function subscribe(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

export function useWriting(): boolean {
    return useSyncExternalStore(subscribe, isWriting, () => false);
}
