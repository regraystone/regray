import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

/**
 * The red "Beta" tag on the logo, while the portal is in beta. Only the
 * portal shows it (the logo's `beta` prop, set in layouts/workspace-layout.tsx);
 * the public site and the sign-in pages do not.
 *
 * Self-contained so it is easy to retire: delete this file, the one
 * `<BetaBadge />` line in components/logo.tsx and the `beta` prop.
 *
 * Where the "Beta" pill would not fit beside the wordmark it would overlap
 * what is next to it, so there the tag is a red circle on the logo's top
 * right corner instead, which takes no room:
 * - `pill`: always the pill (only where the space is known to be there).
 * - `circle`: always the circle: the collapsed sidebar's mark, and the
 *   sidebar and phone menu, whose width the wordmark already fills.
 * - `responsive`: the pill from 480px wide, the circle below: the top bar on
 *   phones, where the account, bell and menu buttons leave the wordmark no
 *   room for it on a narrow screen.
 *
 * `onMark` is the round Regray mark (the collapsed sidebar), whose corner is
 * nearer the edge than the wordmark's capitals.
 */
export type BetaBadgeVariant = 'pill' | 'circle' | 'responsive';

const BetaCircle = ({
    onMark = false,
    className,
}: {
    onMark?: boolean;
    className?: string;
}) => (
    <span
        className={cn(
            'pointer-events-none absolute size-2 rounded-full bg-destructive ring-2 ring-background',
            onMark ? '-top-0.5 -right-0.5' : '-top-1 -right-1',
            className,
        )}
        title="Beta"
        data-testid="beta-badge"
    >
        <span className="sr-only">Beta</span>
    </span>
);

const BetaPill = ({ className }: { className?: string }) => (
    <Badge
        variant="destructive"
        className={cn(
            'rounded-md px-1.5 py-0 text-[0.6rem] leading-4 font-bold tracking-[0.08em] uppercase',
            className,
        )}
        data-testid="beta-badge"
    >
        Beta
    </Badge>
);

const BetaBadge = ({
    variant = 'pill',
    onMark = false,
}: {
    variant?: BetaBadgeVariant;
    onMark?: boolean;
}) => {
    if (variant === 'circle') {
        return <BetaCircle onMark={onMark} />;
    }

    if (variant === 'responsive') {
        return (
            <>
                <BetaCircle className="min-[480px]:hidden" />
                <BetaPill className="max-[479px]:hidden" />
            </>
        );
    }

    return <BetaPill />;
};

export default BetaBadge;
