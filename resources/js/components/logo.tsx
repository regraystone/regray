import { Link } from '@inertiajs/react';
import BetaBadge from '@/components/beta-badge';
import type { BetaBadgeVariant } from '@/components/beta-badge';
import Wordmark from '@/components/wordmark';
import { cn } from '@/lib/utils';
import { home } from '@/routes';

/** The Regray mark alone, for the collapsed sidebar: a black circle with the name in white. */
const ICON_SRC = '/images/regray_icon.png';

/**
 * The "REGRAY Design Group" wordmark (components/wordmark.tsx), in the current
 * text colour: a parent's `text-white` (the auth pages) or the default
 * foreground (the workspace) sets it, and its font size sets its size (the
 * default here, or one given in `className`). `compact` (the collapsed
 * sidebar) has no room for it, so it shows the Regray mark instead
 * (regray_icon.png), drawn as an image in its own colours.
 *
 * `beta` adds the red Beta tag (components/beta-badge.tsx): `true` or
 * `'pill'` is the "Beta" pill beside the wordmark, `'circle'` a red circle on
 * the logo's corner where the pill would overlap, and `'responsive'` the pill
 * from 480px wide and the circle below. Compact always takes the circle.
 * Only the portal (layouts/workspace-layout.tsx) asks for it: the landing
 * page and the rest of the public site show the logo without it.
 *
 * It always links to `/`, which shows a guest the landing page and sends
 * anyone signed in on to their role's own home page.
 */
const Logo = ({
    className = '',
    compact = false,
    beta = false,
}: {
    className?: string;
    compact?: boolean;
    beta?: boolean | BetaBadgeVariant;
}) => (
    <Link
        href={home()}
        className={cn(
            'relative flex items-center',
            compact ? 'justify-center' : 'gap-2 text-base',
            className,
        )}
        aria-label={
            beta ? 'Regray Design Group Beta home' : 'Regray Design Group home'
        }
    >
        {compact ? (
            <img
                src={ICON_SRC}
                alt=""
                aria-hidden
                className="block size-8 shrink-0"
            />
        ) : (
            <Wordmark />
        )}
        {beta && (
            <BetaBadge
                variant={compact ? 'circle' : beta === true ? 'pill' : beta}
                onMark={compact}
            />
        )}
    </Link>
);

export default Logo;
