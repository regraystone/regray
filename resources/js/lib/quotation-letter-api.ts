import { photos, preview } from '@/routes/assistant/quotations';
import type { QuotationLetterData, QuotationPreview } from '@/types/assistant';
import { readXsrfToken } from '@/lib/xsrf';

const UNPROCESSABLE = 422;
const TOO_MANY_REQUESTS = 429;

/** A preview the server would not write: its field errors when the letter did not pass its rules. */
export class QuotationPreviewError extends Error {
    constructor(
        message: string,
        public readonly errors: Record<string, string> = {},
    ) {
        super(message);
    }
}

/** Blank money and words go back as null, as the server keeps them; blank By lines are left out. */
export const quotationPayload = (
    data: QuotationLetterData,
): QuotationLetterData => {
    const money = (value: string | null) =>
        value === null || value.trim() === '' ? null : value.trim();

    return {
        ...data,
        prepared_by: data.prepared_by.filter((name) => name.trim() !== ''),
        owner_landline: money(data.owner_landline),
        areas: data.areas.map((area) => ({
            ...area,
            items: area.items.map((item) => ({
                ...item,
                unit_price: money(item.unit_price),
                discounted_price: money(item.discounted_price),
            })),
        })),
        // A word wins over an amount, as the fee's editor offers one or the other.
        fees: data.fees.map((fee) => {
            const text = money(fee.text);

            return {
                ...fee,
                note: money(fee.note),
                text,
                amount: text === null ? money(fee.amount) : null,
            };
        }),
    };
};

/**
 * A photo for one of the letter's projects, uploaded unsaved: its path, for
 * the project to name (QuotationLetterController::photo()).
 */
export const uploadQuotationPhoto = async (
    letterId: number,
    file: File,
): Promise<string> => {
    const body = new FormData();
    body.append('photo', file);

    const response = await fetch(photos.url(letterId), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': readXsrfToken(),
        },
        body,
    });
    const answer = (await response.json().catch(() => ({}))) as {
        path?: string;
        errors?: Record<string, string[]>;
    };

    if (response.ok && typeof answer.path === 'string') {
        return answer.path;
    }

    throw new Error(
        answer.errors?.photo?.[0] ??
            (response.status === TOO_MANY_REQUESTS
                ? 'Too many changes at once. Wait a moment, then try again.'
                : 'The photo couldn’t be uploaded just now. Try again in a moment.'),
    );
};

/**
 * The letter as the editor has it, written as a PDF without saving
 * (QuotationLetterController::preview()).
 */
export const previewQuotationLetter = async (
    letterId: number,
    data: QuotationLetterData,
    signal: AbortSignal,
): Promise<QuotationPreview> => {
    const response = await fetch(preview.url(letterId), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': readXsrfToken(),
        },
        body: JSON.stringify(quotationPayload(data)),
        signal,
    });

    if (response.ok) {
        return (await response.json()) as QuotationPreview;
    }

    const body = (await response.json().catch(() => ({}))) as {
        message?: string;
        errors?: Record<string, string[]>;
    };

    if (response.status === UNPROCESSABLE && body.errors) {
        const errors = Object.fromEntries(
            Object.entries(body.errors).map(([key, messages]) => [
                key,
                messages[0] ?? '',
            ]),
        );

        throw new QuotationPreviewError(
            'Some values need fixing before the letter can be shown.',
            errors,
        );
    }

    throw new QuotationPreviewError(
        response.status === TOO_MANY_REQUESTS
            ? 'Too many changes at once. Wait a moment, then try again.'
            : 'The preview couldn’t be made just now. Try again in a moment.',
    );
};
