/*
 * The AI Assistant, as the server sends it (AssistantViewController and the
 * reply stream, AssistantChatService).
 */

export type AssistantRole = 'user' | 'assistant';

/** A lookup the assistant made while answering, shown as a chip above its reply. */
export type AssistantToolUse = { label: string };

/**
 * Where an answer's figures came from, shown under it. `href` is set only when
 * the reader may open that page now; without it the source is plain text.
 */
export type AssistantSource = {
    kind:
        | 'report'
        | 'project'
        | 'payments'
        | 'schedule'
        | 'backlog'
        | 'quotation';
    title: string;
    href?: string | null;
};

export type AssistantMessage = {
    id: string;
    role: AssistantRole;
    text: string;
    /** `streaming` while it is still arriving; `stopped` when the reader cut it short. */
    status?: 'streaming' | 'complete' | 'stopped' | 'failed';
    tools?: AssistantToolUse[];
    sources?: AssistantSource[];
};

/** One chat in the history on the left. */
export type AssistantConversation = {
    id: number;
    title: string;
    pinned: boolean;
    /** ISO time of the last message, which orders and groups the history. */
    updatedAt: string;
};

/** The chat that is open, with its messages. */
export type AssistantOpenConversation = {
    id: number;
    title: string;
    pinned: boolean;
    messages: AssistantMessage[];
};

/**
 * Whether the chat takes messages: `unconfigured` with no API key, `off` when
 * the admin has paused the assistant, `limit` when the reader has used
 * today's messages.
 */
export type AssistantAvailability = 'ready' | 'unconfigured' | 'off' | 'limit';

export type AssistantInfo = {
    name: string;
    disclaimer: string;
    availability: AssistantAvailability;
    dailyLimit: number;
    remainingToday: number;
    maxLength: number;
};

/** AI Settings, as saved (AssistantSettingsService::snapshot()). */
export type AssistantSettings = {
    enabled: boolean;
    name: string;
    instructions: string;
    tone: 'friendly' | 'professional' | 'concise';
    length: 'short' | 'balanced' | 'detailed';
    effort: 'low' | 'medium' | 'high';
    read_sales: boolean;
    read_projects: boolean;
    read_payments: boolean;
    read_schedules: boolean;
    read_backlog: boolean;
    allow_quotation_letters: boolean;
    refused_topics: string;
    disclaimer: string;
    daily_limit: number;
    keep_history_days: number;
};

export type AssistantUsage = {
    messages: number;
    activeUsers: number;
    estimatedCost: string;
};

/** Ideas offered on an empty chat, one tap away from being sent. */
export const suggestedPrompts = [
    {
        title: 'Total sales this month',
        prompt: 'What are our total sales this month, and how do they compare with last month?',
    },
    {
        title: 'What needs to be collected',
        prompt: 'How much is left to collect, and which projects have the largest balances?',
    },
    {
        title: 'Projects started this month',
        prompt: 'Which projects started this month, and where is each one now?',
    },
    {
        title: 'When did a project start',
        prompt: 'When did my latest project start, and how long did it take to win?',
    },
    {
        title: 'This week’s schedule',
        prompt: 'What site visits, installations and deliveries are scheduled this week?',
    },
    {
        title: 'Open back jobs',
        prompt: 'Which back jobs are still open, and which are waiting on someone?',
    },
];

/** A line of a quotation letter's price table (QuotationLetterRules). Money is a decimal string, null while not given. */
export type QuotationItem = {
    kind: 'stone' | 'installation' | 'other';
    description: string;
    remarks: string | null;
    unit_price: string | null;
    discounted_price: string | null;
    quantity: string;
    unit: string;
};

/** The whole letter, as the editor's form sends it back. */
export type QuotationLetterData = {
    to_name: string;
    title: 'Ms.' | 'Mr.' | null;
    first_name: string;
    subject: string;
    /** YYYY-MM-DD. */
    letter_date: string;
    location: string;
    opening_message: string;
    prepared_by: string[];
    /** The owner who signs under BEST REGARDS; null for none. */
    owner_id: number | null;
    /** Typed on the letter, for the contact sentence. */
    owner_landline: string | null;
    /** The owner's name, cellular number and email, from their account: never sent. */
    owner: QuotationOwner | null;
    /** One per project: its photo and stone cards, then its price table. */
    areas: QuotationArea[];
    /** The cost summary's fees, under the projects. */
    fees: QuotationFee[];
};

/** What a letter prints for its owner (QuotationLetterRules::owner()). */
export type QuotationOwner = {
    name: string;
    cellular: string | null;
    email: string;
};

/** An owner the letter may name, as the editor lists them. */
export type QuotationOwnerOption = {
    id: number;
    name: string;
    cellularNumber: string | null;
    email: string;
    /** The landline their last letter gave, to start from. */
    lastLandline: string | null;
};

/** A stone card in a project (QuotationLetterRules). */
export type QuotationStone = {
    stone_id: number | null;
    name: string;
    origin: string | null;
    size: string | null;
    thickness: string | null;
};

/** One project of the letter. Its photo is one of the project's (`photo_file_id`) or an upload (`photo_path`), never both. */
export type QuotationArea = {
    project_id: number | null;
    name: string;
    photo_file_id: number | null;
    photo_path: string | null;
    stones: QuotationStone[];
    items: QuotationItem[];
};

/** A fee: an amount, added to the total, or a word printed instead (FREE, Client Expense). */
export type QuotationFee = {
    label: string;
    /** In red after the label, in brackets. */
    note: string | null;
    amount: string | null;
    text: string | null;
};

/** A project of the letter's inquiry, with the photos it was sent with (QuotationLetterController::show()). */
export type QuotationProject = {
    id: number;
    name: string;
    photos: Array<{ id: number; name: string; url: string }>;
};

/** One letter in the editor (QuotationLetterController::show()). */
export type QuotationLetterDetails = {
    id: number;
    reference: string;
    project: string;
    version: number;
    /** The chat it was drafted in, if any. */
    conversationId: number | null;
    renderedAt: string | null;
    data: QuotationLetterData;
};

/**
 * Where the letter's PDF has a value (QuotationLetterPdf): in points from
 * the page's top left, on page `page` (from 0). `key` is the value's path in
 * QuotationLetterData ("areas.0.items.1.unit_price"); a stone card, a price
 * table, a table row, a fee and the cost summary are fields too (kinds stone,
 * area, item, fee-row, fees), for their buttons.
 */
export type QuotationField = {
    key: string;
    kind:
        | 'text'
        | 'date'
        | 'money'
        | 'quantity'
        | 'multiline'
        | 'salutation'
        | 'description'
        | 'photo'
        | 'project-photo'
        | 'fee'
        | 'fee-row'
        | 'fees'
        | 'conforme'
        | 'owner'
        | 'total'
        | 'stone'
        | 'area'
        | 'item';
    page: number;
    x: number;
    y: number;
    w: number;
    h: number;
    size: number;
    bold: boolean;
    align: 'L' | 'C' | 'R';
};

/** The editor's unsaved letter as a PDF (QuotationLetterController::preview()). */
export type QuotationPreview = {
    /** Base64. */
    pdf: string;
    pages: number;
    fields: QuotationField[];
    totals: {
        areas: Array<{ name: string; subtotal: string }>;
        grand_total: string;
    };
    /** What it still needs before it goes to the client, in words. */
    missing: string[];
};
