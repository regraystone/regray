import { Badge } from '@/components/ui/badge';

/**
 * A quotation sales submitted that waits for the owner's approval: beside the
 * status on the Inquiry and Backlog lists, and on the details pages.
 */
export const AwaitingApprovalBadge = () => (
    <Badge
        variant="outline"
        className="rounded-md px-2 py-0.5 text-[0.65rem] font-bold tracking-[0.05em] whitespace-nowrap uppercase"
        data-status="awaiting-approval"
    >
        Awaiting owner approval
    </Badge>
);
