import { Download, EllipsisVertical, PlusSquare, Share } from 'lucide-react';
import { useEffect, useState, useSyncExternalStore } from 'react';
import { Button } from '@/Components/ui/Button';
import { Modal } from '@/Components/ui/Modal';
import { canPromptInstall, isAndroid, isIosSafari, isStandalone, promptInstall, subscribeToInstallPrompt } from '@/lib/pwaInstall';

const DISMISSED_KEY = 'af.installPromptDismissed';

function wasDismissedThisSession(): boolean {
    try {
        return sessionStorage.getItem(DISMISSED_KEY) === '1';
    } catch {
        return false;
    }
}

/**
 * Offers to install the app once per browser session, right after login
 * (it lives in the authenticated layout). Hidden when already installed.
 */
export function InstallPrompt() {
    const canInstall = useSyncExternalStore(subscribeToInstallPrompt, canPromptInstall, () => false);
    const showIosSteps = isIosSafari();
    const showAndroidSteps = isAndroid();
    const [open, setOpen] = useState(false);
    const [dismissed, setDismissed] = useState(wasDismissedThisSession);

    useEffect(() => {
        if (!dismissed && !isStandalone() && (canInstall || showIosSteps || showAndroidSteps)) {
            setOpen(true);
        }
    }, [canInstall, showIosSteps, showAndroidSteps, dismissed]);

    function close() {
        try {
            sessionStorage.setItem(DISMISSED_KEY, '1');
        } catch {
            // storage unavailable: the prompt may reappear on the next page load
        }

        setDismissed(true);
        setOpen(false);
    }

    async function install() {
        await promptInstall();
        close();
    }

    return (
        <Modal
            open={open}
            onClose={close}
            title="Install Avarewase Finance"
            footer={
                <>
                    <Button variant="outline" onClick={close}>
                        Not now
                    </Button>
                    {canInstall && (
                        <Button leadingIcon={<Download size={15} />} onClick={install}>
                            Install app
                        </Button>
                    )}
                </>
            }
        >
            <p style={{ fontSize: '14px', color: 'var(--af-text)' }}>
                Install the app for quick access from your home screen or desktop, in its own window.
            </p>
            {!canInstall && showIosSteps && (
                <ol className="ps-3 mb-0" style={{ fontSize: '13px', color: 'var(--af-label)', display: 'grid', gap: '8px' }}>
                    <li>
                        Tap the Share button <Share size={15} style={{ verticalAlign: '-3px' }} aria-label="Share" /> in Safari's toolbar.
                    </li>
                    <li>
                        Scroll down and tap <strong>Add to Home Screen</strong> <PlusSquare size={15} style={{ verticalAlign: '-3px' }} aria-hidden="true" />.
                    </li>
                    <li>
                        Tap <strong>Add</strong> in the top corner.
                    </li>
                </ol>
            )}
            {!canInstall && !showIosSteps && showAndroidSteps && (
                <ol className="ps-3 mb-0" style={{ fontSize: '13px', color: 'var(--af-label)', display: 'grid', gap: '8px' }}>
                    <li>
                        Tap the browser menu <EllipsisVertical size={15} style={{ verticalAlign: '-3px' }} aria-label="Menu" />.
                    </li>
                    <li>
                        Choose <strong>Install app</strong> (or <strong>Add to Home screen</strong>).
                    </li>
                </ol>
            )}
        </Modal>
    );
}
