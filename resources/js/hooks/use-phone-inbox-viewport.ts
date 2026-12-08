import { useEffect, useState } from 'react';
import { PHONE_INBOX_QUERY, phoneInboxHeight } from '@/lib/inbox-viewport';

/**
 * Keeps the Inbox on screen on a phone while its keyboard comes and goes.
 *
 * A phone's browser scrolls the whole page to bring a focused field above the
 * keyboard, and leaves it scrolled once a message is sent. That pushed the
 * thread's header (back, name, Active …) up under the top bar. So, below
 * `md`: the Inbox is sized to the screen the reader can see
 * (phoneInboxHeight()), and the page is put back at the top whenever it
 * scrolls, the keyboard opens or closes, or a field gains or loses focus. The
 * Inbox scrolls inside itself; the page never needs to.
 *
 * Returns the height to give the Inbox, or undefined (desktop, or not known
 * yet) to leave it to the CSS.
 */
export function usePhoneInboxViewport(): string | undefined {
    const [height, setHeight] = useState<string | undefined>(undefined);

    useEffect(() => {
        const phone = window.matchMedia(PHONE_INBOX_QUERY);
        const viewport = window.visualViewport;
        let frame: number | null = null;

        const settle = (): void => {
            if (frame !== null) {
                window.cancelAnimationFrame(frame);
            }

            frame = window.requestAnimationFrame(() => {
                frame = null;

                if (!phone.matches) {
                    setHeight(undefined);

                    return;
                }

                setHeight(
                    phoneInboxHeight(viewport?.height ?? window.innerHeight),
                );

                if (window.scrollY !== 0) {
                    window.scrollTo(0, 0);
                }
            });
        };

        settle();
        phone.addEventListener('change', settle);
        viewport?.addEventListener('resize', settle);
        viewport?.addEventListener('scroll', settle);
        window.addEventListener('scroll', settle, { passive: true });
        window.addEventListener('focusin', settle);
        window.addEventListener('focusout', settle);

        return () => {
            if (frame !== null) {
                window.cancelAnimationFrame(frame);
            }

            phone.removeEventListener('change', settle);
            viewport?.removeEventListener('resize', settle);
            viewport?.removeEventListener('scroll', settle);
            window.removeEventListener('scroll', settle);
            window.removeEventListener('focusin', settle);
            window.removeEventListener('focusout', settle);
        };
    }, []);

    return height;
}
