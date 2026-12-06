import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { changeFrom, comparedTo, formatFigure } from '@/lib/overview';
import { cn } from '@/lib/utils';
import type { OverviewFigure } from '@/types/overview';

/**
 * One number, and how it moved from the same number of days just before. A
 * card that counts a list opens it; the section's headline card is black.
 */
export const FigureCard = ({
    figure,
    days,
}: {
    figure: OverviewFigure;
    days: number;
}) => {
    const change = changeFrom(figure.value, figure.previous, figure.format);
    const quiet = figure.emphasis
        ? 'text-background/75'
        : 'text-secondary-foreground';
    const className = cn(
        'flex min-w-0 flex-col gap-1 border p-3 sm:p-4',
        figure.emphasis
            ? 'border-foreground bg-foreground text-background'
            : 'border-sidebar-border',
        figure.url &&
            (figure.emphasis
                ? 'transition-opacity hover:opacity-90'
                : 'transition-colors hover:border-foreground/40 hover:bg-muted/40'),
    );
    const body = (
        <>
            <p
                className={cn(
                    'text-xs font-bold tracking-[0.05em] uppercase',
                    quiet,
                )}
            >
                {figure.label}
            </p>
            <p className="text-xl leading-tight font-bold tracking-[-0.03em] break-words sm:text-2xl">
                {formatFigure(figure.value, figure.format)}
            </p>
            {change ? (
                <p className={cn('text-xs', quiet)}>
                    <span
                        className={cn(
                            'font-semibold',
                            change.direction === 'same'
                                ? quiet
                                : figure.emphasis
                                  ? 'text-background'
                                  : 'text-foreground',
                        )}
                    >
                        {change.text}
                    </span>{' '}
                    {change.direction === 'same' ? '' : comparedTo(days)}
                </p>
            ) : null}
            {figure.note ? (
                <p className={cn('text-xs', quiet)}>{figure.note}</p>
            ) : null}
        </>
    );

    return figure.url ? (
        <Link
            href={figure.url}
            className={className}
            data-testid={`figure-${figure.key}`}
        >
            {body}
        </Link>
    ) : (
        <div className={className} data-testid={`figure-${figure.key}`}>
            {body}
        </div>
    );
};

/** A part of a section, with its heading. */
export const Panel = ({
    title,
    action,
    children,
    className,
}: {
    title: string;
    action?: ReactNode;
    children: ReactNode;
    className?: string;
}) => (
    <section
        className={cn(
            'min-w-0 border border-sidebar-border p-4 sm:p-5',
            className,
        )}
    >
        <div className="mb-3 flex items-baseline justify-between gap-2">
            <h3 className="text-sm font-bold">{title}</h3>
            {action}
        </div>
        {children}
    </section>
);
