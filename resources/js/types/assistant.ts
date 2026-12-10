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
    kind: 'report' | 'project' | 'payments' | 'schedule' | 'backlog';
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
