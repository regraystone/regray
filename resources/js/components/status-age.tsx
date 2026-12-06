import { Clock } from 'lucide-react';
import { useEffect, useState } from 'react';
import { TONE_CLASSES } from '@/components/inquiry-status-badge';
import { statusAgeLabel, statusAgeTone } from '@/lib/status-age';
import { cn } from '@/lib/utils';

/**
 * How long something has stood without a change: a clock and "1d 5h" (in
 * full, "No change for 1d 5h", on hover and to a screen reader), counted again
 * every minute: grey under a day, amber from a day, red from a week. Beside
 * the inquiry's Activity Log title, and on open back jobs.
 */
const StatusAge = ({
    since,
    testId = 'inquiry-status-age',
}: {
    since: string;
    testId?: string;
}) => {
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        const timer = window.setInterval(() => setNow(Date.now()), 60_000);

        return () => window.clearInterval(timer);
    }, []);

    const label = statusAgeLabel(since, now);

    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center gap-1 rounded-md border px-2 py-0.5 text-[0.65rem] font-bold tracking-normal whitespace-nowrap normal-case',
                TONE_CLASSES[statusAgeTone(since, now)],
            )}
            title={`No change for ${label}`}
            data-testid={testId}
        >
            <Clock className="size-3 shrink-0" aria-hidden />
            <span className="sr-only">No change for </span>
            {label}
        </span>
    );
};

export default StatusAge;
