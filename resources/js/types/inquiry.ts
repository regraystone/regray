import type {
    InquiryEditProject,
    InquiryEditSite,
    InquiryMode,
    PropertyTypeOption,
    ServiceTypeOption,
    StoneFilter,
} from '@/lib/inquiry-flow';
import type { LeadTally } from '@/lib/lead-statuses';
import type { PhAddressPayload } from '@/lib/ph-address';
import type { StoneCardData } from '@/types/stone';

/** A stone the Inquire page offers. */
export type InquiryStoneOption = StoneCardData;

/** Which page of stones the server answered with. */
export type InquiryStoneFilters = {
    /** The service the stones are for; null sends none. */
    service: string | null;
    tab: StoneFilter;
    type: string | null;
    search: string | null;
    perPage: number;
    /** The brands' slugs the stones are kept to; none is every brand. */
    brands: string[];
};

/** A brand the Inquire page offers, as InquiryBrandResource sends it. */
export type InquiryBrandOption = {
    /** Its slug. */
    id: string;
    name: string;
    logo: string;
    /** Whether it has an active stone or piece of furniture; one without is Unavailable on the Brand question. */
    available: boolean;
};

/** One of the client's saved addresses, as ClientAddressResource sends it. */
export type SavedAddress = {
    id: number;
    label: string;
    isDefault: boolean;
    address: PhAddressPayload;
};

/** An edge profile or a finish. `isAdvisory` is the "advise me" answer. */
export type InquiryFinishingOption = {
    id: number;
    name: string;
    isAdvisory: boolean;
};

/**
 * The props `ViewController::inquire` sends, and `InquiryEditController::edit`
 * when the page edits a sent inquiry (`mode: 'edit'`, with its reference and
 * its projects as `InquiryEditResource` describes them).
 */
export type InquirePageProps = {
    /** The active brands, in their home page order. */
    brands: InquiryBrandOption[];
    serviceTypes: ServiceTypeOption[];
    /** Residential and Commercial with their pictures; a page cached before them has none. */
    propertyTypes?: PropertyTypeOption[];
    /** One page of stones at a time, added to as the reader scrolls. */
    stones: { data: InquiryStoneOption[] };
    stoneTypes: Array<{ value: string; label: string }>;
    stoneFilters: InquiryStoneFilters;
    /** The stones of a restored draft, when asked for by slug. */
    pickedStones?: InquiryStoneOption[];
    edgeProfiles: InquiryFinishingOption[];
    finishes: InquiryFinishingOption[];
    /**
     * A client's own address book, the default first, which a project that
     * needs an address picks from. Absent for staff, who enter the address
     * themselves with the address picker.
     */
    addresses?: SavedAddress[];
    mode?: InquiryMode;
    reference?: string;
    /** When editing: where and when, once for the inquiry. */
    site?: InquiryEditSite;
    projects?: InquiryEditProject[];
    /**
     * Who is editing: the client from Quote, or staff from the Inquiry list,
     * who change the project only and attach no files.
     */
    editor?: 'client' | 'staff';
    /**
     * Staff only: the leads they may open an inquiry for (sales those with a
     * won inquiry, marketing its own). Null for a client, who sends their own.
     */
    leads?: InquiryLeadOption[] | null;
    /** The lead the URL names, when it is one of `leads`. */
    lead?: string | null;
    /**
     * Staff who are not sales: the sales members a walk-in's inquiry may be
     * given to, one of whom they name as its owner. Null for sales, who owns
     * what it opens, and for a client.
     */
    walkInOwners?: WalkInOwnerOption[] | null;
    /**
     * Opened from a furniture page's Inquire (`?furniture=slug`): the piece's
     * brand, the service it is ordered through and its own table answers, by
     * question slug, picked for a draft not yet begun. Null otherwise.
     */
    furniture?: InquiryFurniturePrefill | null;
    /**
     * Opened from a saved folder's Request a quote (`?folder=id`): the
     * folder's pieces of furniture, each with what its own Inquire picks and
     * the folder's stones its service offers; every stone, as the stone rows'
     * cards; and the stones no piece takes, which one more product picks.
     * Null otherwise.
     */
    folder?: InquiryFolderFill | null;
};

export type InquiryFolderFill = {
    id: number;
    name: string;
    furniture: {
        name: string;
        prefill: InquiryFurniturePrefill;
        /** The folder's stones this piece's service offers, by slug. */
        stones: string[];
    }[];
    stones: InquiryStoneOption[];
    /** The stones no piece takes, by slug. */
    looseStones: string[];
};

export type InquiryFurniturePrefill = {
    brand: string;
    serviceType: string;
    service: string;
    answers: Record<string, string>;
};

/** A sales member who may own a walk-in's inquiry. */
export type WalkInOwnerOption = { id: number; name: string };

/**
 * Who staff are opening the inquiry for, once the branch is answered: a
 * Platform client's lead, or a Direct (walk-in) client. The stepper posts to
 * `storeUrl` and takes no attachments.
 */
export type StaffInquireTarget = {
    kind: 'platform' | 'direct';
    /** The client's name. */
    name: string;
    /** The lead's reference, or "Direct". */
    detail: string;
    storeUrl: string;
};

/** A lead staff may open an inquiry for, as `LeadOptionResource` sends it. */
export type InquiryLeadOption = {
    reference: string;
    /** The tally of marketing's decisions on its inquiries. */
    tally: LeadTally;
    /** The client's account id. */
    clientId: number;
    /** The client's name. */
    client: string;
};

/**
 * What the Inquire flow reads, derived once from the page props.
 *
 * Everything is known by its slug, as the draft holds it.
 */
export type InquiryCatalog = {
    brands: InquiryBrandOption[];
    /** What the page offers, and any an inquiry being edited already has. */
    serviceTypes: ServiceTypeOption[];
    propertyTypes: PropertyTypeOption[];
    /** The stones the page has been sent so far. */
    stones: InquiryStoneOption[];
    /**
     * The picked stones this service does not offer, by the rule the server
     * uses: a stone fits when its primary type is one the service is made from.
     * Restored drafts, held stones and service changes all ask this.
     */
    stonesNotOfferedFor: (
        stoneIds: readonly string[],
        serviceId: string,
    ) => InquiryStoneOption[];
    edgeProfiles: InquiryFinishingOption[];
    finishes: InquiryFinishingOption[];
    /** The "Not sure yet, advise me" answers, or null if none is offered. */
    advisoryEdge: string | null;
    advisoryFinish: string | null;
};
