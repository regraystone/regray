import { ArrowDown, ArrowUp, ImageIcon, Plus, Trash2 } from 'lucide-react';
import {
    useEffect,
    useRef,
    useState,
    type CSSProperties,
    type FormEvent,
    type ReactNode,
} from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PAGE_WIDTH } from '@/components/quotation-letter/letter-pages';
import {
    fromDecimal,
    getIn,
    moveAt,
    removeAt,
    setIn,
    toDecimal,
} from '@/lib/quotation-letter-paths';
import type {
    QuotationField,
    QuotationItem,
    QuotationLetterData,
} from '@/types/assistant';

export type StoneOption = { id: number; name: string; origin: string | null };

type Change = (
    change: (data: QuotationLetterData) => QuotationLetterData,
) => void;

const GROUPS = new Set<QuotationField['kind']>(['stone', 'area', 'item']);

const LIMIT_ITEMS = 30;

const LABELS: Array<[RegExp, string]> = [
    [/^to_name$/, 'To'],
    [/^subject$/, 'Subject'],
    [/^letter_date$/, 'Date'],
    [/^location$/, 'Location'],
    [/^prepared_by\.0$/, 'By: the sales person'],
    [/^prepared_by\.1$/, 'By: the technical person'],
    [/^salutation$/, 'Dear … (Ms./Mr. and first name)'],
    [/^opening_message$/, 'Opening message'],
    [/^stones\.\d+\.name$/, 'Stone name'],
    [/^stones\.\d+\.origin$/, 'Origin'],
    [/^stones\.\d+\.size$/, 'Size'],
    [/^stones\.\d+\.stone_id$/, 'Stone photo'],
    [/^areas\.\d+\.name$/, 'Area name'],
    [/\.description$/, 'Item and remarks'],
    [/\.unit_price$/, 'Unit price'],
    [/\.discounted_price$/, 'Discounted price'],
    [/\.quantity$/, 'Quantity'],
    [/\.unit$/, 'Unit'],
    [/^delivery_fee$/, 'Delivery fee'],
    [/^hauling_fee$/, 'Hauling fee'],
];

/** What a field is, in words, for its button and editor. */
export const fieldLabel = (field: QuotationField): string => {
    if (field.kind === 'conforme') {
        return 'Client name under CONFORME (the To name)';
    }

    return LABELS.find(([pattern]) => pattern.test(field.key))?.[1] ?? 'Value';
};

/** The first error the server gave for anything a field edits. */
const fieldError = (
    field: QuotationField,
    errors: Record<string, string>,
): string | undefined => {
    const keys: Record<string, string[]> = {
        salutation: ['title', 'first_name'],
        description: [field.key, field.key.replace(/description$/, 'remarks')],
        delivery: ['delivery_fee', 'delivery_is_free'],
    };

    for (const key of keys[field.kind] ?? [field.key]) {
        if (errors[key]) {
            return errors[key];
        }
    }

    return field.key.startsWith('prepared_by') ? errors.prepared_by : undefined;
};

/** A new row for a price table: valid as it is, for the person to change. */
export const newItem = (): QuotationItem => ({
    kind: 'other',
    description: 'New item',
    remarks: null,
    unit_price: null,
    discounted_price: null,
    quantity: '1',
    unit: 'lot',
});

const textOf = (data: QuotationLetterData, key: string): string => {
    const value = getIn(data, key);

    return typeof value === 'string' || typeof value === 'number'
        ? String(value)
        : '';
};

/** A field's box on the page, in CSS pixels. */
const box = (field: QuotationField, scale: number): CSSProperties => ({
    left: field.x * scale,
    top: field.y * scale,
    width: field.w * scale,
    height: field.h * scale,
});

/** An editor over a field, in the letter's own font and size. */
const editorBox = (field: QuotationField, scale: number): CSSProperties => ({
    left: field.x * scale - 3,
    top: field.y * scale,
    width: Math.max(field.w * scale + 6, 140),
    height: Math.max(field.h * scale, field.size * scale * 1.6),
    fontSize: field.size * scale,
    fontFamily: 'Helvetica, Arial, sans-serif',
    fontWeight: field.bold ? 700 : 400,
    textAlign:
        field.align === 'R' ? 'right' : field.align === 'C' ? 'center' : 'left',
});

/**
 * Everything that can be changed on one page of the letter: a button over
 * each value where the PDF printed it, opening an editor in its place, and
 * buttons beside a stone card, a price table or a row (shown when the
 * pointer is over it) to add, move or remove them.
 */
export default function LetterFields({
    page,
    scale,
    fields,
    data,
    errors,
    active,
    stoneOptions,
    onActivate,
    onChange,
}: {
    page: number;
    scale: number;
    fields: QuotationField[];
    data: QuotationLetterData;
    errors: Record<string, string>;
    active: QuotationField | null;
    stoneOptions: StoneOption[];
    onActivate: (field: QuotationField | null) => void;
    onChange: Change;
}) {
    const [point, setPoint] = useState<{ x: number; y: number } | null>(null);
    const onPage = fields.filter((field) => field.page === page);
    const groups = onPage.filter((field) => GROUPS.has(field.kind));
    const values = onPage.filter((field) => !GROUPS.has(field.kind));
    // A group's buttons sit in the margin to its right, so the margin counts as over it.
    const hovered = groups.filter(
        (group) =>
            point !== null &&
            point.x >= group.x &&
            point.y >= group.y &&
            point.y <= group.y + group.h,
    );
    const isActive = (field: QuotationField) =>
        active !== null &&
        active.page === field.page &&
        active.key === field.key &&
        active.kind === field.kind;

    return (
        <div
            className="absolute inset-0"
            onMouseMove={(event) => {
                const rect = event.currentTarget.getBoundingClientRect();
                setPoint({
                    x: (event.clientX - rect.left) / scale,
                    y: (event.clientY - rect.top) / scale,
                });
            }}
            onMouseLeave={() => setPoint(null)}
        >
            {values.map((field) => {
                const error = fieldError(field, errors);
                const label = fieldLabel(field);

                if (field.kind === 'total') {
                    return (
                        <div
                            key={`${field.kind}:${field.key}`}
                            className="absolute cursor-help"
                            style={box(field, scale)}
                            title="Worked out from the prices and fees"
                        />
                    );
                }

                return isActive(field) ? null : (
                    <button
                        key={`${field.kind}:${field.key}`}
                        type="button"
                        aria-label={`Change ${label}`}
                        title={error ?? `Change ${label}`}
                        onClick={() => onActivate(field)}
                        className={`absolute rounded-[2px] transition-colors focus-visible:outline-2 focus-visible:outline-sky-500 ${
                            error
                                ? 'bg-red-500/10 ring-2 ring-red-500'
                                : 'hover:bg-sky-500/10 hover:ring-1 hover:ring-sky-500'
                        }`}
                        style={box(field, scale)}
                    />
                );
            })}

            {hovered.map((group) => (
                <GroupButtons
                    key={`${group.kind}:${group.key}`}
                    group={group}
                    scale={scale}
                    data={data}
                    onChange={onChange}
                />
            ))}

            {active !== null && active.page === page ? (
                <FieldEditor
                    key={`${active.kind}:${active.key}`}
                    field={active}
                    scale={scale}
                    data={data}
                    error={fieldError(active, errors)}
                    stoneOptions={stoneOptions}
                    onDone={() => onActivate(null)}
                    onChange={onChange}
                />
            ) : null}
        </div>
    );
}

const ToolButton = ({
    label,
    onClick,
    disabled,
    children,
}: {
    label: string;
    onClick: () => void;
    disabled?: boolean;
    children: ReactNode;
}) => (
    <button
        type="button"
        aria-label={label}
        title={label}
        disabled={disabled}
        onClick={onClick}
        className="flex size-7 items-center justify-center rounded-sm text-secondary-foreground hover:bg-secondary hover:text-foreground disabled:opacity-30"
    >
        {children}
    </button>
);

/** Add, move and remove for a stone card, a price table or one of its rows. */
function GroupButtons({
    group,
    scale,
    data,
    onChange,
}: {
    group: QuotationField;
    scale: number;
    data: QuotationLetterData;
    onChange: Change;
}) {
    const parts = group.key.split('.');
    const style: CSSProperties = {
        left: Math.min((group.x + group.w) * scale + 4, PAGE_WIDTH * scale - 4),
        top: group.y * scale,
    };
    let buttons: ReactNode = null;

    if (group.kind === 'stone') {
        const index = Number(parts[1]);
        buttons = (
            <>
                <ToolButton
                    label="Move stone card up"
                    disabled={index === 0}
                    onClick={() =>
                        onChange((d) => ({
                            ...d,
                            stones: moveAt(d.stones, index, -1),
                        }))
                    }
                >
                    <ArrowUp className="size-4" aria-hidden />
                </ToolButton>
                <ToolButton
                    label="Move stone card down"
                    disabled={index === data.stones.length - 1}
                    onClick={() =>
                        onChange((d) => ({
                            ...d,
                            stones: moveAt(d.stones, index, 1),
                        }))
                    }
                >
                    <ArrowDown className="size-4" aria-hidden />
                </ToolButton>
                <ToolButton
                    label="Remove stone card"
                    onClick={() =>
                        onChange((d) => ({
                            ...d,
                            stones: removeAt(d.stones, index),
                        }))
                    }
                >
                    <Trash2 className="size-4" aria-hidden />
                </ToolButton>
            </>
        );
    } else if (group.kind === 'area') {
        const index = Number(parts[1]);
        const items = data.areas[index]?.items.length ?? 0;
        buttons = (
            <>
                <ToolButton
                    label="Add a row to this table"
                    disabled={items >= LIMIT_ITEMS}
                    onClick={() =>
                        onChange((d) =>
                            setIn(d, `areas.${index}.items`, [
                                ...(d.areas[index]?.items ?? []),
                                newItem(),
                            ]),
                        )
                    }
                >
                    <Plus className="size-4" aria-hidden />
                </ToolButton>
                <ToolButton
                    label="Move table up"
                    disabled={index === 0}
                    onClick={() =>
                        onChange((d) => ({
                            ...d,
                            areas: moveAt(d.areas, index, -1),
                        }))
                    }
                >
                    <ArrowUp className="size-4" aria-hidden />
                </ToolButton>
                <ToolButton
                    label="Move table down"
                    disabled={index === data.areas.length - 1}
                    onClick={() =>
                        onChange((d) => ({
                            ...d,
                            areas: moveAt(d.areas, index, 1),
                        }))
                    }
                >
                    <ArrowDown className="size-4" aria-hidden />
                </ToolButton>
                <ToolButton
                    label="Remove table"
                    onClick={() =>
                        onChange((d) => ({
                            ...d,
                            areas: removeAt(d.areas, index),
                        }))
                    }
                >
                    <Trash2 className="size-4" aria-hidden />
                </ToolButton>
            </>
        );
    } else {
        const area = Number(parts[1]);
        const index = Number(parts[3]);
        const rows = data.areas[area]?.items ?? [];
        const setRows = (next: QuotationItem[]) =>
            onChange((d) => setIn(d, `areas.${area}.items`, next));
        buttons = (
            <>
                <ToolButton
                    label="Move row up"
                    disabled={index === 0}
                    onClick={() => setRows(moveAt(rows, index, -1))}
                >
                    <ArrowUp className="size-4" aria-hidden />
                </ToolButton>
                <ToolButton
                    label="Move row down"
                    disabled={index === rows.length - 1}
                    onClick={() => setRows(moveAt(rows, index, 1))}
                >
                    <ArrowDown className="size-4" aria-hidden />
                </ToolButton>
                <ToolButton
                    label="Remove row"
                    onClick={() => setRows(removeAt(rows, index))}
                >
                    <Trash2 className="size-4" aria-hidden />
                </ToolButton>
            </>
        );
    }

    return (
        <div
            className="absolute z-20 flex rounded-md border border-sidebar-border bg-background p-0.5 shadow-md"
            style={style}
        >
            {buttons}
        </div>
    );
}

/** The editor for one field: typed over the value, or a small card under it for the ones with more than one part. */
function FieldEditor({
    field,
    scale,
    data,
    error,
    stoneOptions,
    onDone,
    onChange,
}: {
    field: QuotationField;
    scale: number;
    data: QuotationLetterData;
    error?: string;
    stoneOptions: StoneOption[];
    onDone: () => void;
    onChange: Change;
}) {
    const label = fieldLabel(field);
    const set = (key: string, value: unknown) =>
        onChange((d) => setIn(d, key, value));

    switch (field.kind) {
        case 'salutation':
            return (
                <EditorCard
                    field={field}
                    scale={scale}
                    label={label}
                    error={error}
                    onDone={onDone}
                    initial={{
                        title: data.title ?? '',
                        first: data.first_name,
                    }}
                    onCommit={(value) =>
                        onChange((d) => ({
                            ...d,
                            title:
                                value.title === ''
                                    ? null
                                    : (value.title as QuotationLetterData['title']),
                            first_name: value.first,
                        }))
                    }
                    render={(value, update) => (
                        <>
                            <div
                                className="flex gap-1"
                                role="radiogroup"
                                aria-label="Ms. or Mr."
                            >
                                {[
                                    ['Ms.', 'Ms.'],
                                    ['Mr.', 'Mr.'],
                                    ['', 'Not set'],
                                ].map(([option, text]) => (
                                    <Button
                                        key={text}
                                        type="button"
                                        size="sm"
                                        variant={
                                            value.title === option
                                                ? 'default'
                                                : 'outline'
                                        }
                                        role="radio"
                                        aria-checked={value.title === option}
                                        onClick={() =>
                                            update({ ...value, title: option })
                                        }
                                    >
                                        {text}
                                    </Button>
                                ))}
                            </div>
                            <div className="space-y-1">
                                <Label
                                    htmlFor="salutation-first"
                                    className="text-xs"
                                >
                                    First name
                                </Label>
                                <Input
                                    id="salutation-first"
                                    autoFocus
                                    value={value.first}
                                    maxLength={80}
                                    onChange={(event) =>
                                        update({
                                            ...value,
                                            first: event.target.value,
                                        })
                                    }
                                />
                            </div>
                        </>
                    )}
                />
            );

        case 'description': {
            const remarksKey = field.key.replace(/description$/, 'remarks');

            return (
                <EditorCard
                    field={field}
                    scale={scale}
                    label={label}
                    error={error}
                    onDone={onDone}
                    initial={{
                        description: textOf(data, field.key),
                        remarks: textOf(data, remarksKey),
                    }}
                    onCommit={(value) =>
                        onChange((d) =>
                            setIn(
                                setIn(d, field.key, value.description),
                                remarksKey,
                                value.remarks.trim() === ''
                                    ? null
                                    : value.remarks,
                            ),
                        )
                    }
                    render={(value, update) => (
                        <>
                            <div className="space-y-1">
                                <Label
                                    htmlFor="item-description"
                                    className="text-xs"
                                >
                                    Item
                                </Label>
                                <Input
                                    id="item-description"
                                    autoFocus
                                    value={value.description}
                                    maxLength={200}
                                    onChange={(event) =>
                                        update({
                                            ...value,
                                            description: event.target.value,
                                        })
                                    }
                                />
                            </div>
                            <div className="space-y-1">
                                <Label
                                    htmlFor="item-remarks"
                                    className="text-xs"
                                >
                                    Remarks (in red under it)
                                </Label>
                                <Input
                                    id="item-remarks"
                                    value={value.remarks}
                                    maxLength={200}
                                    placeholder="Bookmatched"
                                    onChange={(event) =>
                                        update({
                                            ...value,
                                            remarks: event.target.value,
                                        })
                                    }
                                />
                            </div>
                        </>
                    )}
                />
            );
        }

        case 'delivery':
            return (
                <EditorCard
                    field={field}
                    scale={scale}
                    label={label}
                    error={error}
                    onDone={onDone}
                    initial={{
                        free: data.delivery_is_free,
                        amount: fromDecimal(data.delivery_fee),
                    }}
                    onCommit={(value) =>
                        onChange((d) => ({
                            ...d,
                            delivery_is_free: value.free,
                            delivery_fee: value.free
                                ? null
                                : toDecimal(value.amount),
                        }))
                    }
                    render={(value, update) => (
                        <>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={value.free}
                                    onChange={(event) =>
                                        update({
                                            ...value,
                                            free: event.target.checked,
                                        })
                                    }
                                />
                                Free (prints FREE)
                            </label>
                            <div className="space-y-1">
                                <Label
                                    htmlFor="delivery-amount"
                                    className="text-xs"
                                >
                                    Amount (₱)
                                </Label>
                                <Input
                                    id="delivery-amount"
                                    autoFocus
                                    inputMode="decimal"
                                    value={value.amount}
                                    disabled={value.free}
                                    onChange={(event) =>
                                        update({
                                            ...value,
                                            amount: event.target.value,
                                        })
                                    }
                                />
                            </div>
                        </>
                    )}
                />
            );

        case 'photo': {
            const index = Number(field.key.split('.')[1]);

            return (
                <EditorCard
                    field={field}
                    scale={scale}
                    label={label}
                    error={error}
                    onDone={onDone}
                    initial={{
                        stone: String(data.stones[index]?.stone_id ?? ''),
                    }}
                    onCommit={(value) => {
                        const picked = stoneOptions.find(
                            (option) => String(option.id) === value.stone,
                        );
                        onChange((d) => {
                            const card = d.stones[index];

                            return card === undefined
                                ? d
                                : setIn(d, `stones.${index}`, {
                                      ...card,
                                      stone_id: picked?.id ?? null,
                                      name:
                                          card.name.trim() === '' && picked
                                              ? picked.name
                                              : card.name,
                                      origin:
                                          card.origin ?? picked?.origin ?? null,
                                  });
                        });
                    }}
                    render={(value, update) => (
                        <div className="space-y-1">
                            <Label htmlFor="stone-photo" className="text-xs">
                                The photo from (turned to landscape)
                            </Label>
                            <select
                                id="stone-photo"
                                autoFocus
                                value={value.stone}
                                onChange={(event) =>
                                    update({ stone: event.target.value })
                                }
                                className="h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm"
                            >
                                <option value="">No photo</option>
                                {stoneOptions.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                />
            );
        }

        case 'multiline':
            return (
                <InlineText
                    field={field}
                    scale={scale}
                    label={label}
                    error={error}
                    multiline
                    initial={textOf(data, field.key)}
                    onDone={onDone}
                    onCommit={(value) => set(field.key, value)}
                />
            );

        case 'date':
            return (
                <InlineText
                    field={field}
                    scale={scale}
                    label={label}
                    error={error}
                    type="date"
                    initial={data.letter_date}
                    onDone={onDone}
                    onCommit={(value) =>
                        value !== '' && set('letter_date', value)
                    }
                />
            );

        case 'money':
        case 'quantity':
            return (
                <InlineText
                    field={field}
                    scale={scale}
                    label={label}
                    error={error}
                    inputMode="decimal"
                    initial={fromDecimal(
                        (getIn(data, field.key) as string | null) ?? null,
                    )}
                    onDone={onDone}
                    onCommit={(value) => {
                        const decimal = toDecimal(value);

                        // A row always has a quantity: blank leaves it as it was.
                        if (decimal !== null || field.kind === 'money') {
                            set(field.key, decimal);
                        }
                    }}
                />
            );

        default: {
            const nullable = /\.(origin|size)$/.test(field.key);

            return (
                <InlineText
                    field={field}
                    scale={scale}
                    label={label}
                    error={error}
                    initial={textOf(data, field.key)}
                    onDone={onDone}
                    onCommit={(value) =>
                        set(
                            field.key,
                            nullable && value.trim() === '' ? null : value,
                        )
                    }
                />
            );
        }
    }
}

/** Typing over the value itself: Enter (⌘/Ctrl+Enter in the opening message) or leaving the field keeps it, Escape drops it. */
function InlineText({
    field,
    scale,
    label,
    error,
    initial,
    multiline,
    type,
    inputMode,
    onCommit,
    onDone,
}: {
    field: QuotationField;
    scale: number;
    label: string;
    error?: string;
    initial: string;
    multiline?: boolean;
    type?: 'date';
    inputMode?: 'decimal';
    onCommit: (value: string) => void;
    onDone: () => void;
}) {
    const [value, setValue] = useState(initial);
    const finished = useRef(false);
    const finish = (keep: boolean) => {
        if (finished.current) {
            return;
        }

        finished.current = true;

        if (keep && value !== initial) {
            onCommit(value);
        }

        onDone();
    };
    const shared = {
        'aria-label': label,
        'aria-invalid': error ? true : undefined,
        title: error,
        autoFocus: true,
        value,
        onBlur: () => finish(true),
        className: `absolute z-30 rounded-[2px] bg-white px-[3px] text-black shadow-lg outline-none ${
            error ? 'ring-2 ring-red-500' : 'ring-2 ring-sky-500'
        }`,
    };

    return multiline ? (
        <textarea
            {...shared}
            style={{
                ...editorBox(field, scale),
                lineHeight: 1.15,
                resize: 'none',
            }}
            onChange={(event) => setValue(event.target.value)}
            onKeyDown={(event) => {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    finish(false);
                } else if (
                    event.key === 'Enter' &&
                    (event.metaKey || event.ctrlKey)
                ) {
                    event.preventDefault();
                    finish(true);
                }
            }}
        />
    ) : (
        <input
            {...shared}
            type={type ?? 'text'}
            inputMode={inputMode}
            style={editorBox(field, scale)}
            onChange={(event) => setValue(event.target.value)}
            onKeyDown={(event) => {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    finish(false);
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                    finish(true);
                }
            }}
        />
    );
}

/**
 * A small card under a field, for values with more than one part (Ms./Mr.
 * and the first name; an item and its remarks; the delivery fee or FREE; a
 * card's photo). Done, Enter or a click elsewhere keeps the change; Cancel
 * or Escape drops it.
 */
function EditorCard<T>({
    field,
    scale,
    label,
    error,
    initial,
    render,
    onCommit,
    onDone,
}: {
    field: QuotationField;
    scale: number;
    label: string;
    error?: string;
    initial: T;
    render: (value: T, update: (value: T) => void) => ReactNode;
    onCommit: (value: T) => void;
    onDone: () => void;
}) {
    const [value, setValue] = useState(initial);
    const card = useRef<HTMLFormElement>(null);
    const latest = useRef({ value, finished: false });
    latest.current.value = value;

    const finish = (keep: boolean) => {
        if (latest.current.finished) {
            return;
        }

        latest.current.finished = true;

        if (
            keep &&
            JSON.stringify(latest.current.value) !== JSON.stringify(initial)
        ) {
            onCommit(latest.current.value);
        }

        onDone();
    };
    const finishRef = useRef(finish);
    finishRef.current = finish;

    useEffect(() => {
        const outside = (event: MouseEvent) => {
            if (card.current && !card.current.contains(event.target as Node)) {
                finishRef.current(true);
            }
        };
        document.addEventListener('mousedown', outside);

        return () => document.removeEventListener('mousedown', outside);
    }, []);

    const width = 272;
    const left = Math.max(
        4,
        Math.min(field.x * scale, PAGE_WIDTH * scale - width - 4),
    );

    return (
        <form
            ref={card}
            aria-label={label}
            className="absolute z-30 space-y-3 rounded-md border border-sidebar-border bg-background p-3 text-sm shadow-xl"
            style={{ left, top: (field.y + field.h) * scale + 6, width }}
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                finish(true);
            }}
            onKeyDown={(event) => {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    finish(false);
                }
            }}
        >
            <p className="flex items-center gap-1.5 text-xs font-bold">
                {field.kind === 'photo' ? (
                    <ImageIcon className="size-3.5" aria-hidden />
                ) : null}
                {label}
            </p>
            {render(value, setValue)}
            {error ? <p className="text-xs text-red-600">{error}</p> : null}
            <div className="flex justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => finish(false)}
                >
                    Cancel
                </Button>
                <Button type="submit" size="sm">
                    Done
                </Button>
            </div>
        </form>
    );
}
