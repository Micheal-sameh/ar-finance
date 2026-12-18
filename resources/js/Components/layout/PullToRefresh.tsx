import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

/** Distance (px) the indicator must be pulled before releasing triggers a refresh. */
const THRESHOLD = 70;
/** Furthest the indicator travels, however far the finger moves. */
const MAX_PULL = 110;
/** Finger travel is damped so the pull feels elastic. */
const RESISTANCE = 0.5;

/** True when something between the touch target and the page can still scroll up itself. */
function isInsideScrolledContainer(target: EventTarget | null): boolean {
    let element = target instanceof Element ? target : null;

    while (element && element !== document.body) {
        const overflowY = getComputedStyle(element).overflowY;

        if ((overflowY === 'auto' || overflowY === 'scroll') && element.scrollTop > 0) {
            return true;
        }

        element = element.parentElement;
    }

    return false;
}

function isFormControl(target: EventTarget | null): boolean {
    return target instanceof Element && target.closest('input, textarea, select, [contenteditable="true"], [role="dialog"]') !== null;
}

/**
 * Touch "pull down to refresh" for the installed PWA, which has no browser
 * chrome and so no native reload gesture. Releasing past the threshold
 * reloads the current page's props through Inertia (no full page load, so
 * form state and scroll position survive). Mounted once in the app layout.
 */
export function PullToRefresh() {
    const [pull, setPull] = useState(0);
    const [refreshing, setRefreshing] = useState(false);
    const startY = useRef<number | null>(null);
    const pullRef = useRef(0);
    const refreshingRef = useRef(false);

    useEffect(() => {
        // Our indicator replaces the browser's own pull-to-refresh and rubber-banding.
        document.documentElement.style.overscrollBehaviorY = 'contain';

        function setPullDistance(distance: number) {
            pullRef.current = distance;
            setPull(distance);
        }

        function onTouchStart(event: TouchEvent) {
            const atTop = window.scrollY <= 0;

            startY.current =
                atTop && !refreshingRef.current && event.touches.length === 1 && !isFormControl(event.target) && !isInsideScrolledContainer(event.target)
                    ? event.touches[0].clientY
                    : null;
        }

        function onTouchMove(event: TouchEvent) {
            if (startY.current === null) {
                return;
            }

            const distance = event.touches[0].clientY - startY.current;

            if (distance <= 0) {
                if (pullRef.current !== 0) {
                    setPullDistance(0);
                }

                return;
            }

            // Only now is it a pull, so stop the page itself from scrolling/bouncing.
            if (event.cancelable) {
                event.preventDefault();
            }

            setPullDistance(Math.min(distance * RESISTANCE, MAX_PULL));
        }

        function onTouchEnd() {
            if (startY.current === null) {
                return;
            }

            startY.current = null;

            if (pullRef.current < THRESHOLD) {
                setPullDistance(0);

                return;
            }

            refreshingRef.current = true;
            setRefreshing(true);
            setPullDistance(THRESHOLD * 0.75);

            router.reload({
                onFinish: () => {
                    refreshingRef.current = false;
                    setRefreshing(false);
                    setPullDistance(0);
                },
            });
        }

        document.addEventListener('touchstart', onTouchStart, { passive: true });
        document.addEventListener('touchmove', onTouchMove, { passive: false });
        document.addEventListener('touchend', onTouchEnd, { passive: true });
        document.addEventListener('touchcancel', onTouchEnd, { passive: true });

        return () => {
            document.documentElement.style.overscrollBehaviorY = '';
            document.removeEventListener('touchstart', onTouchStart);
            document.removeEventListener('touchmove', onTouchMove);
            document.removeEventListener('touchend', onTouchEnd);
            document.removeEventListener('touchcancel', onTouchEnd);
        };
    }, []);

    if (pull === 0 && !refreshing) {
        return null;
    }

    const progress = Math.min(pull / THRESHOLD, 1);

    return (
        <div
            className="af-ptr"
            role="status"
            aria-live="polite"
            aria-label={refreshing ? 'Refreshing' : 'Pull to refresh'}
            style={{ transform: `translate(-50%, ${pull - 44}px)`, opacity: refreshing ? 1 : progress }}
        >
            <svg
                className={refreshing ? 'af-ptr-spin' : undefined}
                width="20"
                height="20"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth="2.4"
                strokeLinecap="round"
                strokeLinejoin="round"
                style={refreshing ? undefined : { transform: `rotate(${progress * 270}deg)` }}
                aria-hidden="true"
            >
                <path d="M21 12a9 9 0 1 1-3-6.7" />
                <path d="M21 4v5h-5" />
            </svg>
        </div>
    );
}
