import { Link } from '@inertiajs/react';
import { ArrowLeft, MessageCircle } from 'lucide-react';
import { StatusBadge } from '@/components/inquiry-status-badge';
import { Button } from '@/components/ui/button';
import { formatPeso } from '@/lib/format-money';
import { startedStatuses } from '@/lib/inquiry-statuses';
import { buildCardActions } from '@/lib/quote-actions';
import { index as inboxIndex } from '@/routes/inbox';
import type { QuoteInquiryDetails } from '@/types/quote';
import { dateTimeFormatter } from './shared';

/**
 * The top of the inquiry details page: the way back to the list, then the
 * reference with its statuses, when it was submitted and the contract total,
 * and on the right the invoice and Message the team.
 *
 * `hideBackOnSmall` is for a page opened from a chat's card or a notification
 * (`?back=`): the workspace's Back returns there on phones and tablets, so
 * this one shows only on a computer.
 */
const InquiryDetailsHeader = ({
    inquiry,
    backHref,
    hideBackOnSmall,
}: {
    inquiry: QuoteInquiryDetails;
    backHref: string;
    hideBackOnSmall: boolean;
}) => (
    <>
        <Button
            asChild
            variant="outline"
            className={`mb-6 w-full sm:w-auto ${hideBackOnSmall ? 'max-lg:hidden' : ''}`}
        >
            <Link href={backHref}>
                <ArrowLeft aria-hidden />
                Back to inquiries
            </Link>
        </Button>

        <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div className="min-w-0 space-y-3">
                {/*
                 * The reference, then at most two statuses beside it: the
                 * inquiry status, the one status shown everywhere (worked
                 * out from the role statuses), and accounting's payment
                 * status once its stage has started. The role statuses
                 * themselves are in the Activity Log.
                 */}
                <div className="flex flex-wrap items-center gap-x-4 gap-y-3">
                    <h1 className="text-2xl font-bold tracking-[-0.03em]">
                        {inquiry.reference}
                    </h1>

                    <div
                        className="flex flex-row flex-nowrap items-center gap-1.5 whitespace-nowrap"
                        data-testid="inquiry-statuses"
                    >
                        {startedStatuses([
                            { group: 'inquiry', status: inquiry.status },
                            {
                                group: 'payment',
                                status: inquiry.paymentStatus,
                            },
                        ]).map((entry) => (
                            <StatusBadge
                                key={entry.group}
                                group={entry.group}
                                status={entry.status}
                            />
                        ))}
                    </div>
                </div>
                {/*
                 * When it was submitted, and beside it, once accounting has
                 * sent the billing statement, the total contract amount.
                 */}
                <div className="flex flex-wrap items-baseline gap-x-8 gap-y-1 text-sm text-secondary-foreground">
                    <p>
                        Submitted{' '}
                        {dateTimeFormatter.format(new Date(inquiry.createdAt))}
                    </p>
                    {inquiry.contractTotal !== null ? (
                        <p>
                            Total amount -{' '}
                            <span className="font-bold text-foreground">
                                {formatPeso(inquiry.contractTotal)}
                            </span>
                        </p>
                    ) : null}
                </div>
            </div>

            {/*
             * Read-only page: the only thing it offers is a way to ask a
             * question, and only where there is a group chat for this
             * inquiry that the reader is in.
             */}
            <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                {buildCardActions(inquiry.actions).map((button) =>
                    button.key === 'invoice' ? (
                        <Button
                            asChild
                            key={button.key}
                            variant={button.variant}
                            className="shrink-0 self-start"
                        >
                            <Link href="#">{button.label}</Link>
                        </Button>
                    ) : null,
                )}

                {inquiry.conversation ? (
                    <Button
                        asChild
                        variant="default"
                        className="shrink-0 self-start"
                    >
                        <Link
                            href={inboxIndex.url({
                                query: {
                                    conversation: String(
                                        inquiry.conversation.id,
                                    ),
                                },
                            })}
                        >
                            <MessageCircle aria-hidden />
                            Message the team
                        </Link>
                    </Button>
                ) : null}
            </div>
        </div>
    </>
);

export default InquiryDetailsHeader;
