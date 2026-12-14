import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    CircleAlert,
    Download,
    LoaderCircle,
    MessageSquare,
    MousePointerClick,
    Plus,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import PageHeader from '@/components/page-header';
import LetterFields, {
    newItem,
    type StoneOption,
} from '@/components/quotation-letter/letter-fields';
import LetterPages from '@/components/quotation-letter/letter-pages';
import { Button } from '@/components/ui/button';
import {
    previewQuotationLetter,
    quotationPayload,
    QuotationPreviewError,
} from '@/lib/quotation-letter-api';
import { index as assistantIndex } from '@/routes/assistant';
import { pdf, update } from '@/routes/assistant/quotations';
import type {
    QuotationField,
    QuotationLetterData,
    QuotationLetterDetails,
    QuotationOwnerOption,
    QuotationPreview,
    QuotationProject,
} from '@/types/assistant';

type PageProps = {
    letter: QuotationLetterDetails;
    stoneOptions: StoneOption[];
    ownerOptions: QuotationOwnerOption[];
    projects: QuotationProject[];
};

/** Stone cards per project, and projects per letter (config/quotation-letters.php). */
const LIMITS = { stones: 6, areas: 10 };

/** How long after a change the letter is written again. */
const PREVIEW_DELAY = 350;

const selectClass =
    'h-8 rounded-md border border-input bg-transparent px-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';

/** "₱375,000.00". */
const peso = (amount: string) =>
    `₱${Number(amount).toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}`;

/**
 * One quotation letter, edited on the letter itself: its PDF, page under
 * page as it prints, with every value clickable where it is printed. Each
 * change writes the PDF again (unsaved, with grey placeholders where a value
 * is still blank); Save keeps it as a new version, and Download gives the
 * saved one. The assistant can change the same letter from the chat it was
 * drafted in.
 */
const AiAssistantQuotation = () => {
    const { letter, stoneOptions, ownerOptions, projects } =
        usePage<PageProps>().props;
    // Which project "Add stone card" adds to.
    const [cardArea, setCardArea] = useState(0);
    const [data, setData] = useState<QuotationLetterData>(letter.data);
    const [preview, setPreview] = useState<QuotationPreview | null>(null);
    const [previewError, setPreviewError] =
        useState<QuotationPreviewError | null>(null);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [saveErrors, setSaveErrors] = useState<Record<string, string>>({});
    const [active, setActive] = useState<QuotationField | null>(null);
    const first = useRef(true);
    const dirty = JSON.stringify(data) !== JSON.stringify(letter.data);
    const errors = { ...previewError?.errors, ...saveErrors };

    // After a save (or a change from the chat) the server's copy is the one to edit.
    useEffect(() => setData(letter.data), [letter.data]);

    useEffect(() => {
        const controller = new AbortController();
        const timer = window.setTimeout(
            () => {
                setLoading(true);
                previewQuotationLetter(letter.id, data, controller.signal)
                    .then((next) => {
                        setPreview(next);
                        setPreviewError(null);
                    })
                    .catch((error: unknown) => {
                        if (!controller.signal.aborted) {
                            setPreviewError(
                                error instanceof QuotationPreviewError
                                    ? error
                                    : new QuotationPreviewError(
                                          'The preview couldn’t be made just now. Try again in a moment.',
                                      ),
                            );
                        }
                    })
                    .finally(() => {
                        if (!controller.signal.aborted) {
                            setLoading(false);
                        }
                    });
            },
            first.current ? 0 : PREVIEW_DELAY,
        );
        first.current = false;

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [data, letter.id]);

    const change = useCallback(
        (next: (current: QuotationLetterData) => QuotationLetterData) => {
            setData(next);
            setSaveErrors({});
        },
        [],
    );

    const save = () =>
        router.put(update.url(letter.id), quotationPayload(data), {
            preserveScroll: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onSuccess: () => setSaveErrors({}),
            onError: (bag) => setSaveErrors(bag),
        });

    const addStone = (value: string) => {
        const picked = stoneOptions.find(
            (option) => String(option.id) === value,
        );

        change((current) => {
            const index = Math.min(cardArea, current.areas.length - 1);
            const area = current.areas[index];

            return area === undefined
                ? current
                : {
                      ...current,
                      areas: current.areas.map((entry, at) =>
                          at === index
                              ? {
                                    ...entry,
                                    stones: [
                                        ...entry.stones,
                                        {
                                            stone_id: picked?.id ?? null,
                                            name: picked?.name ?? 'New stone',
                                            origin: picked?.origin ?? null,
                                            size: null,
                                            thickness: null,
                                        },
                                    ],
                                }
                              : entry,
                      ),
                  };
        });
    };

    const addArea = () =>
        change((current) => ({
            ...current,
            areas: [
                ...current.areas,
                {
                    project_id: null,
                    name: 'New project',
                    photo_file_id: null,
                    photo_path: null,
                    stones: [],
                    items: [newItem()],
                },
            ],
        }));

    const cardTarget = data.areas[Math.min(cardArea, data.areas.length - 1)];

    const errorList = Object.entries(errors);

    return (
        <>
            <Head title={`Quotation letter · ${letter.reference}`} />
            <PageHeader
                variant="action"
                title={`Quotation letter · ${letter.reference}`}
                subtitle={`${letter.project} · version ${letter.version}${dirty ? ' · unsaved changes' : ''}`}
                action={
                    <>
                        {letter.conversationId ? (
                            <Button variant="outline" asChild>
                                <Link
                                    href={assistantIndex.url({
                                        query: { chat: letter.conversationId },
                                    })}
                                >
                                    <MessageSquare
                                        className="size-4"
                                        aria-hidden
                                    />
                                    Continue in chat
                                </Link>
                            </Button>
                        ) : null}
                        <Button variant="outline" asChild>
                            <a
                                href={pdf.url(letter.id, {
                                    query: { download: 1 },
                                })}
                                title={
                                    dirty
                                        ? 'Downloads the saved version; save to include your changes'
                                        : undefined
                                }
                            >
                                <Download className="size-4" aria-hidden />
                                {dirty ? 'Download saved PDF' : 'Download PDF'}
                            </a>
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={!dirty || saving}
                            onClick={() => {
                                setActive(null);
                                setData(letter.data);
                                setSaveErrors({});
                            }}
                        >
                            Discard
                        </Button>
                        <Button
                            type="button"
                            disabled={!dirty || saving}
                            onClick={save}
                        >
                            {saving ? 'Saving…' : 'Save'}
                        </Button>
                    </>
                }
            />

            <div className="grid gap-5 xl:grid-cols-[minmax(0,1fr)_18rem]">
                <div className="min-w-0 space-y-4">
                    <div className="flex flex-wrap items-center gap-2 rounded-md border border-sidebar-border px-3 py-2 text-sm">
                        <MousePointerClick
                            className="size-4 text-secondary-foreground"
                            aria-hidden
                        />
                        <span className="mr-auto text-secondary-foreground">
                            Click any text on the letter to change it. Grey text
                            is still blank and won’t print.
                        </span>
                        {data.areas.length > 1 ? (
                            <select
                                aria-label="The project a stone card is added to"
                                className={selectClass}
                                value={Math.min(
                                    cardArea,
                                    data.areas.length - 1,
                                )}
                                onChange={(event) =>
                                    setCardArea(Number(event.target.value))
                                }
                            >
                                {data.areas.map((area, index) => (
                                    <option key={index} value={index}>
                                        {area.name || `Project ${index + 1}`}
                                    </option>
                                ))}
                            </select>
                        ) : null}
                        <select
                            aria-label="Add a stone card"
                            className={selectClass}
                            value=""
                            disabled={
                                cardTarget === undefined ||
                                cardTarget.stones.length >= LIMITS.stones
                            }
                            onChange={(event) => addStone(event.target.value)}
                        >
                            <option value="" disabled>
                                Add stone card…
                            </option>
                            <option value="none">Without a photo</option>
                            {stoneOptions.map((option) => (
                                <option key={option.id} value={option.id}>
                                    {option.name}
                                </option>
                            ))}
                        </select>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={data.areas.length >= LIMITS.areas}
                            onClick={addArea}
                        >
                            <Plus className="size-4" aria-hidden />
                            Add project
                        </Button>
                        <span
                            className="flex w-28 items-center justify-end gap-1.5 text-xs text-secondary-foreground"
                            role="status"
                        >
                            {loading ? (
                                <>
                                    <LoaderCircle
                                        className="size-3.5 animate-spin"
                                        aria-hidden
                                    />
                                    Updating…
                                </>
                            ) : null}
                        </span>
                    </div>

                    <div className="overflow-x-auto rounded-md bg-secondary/50 p-4 sm:p-6">
                        <LetterPages
                            preview={preview}
                            overlay={(page, scale, shown) => (
                                <LetterFields
                                    page={page}
                                    scale={scale}
                                    fields={shown.fields}
                                    data={data}
                                    errors={errors}
                                    active={active}
                                    stoneOptions={stoneOptions}
                                    ownerOptions={ownerOptions}
                                    projects={projects}
                                    letterId={letter.id}
                                    onActivate={setActive}
                                    onChange={change}
                                />
                            )}
                        />
                    </div>
                </div>

                {/* On a phone or tablet, first: what is still to fill in, then the letter. */}
                <aside className="order-first space-y-4 xl:sticky xl:top-4 xl:order-none xl:self-start">
                    {previewError !== null || errorList.length > 0 ? (
                        <div
                            className="rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200"
                            role="alert"
                        >
                            <p className="mb-1 flex items-center gap-2 font-bold">
                                <CircleAlert className="size-4" aria-hidden />
                                {previewError?.message ??
                                    'Some values need fixing.'}
                            </p>
                            {errorList.length > 0 ? (
                                <ul className="list-disc space-y-0.5 pl-6">
                                    {errorList.map(([key, message]) => (
                                        <li key={key}>{message}</li>
                                    ))}
                                </ul>
                            ) : null}
                        </div>
                    ) : null}

                    {preview !== null ? (
                        <section className="space-y-3 rounded-md border border-sidebar-border px-4 py-3 text-sm">
                            <div>
                                <p className="text-xs text-secondary-foreground">
                                    Grand total
                                </p>
                                <p className="text-lg font-bold tracking-[-0.02em]">
                                    {peso(preview.totals.grand_total)}
                                </p>
                            </div>
                            {preview.totals.areas.length > 0 ? (
                                <ul className="space-y-0.5 text-secondary-foreground">
                                    {preview.totals.areas.map((area, index) => (
                                        <li
                                            key={index}
                                            className="flex justify-between gap-3"
                                        >
                                            <span className="truncate">
                                                {area.name}
                                            </span>
                                            <span>{peso(area.subtotal)}</span>
                                        </li>
                                    ))}
                                </ul>
                            ) : null}
                        </section>
                    ) : null}

                    {preview !== null && preview.missing.length > 0 ? (
                        <section className="rounded-md border border-sidebar-border bg-secondary/60 px-4 py-3 text-sm">
                            <p className="mb-1 flex items-center gap-2 font-bold">
                                <CircleAlert className="size-4" aria-hidden />
                                Still to fill in
                            </p>
                            <ul className="list-disc space-y-0.5 pl-6 text-secondary-foreground">
                                {preview.missing.map((item, index) => (
                                    <li key={index}>{item}</li>
                                ))}
                            </ul>
                        </section>
                    ) : null}

                    <p className="text-xs text-secondary-foreground">
                        Hover a stone card, a project's table or one of its
                        rows, or a fee, for buttons to move or remove it; hover
                        the cost summary to add a fee. Click a project's photo
                        to choose another or upload one. Click under BEST
                        REGARDS to choose the owner and their landline. Totals
                        are worked out from the prices.
                    </p>
                </aside>
            </div>
        </>
    );
};

export default AiAssistantQuotation;
