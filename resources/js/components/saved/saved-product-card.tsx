import { Link } from '@inertiajs/react';
import { Heart, ImageOff } from 'lucide-react';

/**
 * A saved piece as Sir Mark's concept draws it: a rounded card with its
 * picture across the top, its name, then its maker and kind ("Regray Stone •
 * Onyx", "Cucine Lube • Kitchen"). The heart on the picture, always shown,
 * takes it out of Saved. An archived brand's piece has no page left, so its
 * card does not open.
 */
export default function SavedProductCard({
    name,
    thumbnail,
    detail,
    href,
    onUnsave,
}: {
    name: string;
    thumbnail: string | null;
    detail: string;
    href?: string;
    onUnsave?: () => void;
}) {
    const body = (
        <>
            <div className="relative aspect-[4/3] w-full overflow-hidden bg-muted">
                {thumbnail ? (
                    <img
                        src={thumbnail}
                        alt=""
                        loading="lazy"
                        decoding="async"
                        className="absolute inset-0 size-full object-cover transition-transform duration-300 group-hover:scale-105"
                    />
                ) : (
                    <div
                        className="absolute inset-0 grid place-items-center text-secondary-foreground/50"
                        aria-hidden
                    >
                        <ImageOff className="size-8" />
                    </div>
                )}
            </div>
            <div className="px-3.5 pt-3 pb-3.5 sm:px-4">
                <span
                    className="line-clamp-2 text-[0.9375rem] leading-snug font-semibold break-words sm:text-base"
                    title={name}
                >
                    {name}
                </span>
                <span className="mt-1 block truncate text-[0.8125rem] text-secondary-foreground sm:text-sm">
                    {detail}
                </span>
            </div>
        </>
    );

    return (
        <article className="group relative h-full overflow-hidden rounded-xl border border-border bg-background transition-shadow hover:shadow-[0_8px_24px_rgb(0_0_0/0.08)]">
            {href ? (
                <Link href={href} className="block h-full">
                    {body}
                </Link>
            ) : (
                body
            )}
            {onUnsave ? (
                <button
                    type="button"
                    onClick={onUnsave}
                    aria-pressed
                    aria-label={`Remove ${name} from saved`}
                    className="absolute top-2.5 right-2.5 grid size-9 cursor-pointer place-items-center rounded-full bg-background/90 shadow-sm backdrop-blur-sm transition-transform hover:scale-105 active:scale-90"
                >
                    <Heart
                        className="size-[1.125rem] fill-red-500 text-red-500"
                        aria-hidden
                    />
                </button>
            ) : null}
        </article>
    );
}
