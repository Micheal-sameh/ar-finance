interface BeforeInstallPromptEvent extends Event {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

type Listener = () => void;

let deferredPrompt: BeforeInstallPromptEvent | null = null;
const listeners = new Set<Listener>();

function notify(): void {
    listeners.forEach((listener) => listener());
}

/**
 * The browser fires `beforeinstallprompt` once, usually on the login page,
 * long before the post-login layout mounts, so it is captured at module
 * load and handed to whichever component asks for it later.
 */
if (typeof window !== 'undefined') {
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt = event as BeforeInstallPromptEvent;
        notify();
    });

    window.addEventListener('appinstalled', () => {
        deferredPrompt = null;
        notify();
    });
}

export function subscribeToInstallPrompt(listener: Listener): () => void {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
}

export function canPromptInstall(): boolean {
    return deferredPrompt !== null;
}

export function isStandalone(): boolean {
    return window.matchMedia('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true;
}

export function isIosSafari(): boolean {
    const ua = navigator.userAgent;

    return /iphone|ipad|ipod/i.test(ua) && /safari/i.test(ua) && !/crios|fxios|edgios/i.test(ua);
}

export function isAndroid(): boolean {
    return /android/i.test(navigator.userAgent);
}

export async function promptInstall(): Promise<boolean> {
    if (deferredPrompt === null) {
        return false;
    }

    const prompt = deferredPrompt;
    deferredPrompt = null;
    await prompt.prompt();
    const choice = await prompt.userChoice;
    notify();

    return choice.outcome === 'accepted';
}
