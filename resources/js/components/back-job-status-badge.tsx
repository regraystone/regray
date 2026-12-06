import { Check } from 'lucide-react';
import { TONE_CLASSES } from '@/components/inquiry-status-badge';
import { Badge } from '@/components/ui/badge';
import {
    BACK_JOB_STATUS_LABELS,
    backJobStatusTone,
    type BackJobStatus,
} from '@/lib/back-job-statuses';
import { cn } from '@/lib/utils';

/**
 * A back job's status as a badge, drawn as an inquiry's status is: its own
 * colour, a tick once completed, and struck through once declined or
 * cancelled.
 */
const BackJobStatusBadge = ({ status }: { status: BackJobStatus }) => (
    <Badge
        variant="outline"
        className={cn(
            'gap-1 rounded-md px-2 py-0.5 text-[0.65rem] font-bold tracking-[0.05em] whitespace-nowrap uppercase',
            TONE_CLASSES[backJobStatusTone(status)],
        )}
        data-back-job-status={status}
    >
        {status === 'completed' ? (
            <Check className="size-3" aria-hidden />
        ) : null}
        <span
            className={
                status === 'declined' || status === 'cancelled'
                    ? 'line-through'
                    : undefined
            }
        >
            {BACK_JOB_STATUS_LABELS[status]}
        </span>
    </Badge>
);

export default BackJobStatusBadge;
