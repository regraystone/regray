import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import { ActivityLogCard } from '@/components/inquiry-details/activity-log';
import {
    BackJobActivityGroups,
    BackJobMoneyCards,
    BackJobsTab,
    type InquiryBackJob,
} from '@/components/inquiry-details/back-jobs-tab';
import InquiryDetailsHeader from '@/components/inquiry-details/header';
import {
    DocumentsCard,
    PaymentRecordsCard,
} from '@/components/inquiry-details/money-cards';
import { OnlinePaymentCard } from '@/components/inquiry-details/online-payment-card';
import {
    AssignedStaffCard,
    ClientAccountCard,
    CoordinatorCard,
} from '@/components/inquiry-details/people-cards';
import {
    ProjectCard,
    ProjectsSummary,
    SiteCard,
} from '@/components/inquiry-details/project-section';
import {
    DetailsTabList,
    DetailsTabPanel,
    useDetailsTab,
    type DetailsTab,
} from '@/components/inquiry-details/tabs';
import { QuotationApprovalPanel } from '@/components/quotation-approval-panel';
import WalkInInquiryCard from '@/components/walk-in-inquiry-card';
import { usePermissions } from '@/hooks/use-permissions';
import { permissions } from '@/layouts/workspace-layout';
import { backFromUrl } from '@/lib/back-target';
import { index as inquiryIndex } from '@/routes/inquiry';
import {
    approve as approveQuotation,
    reject as rejectQuotation,
    withdraw as withdrawQuotation,
} from '@/routes/inquiries/quotation-approvals';
import { index as quoteIndex } from '@/routes/quote';
import type { QuoteInquiryDetails } from '@/types/quote';

type InquiryDetailsProps = {
    inquiry: QuoteInquiryDetails;
    auth: { roles: string[] };
    /** Staff who read the Backlog only. */
    backJobs?: InquiryBackJob[];
    canLogBackJob?: boolean;
};

/** The tabs of the page, by their `?tab=` value. */
type InquiryTab = 'overview' | 'back-jobs' | 'activity' | 'documents';

/**
 * One inquiry, for its client (from Quote) or for staff (from Inquiry): the
 * header, then the tabs (the open one kept in `?tab=`):
 *
 * - **Overview** (the default): its projects and their site, beside who is on it: the
 *   walk-in, the client account, the service coordinator and the assigned
 *   staff.
 * - **Back jobs** (staff who read the Backlog): its after-sales concerns.
 * - **Activity**: the activity log, then (for staff) a divider and each back
 *   job's own log.
 * - **Documents & payments**: online payments (paying, requests and
 *   receipts, OnlinePaymentCard), the payment records and the shared documents.
 *
 * A quotation waiting for the owner's approval sits above the tabs, for the
 * owner to approve or reject and for sales to see (QuotationApprovalPanel).
 *
 * The cards are in components/inquiry-details/.
 */
const InquiryDetails = () => {
    const { inquiry, auth, backJobs, canLogBackJob } =
        usePage<InquiryDetailsProps>().props;
    const isClient = auth.roles.includes('client');
    const { can } = usePermissions();

    /*
     * The page hangs off whichever list this reader works from, and the two are
     * guarded separately, so the way back follows the permission rather than the
     * URL that happened to get here. A staff user who reached the quote URL has
     * no quote list to go back to, and vice versa.
     */
    const listHref = can(permissions.quotationsView)
        ? quoteIndex.url()
        : inquiryIndex.url();
    const openedFrom = backFromUrl(usePage().url);
    /*
     * Opened from that list, Back returns to it as it was left: the brand open
     * on Quotations, its search and filters, and its own way back (Quotations
     * opened from Profile goes back to Profile).
     */
    const backHref =
        openedFrom !== null && openedFrom.split(/[?#]/)[0] === listHref
            ? openedFrom
            : listHref;

    const documentCount = inquiry.documents.reduce(
        (total, group) => total + group.files.length,
        0,
    );
    const tabs = useMemo<DetailsTab<InquiryTab>[]>(
        () => [
            { value: 'overview', label: 'Overview' },
            ...(backJobs === undefined
                ? []
                : [
                      {
                          value: 'back-jobs' as const,
                          label: 'Back jobs',
                          count: backJobs.length,
                      },
                  ]),
            {
                value: 'activity',
                label: 'Activity',
                // The log, its Submitted entry included.
                count: inquiry.history.length + 1,
            },
            {
                value: 'documents',
                label: 'Documents & payments',
                count: documentCount,
            },
        ],
        [inquiry.history.length, documentCount, backJobs],
    );
    const [tab, setTab] = useDetailsTab(tabs);

    return (
        <div className="w-full">
            <InquiryDetailsHeader
                inquiry={inquiry}
                backHref={backHref}
                hideBackOnSmall={openedFrom !== null}
            />

            {inquiry.pendingQuotation ? (
                <QuotationApprovalPanel
                    pending={inquiry.pendingQuotation}
                    urls={{
                        approve: approveQuotation.url({
                            reference: inquiry.reference,
                            approval: inquiry.pendingQuotation.id,
                        }),
                        reject: rejectQuotation.url({
                            reference: inquiry.reference,
                            approval: inquiry.pendingQuotation.id,
                        }),
                        withdraw: withdrawQuotation.url({
                            reference: inquiry.reference,
                            approval: inquiry.pendingQuotation.id,
                        }),
                    }}
                />
            ) : null}

            <DetailsTabList tabs={tabs} active={tab} onChange={setTab} />

            {tab === 'overview' ? (
                <DetailsTabPanel value="overview">
                    {/*
                     * The people are written first so that below `lg` they read
                     * before the project; the order classes put the project
                     * back on the left once there is room for both.
                     */}
                    <div className="grid gap-x-6 gap-y-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                        <aside className="space-y-6 lg:order-2">
                            {inquiry.walkIn ? (
                                <WalkInInquiryCard
                                    reference={inquiry.reference}
                                    walkIn={inquiry.walkIn}
                                />
                            ) : null}
                            {inquiry.clientAccount ? (
                                <ClientAccountCard
                                    client={inquiry.clientAccount}
                                />
                            ) : null}
                            {inquiry.coordinator ? (
                                <CoordinatorCard
                                    coordinator={inquiry.coordinator}
                                    isClient={isClient}
                                />
                            ) : null}
                            <AssignedStaffCard
                                staff={inquiry.assignedStaff}
                                reference={inquiry.reference}
                                reassignment={inquiry.staffReassignment}
                            />
                        </aside>

                        <div className="min-w-0 space-y-6 lg:order-1">
                            <ProjectsSummary projects={inquiry.projects} />
                            {inquiry.projects.map((project, index) => (
                                <ProjectCard
                                    key={project.id}
                                    project={project}
                                    index={index}
                                    ofMany={inquiry.projects.length}
                                />
                            ))}
                            <SiteCard site={inquiry.site} />
                        </div>
                    </div>
                </DetailsTabPanel>
            ) : null}

            {tab === 'back-jobs' && backJobs !== undefined ? (
                <DetailsTabPanel value="back-jobs">
                    <BackJobsTab
                        reference={inquiry.reference}
                        client={
                            inquiry.clientAccount?.name ??
                            inquiry.walkIn?.client.name ??
                            ''
                        }
                        backJobs={backJobs}
                        canLog={canLogBackJob ?? false}
                    />
                </DetailsTabPanel>
            ) : null}

            {tab === 'activity' ? (
                <DetailsTabPanel value="activity">
                    <div className="max-w-3xl space-y-6">
                        <ActivityLogCard
                            history={inquiry.history}
                            createdAt={inquiry.createdAt}
                            showsAge={
                                !isClient &&
                                inquiry.status !== 'closed' &&
                                inquiry.status !== 'cancelled'
                            }
                        />
                        <BackJobActivityGroups backJobs={backJobs ?? []} />
                    </div>
                </DetailsTabPanel>
            ) : null}

            {tab === 'documents' ? (
                <DetailsTabPanel value="documents">
                    <div className="grid items-start gap-6 lg:grid-cols-2">
                        {inquiry.onlinePayment ? (
                            <OnlinePaymentCard panel={inquiry.onlinePayment} />
                        ) : null}
                        <DocumentsCard documents={inquiry.documents} />
                        {inquiry.payments.length > 0 ? (
                            <PaymentRecordsCard payments={inquiry.payments} />
                        ) : (
                            <p className="rounded-md border border-dashed border-sidebar-border p-4 text-sm text-secondary-foreground sm:p-5">
                                Payment records appear here once the billing
                                statement is sent.
                            </p>
                        )}
                        <BackJobMoneyCards backJobs={backJobs ?? []} />
                    </div>
                </DetailsTabPanel>
            ) : null}
        </div>
    );
};

export default InquiryDetails;
