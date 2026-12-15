import type {
    ActivityEntry,
    InquiryStatus,
    PaymentStatus,
    ProcessStatus,
    SalesStatus,
    SharedDocumentType,
} from '@/lib/inquiry-statuses';
import type { PendingQuotation } from '@/components/quotation-approval-panel';
import type { FeeRule } from '@/lib/convenience-fee';
import type { PhAddressPayload } from '@/lib/ph-address';
import type { QuoteActions } from '@/lib/quote-actions';
import type { QuoteFilters } from '@/lib/quote-filters';
import type {
    PaymentMethodOption,
    PaymentRequestStatus,
} from '@/types/message';

/** One inquiry card, as `ClientInquiryResource` sends it. */
export type QuoteInquiry = {
    reference: string;
    /** The display status: the one status shown for the inquiry. */
    status: InquiryStatus;
    /**
     * The Quotations tab it is under (App\Enums\QuoteTab), which colours its
     * status and names its main button; null when cancelled or being refunded.
     */
    stage: 'pending' | 'quoted' | 'accepted' | null;
    /** Null until accounting's stage starts, when the client approves the quotation. */
    paymentStatus: PaymentStatus | null;
    createdAt: string;
    title: string;
    stones: Array<{ slug: string; name: string; thumbnail: string }>;
    /** The service it asks for, when it has one. */
    services: Array<{ id: string; name: string }>;
    /** Its stones' brands, else the brands the client picked; empty with neither. */
    brands: Array<{ slug: string; name: string }>;
    /** Which buttons the card shows, and which can be pressed. */
    actions: QuoteActions;
};

/** One brand on the Quotations page: how many of the client's quotations are under it. */
export type QuoteBrand = {
    /** The brand's slug, or `none` for the quotations with no brand yet. */
    slug: string;
    name: string;
    count: number;
    /** When the latest of them was sent. */
    latestAt: string;
};

export type QuotePageProps = {
    /** Absent only before the first response has arrived. */
    inquiries?: { data: QuoteInquiry[] };
    hasMore: boolean;
    filters: QuoteFilters;
    statusOptions: string[];
    /** The brands under the tab and search, the most recent first. */
    brands: QuoteBrand[];
    /** The brand open (`?brand=`), or null on the list of brands. */
    brand: { slug: string; name: string } | null;
    /** With a brand open: the list of brands as it was left, where Back goes. */
    returnTo: string | null;
};

/**
 * One stored file on the details page: a client attachment or a document the
 * team shared. `url` previews it; with `?download=1` it is saved instead.
 */
export type StoredInquiryFile = {
    id: string;
    /** The uploader's own file name, for display only. */
    name: string;
    sizeBytes: number;
    mimeType: string;
    url: string;
    /** Whether the browser may show it in a tab; otherwise it is download-only. */
    previewable: boolean;
    /** When the file was uploaded, not when its status update was. */
    uploadedAt: string;
    /** Such as "PDF" or "JPG". */
    format: string;
};

/** One inquiry on the details page, as `InquiryDetailsResource` sends it. */
/**
 * The Online payments panel on an inquiry's page (InquiryPaymentPanel):
 * what is owed, the requests and the receipts, and what this reader may do.
 * Amounts are whole centavos.
 */
export type OnlinePaymentPanel = {
    owed: number;
    openRequested: number;
    minimum: number;
    canRequest: boolean;
    requestUrl: string | null;
    canPay: boolean;
    payUrl: string | null;
    feeRules: FeeRule[];
    qrphMax: number;
    requests: Array<{
        id: number;
        label: string;
        note: string | null;
        amount: number;
        status: PaymentRequestStatus;
        statusLabel: string;
        cancelReason: string | null;
        /** Staff only: who asked. */
        requestedBy: string | null;
        createdAt: string;
        paidAt: string | null;
        /** The client's figures for paying it, while they may. */
        methods: PaymentMethodOption[];
        /** Accounting's Withdraw, while it is open. */
        cancelUrl: string | null;
    }>;
    receipts: Array<{
        id: number;
        receiptNumber: string;
        amount: number;
        fee: number;
        total: number;
        method: string;
        paidAt: string | null;
        paymongoReference: string;
    }>;
};

export type QuoteInquiryDetails = {
    reference: string;
    /** The display status: the one status shown for the inquiry. */
    status: InquiryStatus;
    /** Null until the inquiry's lead is won. */
    salesStatus: SalesStatus | null;
    /** Null, with `processStatus`, until the client approves the quotation. */
    paymentStatus: PaymentStatus | null;
    processStatus: ProcessStatus | null;
    createdAt: string;
    /** The total contract amount, such as "1250.00", once accounting has billed it. */
    contractTotal: string | null;
    /**
     * The client's activity log, oldest first: every change to sales, payment
     * and logistics, a stage starting included, and `inquiry` `cancelled` when
     * the inquiry was cancelled with its lead. Nothing about the lead itself.
     * `by` (who made the change) and `note` (what they wrote with it) are
     * sent to staff only, each null when there is none; the client's entries
     * never carry them. Staff also get a `coordinator` entry each time the
     * closed inquiry was given a service coordinator, with their name, and a
     * `staff` `reassigned` entry each time the admin replaced one of its
     * assigned staff.
     */
    history: Array<
        ActivityEntry & {
            at: string;
            by?: { name: string; roleLabel: string | null } | null;
            note?: string | null;
            /** On a `coordinator` entry: who was made coordinator. */
            coordinator?: string;
            /** On a `staff` entry: "Maria Lopez in place of Juan Cruz (Sales Representative)". */
            reassigned?: string;
        }
    >;
    /**
     * The payment records, oldest first: the total contract amount billed when
     * payment moved to awaiting, then each payment (or refund): its amount,
     * the balance owed before it and the balance remaining after it. Empty
     * until payment has started. Amounts are strings such as "1250.00".
     */
    payments: Array<{
        id: string;
        kind: 'contract' | 'payment' | 'refund';
        amount: string;
        /** How a payment was made ("Cash", "Bank transfer", "Check", "Online"); null on the contract entry, a refund, and payments from before. */
        method: string | null;
        /** What was owed before this payment (for a refund, what was held); null on the contract entry. */
        currentBalance: string | null;
        /** What is owed after it (for a refund, what is still held); null on the contract entry. */
        remainingBalance: string | null;
        at: string;
    }>;
    /** Paying online through PayMongo; null when none of it applies to this reader. */
    onlinePayment: OnlinePaymentPanel | null;
    /**
     * The documents the team has shared, one group per status update, oldest
     * first: each quotation, the billing statement, and each payment's
     * receipts and invoice. Staff are also sent the job order, which is
     * internal and never sent to the client.
     */
    documents: Array<{
        id: string;
        /** The update the files came with; null for files with none. */
        status: string | null;
        revision: number | null;
        at: string;
        files: Array<StoredInquiryFile & { type: SharedDocumentType }>;
    }>;
    /**
     * The staff handling the inquiry now, first assigned first, then by name.
     * Empty until anyone is assigned. A name and a role only.
     */
    assignedStaff: Array<{
        name: string;
        /** Such as "Sales Representative"; null for a role with no label. */
        roleLabel: string | null;
    }>;
    /**
     * A closed inquiry's service coordinator, the client's after-sales
     * contact: a name only. Null until logistics picks one.
     */
    coordinator: { name: string } | null;
    /**
     * The admin alone: each assigned staff member, their part, and the active
     * staff of that part they may be replaced with (none already assigned).
     */
    staffReassignment?: Array<{
        userId: number;
        name: string;
        role: 'sales' | 'technical' | 'accounting' | 'logistics';
        roleLabel: string | null;
        options: Array<{ id: number; name: string }>;
    }>;
    /** The inquiry's group chat, only when the viewer is in it. */
    conversation: { id: number; name: string } | null;
    /**
     * The quotation waiting for the owner's approval, for the owner, the
     * admin and sales; null for anyone else (the client always) and when none
     * is waiting.
     */
    pendingQuotation: PendingQuotation | null;
    /**
     * A walk-in's inquiry, for staff: the walk-in's name, phone and email, its
     * sales owner, and what this viewer may do: whom they may assign, by role
     * (`technical`, `accounting`, `logistics`; a role is absent where they
     * may not), and whether they may decide it. Null on a client's inquiry.
     */
    walkIn?: WalkInDetails | null;
    /**
     * The client account it was sent from, for staff: their name, the company
     * they gave and their profile photo (null for initials). Null for the
     * client themselves and on a walk-in's inquiry.
     */
    clientAccount?: {
        name: string;
        company: string | null;
        avatar: string | null;
    } | null;
    /** Which buttons the page shows, and which can be pressed. */
    actions: QuoteActions;
    /** Where and when, once for every project. */
    site: InquirySite;
    /** Its projects, in order: one at least. */
    projects: InquiryProjectDetails[];
};

/** Where and when an inquiry's projects are wanted: one site for them all. */
export type InquirySite = {
    /** "Residential" or "Commercial"; null on an inquiry sent before it was asked, or where nothing asks it. */
    propertyType: string | null;
    /** Null when every project is installed, which asks no method. */
    deliveryMethod: string | null;
    /** The copy kept with the inquiry; null on a pickup. */
    address: PhAddressPayload | null;
    /** "Pickup", "Delivery to {address}" or "Installation at {address}". */
    fulfillment: string;
    neededBy: string | null;
};

/** One project of an inquiry: an area of installation, what it is made of and what it is for. */
export type InquiryProjectDetails = {
    /** "project-1", "project-2"…: its place in the order. */
    id: string;
    name: string;
    stoneAdviceRequested: boolean;
    /** The brands the client would like, in the brands' order; empty with no preference. */
    brands: Array<{ id: string; name: string }>;
    brandNoPreference: boolean;
    serviceType: string | null;
    service: string | null;
    /** What a service with an installation is for (Flooring…), null for none. */
    application: string | null;
    /** False for a service that asks for no stones, which has no Stones section. */
    requiresStones: boolean;
    stones: Array<{
        id: string;
        name: string;
        thumbnail: string;
        /** Null where the service does not ask how many pieces. */
        quantity: number | null;
        /** "160 x 320 cm"; null where the service does not ask it. */
        slabSize: string | null;
        /** "20 mm"; null where the service does not ask it. */
        thickness: string | null;
        /** Whether the size and thickness are one of the stone's slabs; null where no thickness is asked. */
        isStandardSlab: boolean | null;
        edge: string | null;
        finish: string | null;
        /** Whether it is to be backlit; null where it was not asked. */
        backlit: boolean | null;
        /** The stone-scope answers its service asks, labelled, in order, then Backlit where it was asked. */
        details: Array<{ label: string; value: string }>;
    }>;
    /** The project-scope answers, labelled and already worded; a picture choice with its picture. */
    answers: Array<{ label: string; value: string; image?: string | null }>;
    notes: string | null;
    /** The client's own files for this project. */
    attachments: StoredInquiryFile[];
};

export type WalkInRole = 'technical' | 'accounting' | 'logistics';

export type WalkInDetails = {
    client: { name: string; phone: string | null; email: string | null };
    owner: string | null;
    marketingStatus: 'won' | 'lost' | null;
    assignable: Partial<
        Record<WalkInRole, Array<{ id: number; name: string }>>
    >;
    canDecide: boolean;
};
