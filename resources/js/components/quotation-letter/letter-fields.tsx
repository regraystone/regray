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
import { uploadQuotationPhoto } from '@/lib/quotation-letter-api';
import {
    fromDecimal,
    getIn,
    moveAt,
    removeAt,
    setIn,
    toDecimal,
} from '@/lib/quotation-letter-paths';
import type {
    QuotationFee,
    QuotationField,
    QuotationItem,
    QuotationLetterData,
    QuotationOwnerOption,
    QuotationProject,
    QuotationStone,
} from '@/types/assistant';

export type StoneOption = { id: number; name: string; origin: string | null };

type Change = (
    change: (data: QuotationLetterData) => QuotationLetterData,
) => void;

const GROUPS = new Set<QuotationField['kind']>([
    'stone',
    'area',
    'item',
    'fee-row',
    'fees',
]);

const LIMIT_ITEMS = 30;

const LIMIT_FEES = 8;

const LABELS: Array<[RegExp, string]> = [
    [/^to_name$/, 'To'],
    [/^subject$/, 'Subject'],
    [/^letter_date$/, 'Date'],
    [/^location$/, 'Location'],
    [/^prepared_by\.0$/, 'By: the sales person'],
    [/^prepared_by\.1$/, 'By: the technical person'],
    [/^salutation$/, 'Dear … (Ms./Mr. and first name)'],
    [/^opening_message$/, 'Opening message'],
    [/^owner$/, 'Owner (under BEST REGARDS and in the contact sentence)'],
    [/\.stones\.\d+\.name$/, 'Stone name'],
    [/\.stones\.\d+\.origin$/, 'Origin'],
    [/\.stones\.\d+\.size$/, 'Size'],
    [/\.stones\.\d+\.thickness$/, 'Thickness'],
    [/\.stones\.\d+\.stone_id$/, 'Stone photo'],
    [/^areas\.\d+\.name$/, 'Project name'],
    [/^areas\.\d+\.photo$/, 'Project photo'],
    [/^fees\.\d+\.label$/, 'Fee'],
    [/^fees\.\d+\.note$/, 'Note (in red after the fee)'],
    [/^fees\.\d+\.amount$/, 'Amount, or a word such as FREE'],
    [/\.description$/, 'Item and remarks'],
    [/\.unit_price$/, 'Unit price'],
    [/\.discounted_price$/, 'Discounted price'],
    [/\.quantity$/, 'Quantity'],
    [/\.unit$/, 'Unit'],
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
        owner: ['owner_id', 'owner_landline'],
        description: [field.key, field.key.replace(/description$/, 'remarks')],
        fee: [field.key, field.key.replace(/amount$/, 'text')],
        'project-photo': [
            field.key.replace(/photo$/, 'photo_file_id'),
            field.key.replace(/photo$/, 'photo_path'),
        ],
    };

    for (const key of keys[field.kind] ?? [field.key]) {
        if (errors[key]) {
            return errors[key];
        }
    }

    return field.key.startsWith('prepared_by') ? errors.prepared_by : undefined;
};

/** A new fee for the cost summary, for the person to name and price. */
export const newFee = (): QuotationFee => ({
    label: 'New fee',
    note: null,
    amount: null,
    text: null,
});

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
    ownerOptions,
    projects,
    letterId,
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
    /** The owners the letter may name, with what it would print for each. */
    ownerOptions: QuotationOwnerOption[];
    /** The inquiry's projects and their photos, for a project's photo. */
    projects: QuotationProject[];
    letterId: number;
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
                    ownerOptions={ownerOptions}
                    projects={projects}
                    letterId={letterId}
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
        const area = Number(parts[1]);
        const index = Number(parts[3]);
        const cards = data.areas[area]?.stones ?? [];
        const setCards = (next: QuotationStone[]) =>
            onChange((d) => setIn(d, `areas.${area}.stones`, next));
        buttons = (
            <>
                <ToolButton
                    label="Move stone card up"
                    disabled={index === 0}
                    onClick={() => setCards(moveAt(cards, index, -1))}
                >
                    <ArrowUp className="size-4" aria-hidden />
                </ToolButton>
                <ToolButton
                    label="Move stone card down"
                    disabled={index === cards.length - 1}
                    onClick={() => setCards(moveAt(cards, index, 1))}
                >
                    <ArrowDown className="size-4" aria-hidden />
                </ToolButton>
                <ToolButton
                    label="Remove stone card"
                    onClick={() => setCards(removeAt(cards, index))}
                >
                    <Trash2 className="size-4" aria-hidden />
                </ToolButton>
            </>
        );
    } else if (group.kind === 'fees') {
        buttons = (
            <ToolButton
                label="Add a fee"
                disabled={data.fees.length >= LIMIT_FEES}
                onClick={() =>
                    onChange((d) => ({ ...d, fees: [...d.fees, newFee()] }))
                }
            >
                <Plus className="size-4" aria-hidden />
            </ToolButton>
        );
    } else if (group.kind === 'fee-row') {
        const index = Number(parts[1]);
        const setFees = (next: QuotationFee[]) =>
            onChange((d) => ({ ...d, fees: next }));
        buttons = (
            <>
                <ToolButton
                    label="Move fee up"
                    disabled={index === 0}
                    onClick={() => setFees(moveAt(data.fees, index, -1))}
                >
                    <ArrowUp className="size-4" aria-hidden />
                </ToolButton>
                <ToolButton
                    label="Move fee down"
                    disabled={index === data.fees.length - 1}
                    onClick={() => setFees(moveAt(data.fees, index, 1))}
                >
                    <ArrowDown className="size-4" aria-hidden />
                </ToolButton>
                <ToolButton
                    label="Remove fee"
                    onClick={() => setFees(removeAt(data.fees, index))}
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
                    label="Move project up"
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
                    label="Move project down"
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
                    label="Remove project"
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
    ownerOptions,
    projects,
    letterId,
    onDone,
    onChange,
}: {
    field: QuotationField;
    scale: number;
    data: QuotationLetterData;
    error?: string;
    stoneOptions: StoneOption[];
    ownerOptions: QuotationOwnerOption[];
    projects: QuotationProject[];
    letterId: number;
    onDone: () => void;
    onChange: Change;
}) {
    const label = fieldLabel(field);
    const set = (key: string, value: unknown) =>
        onChange((d) => setIn(d, key, value));

    switch (field.kind) {
        case 'owner':
            return (
                <OwnerEditor
                    field={field}
                    scale={scale}
                    label={label}
                    error={error}
                    data={data}
                    ownerOptions={ownerOptions}
                    onDone={onDone}
                    onChange={onChange}
                />
            );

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

        case 'fee': {
            const base = field.key.replace(/\.amount$/, '');
            const fee = getIn(data, base) as QuotationFee | undefined;

            return (
                <EditorCard
                    field={field}
                    scale={scale}
                    label={label}
                    error={error}
                    onDone={onDone}
                    initial={{
                        word: fee?.text !== null && fee?.text !== undefined,
                        amount: fromDecimal(fee?.amount ?? null),
                        text: fee?.text ?? '',
                    }}
                    onCommit={(value) =>
                        onChange((d) => {
                            const current = getIn(d, base) as
                                | QuotationFee
                                | undefined;

                            return current === undefined
                                ? d
                                : setIn(d, base, {
                                      ...current,
                                      amount: value.word
                                          ? null
                                          : toDecimal(value.amount),
                                      text:
                                          value.word && value.text.trim() !== ''
                                              ? value.text.trim()
                                              : null,
                                  });
                        })
                    }
                    render={(value, update) => (
                        <>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={value.word}
                                    onChange={(event) =>
                                        update({
                                            ...value,
                                            word: event.target.checked,
                                            text:
                                                event.target.checked &&
                                                value.text === ''
                                                    ? 'FREE'
                                                    : value.text,
                                        })
                                    }
                                />
                                A word instead (FREE, Client Expense)
                            </label>
                            <div className="space-y-1">
                                <Label htmlFor="fee-value" className="text-xs">
                                    {value.word
                                        ? 'Printed in brackets, adds nothing'
                                        : 'Amount (₱)'}
                                </Label>
                                <Input
                                    id="fee-value"
                                    autoFocus
                                    inputMode={
                                        value.word ? undefined : 'decimal'
                                    }
                                    maxLength={value.word ? 40 : undefined}
                                    value={
                                        value.word ? value.text : value.amount
                                    }
                                    onChange={(event) =>
                                        update(
                                            value.word
                                                ? {
                                                      ...value,
                                                      text: event.target.value,
                                                  }
                                                : {
                                                      ...value,
                                                      amount: event.target
                                                          .value,
                                                  },
                                        )
                                    }
                                />
                            </div>
                        </>
                    )}
                />
            );
        }

        case 'project-photo': {
            const index = Number(field.key.split('.')[1]);

            return (
                <ProjectPhotoEditor
                    field={field}
                    scale={scale}
                    label={label}
                    error={error}
                    letterId={letterId}
                    area={data.areas[index]}
                    projects={projects}
                    onDone={onDone}
                    onPick={(photo) =>
                        onChange((d) =>
                            d.areas[index] === undefined
                                ? d
                                : setIn(d, `areas.${index}`, {
                                      ...d.areas[index],
                                      ...photo,
                                  }),
                        )
                    }
                />
            );
        }

        case 'photo': {
            const cardKey = field.key.replace(/\.stone_id$/, '');
            const current = getIn(data, cardKey) as QuotationStone | undefined;

            return (
                <EditorCard
                    field={field}
                    scale={scale}
                    label={label}
                    error={error}
                    onDone={onDone}
                    initial={{
                        stone: String(current?.stone_id ?? ''),
                    }}
                    onCommit={(value) => {
                        const picked = stoneOptions.find(
                            (option) => String(option.id) === value.stone,
                        );
                        onChange((d) => {
                            const card = getIn(d, cardKey) as
                                | QuotationStone
                                | undefined;

                            return card === undefined
                                ? d
                                : setIn(d, cardKey, {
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
            const nullable = /\.(origin|size|thickness|note)$/.test(field.key);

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
 * The owner the letter names: one of the studio's owners, whose name signs
 * under BEST REGARDS and whose cellular number and email (from their
 * account, shown here but not changed here) go in the contact sentence with
 * the landline typed below. The sentence says "contact us" until all three
 * are there.
 */
function OwnerEditor({
    field,
    scale,
    label,
    error,
    data,
    ownerOptions,
    onDone,
    onChange,
}: {
    field: QuotationField;
    scale: number;
    label: string;
    error?: string;
    data: QuotationLetterData;
    ownerOptions: QuotationOwnerOption[];
    onDone: () => void;
    onChange: Change;
}) {
    return (
        <EditorCard
            field={field}
            scale={scale}
            label={label}
            error={error}
            onDone={onDone}
            initial={{
                id: data.owner_id === null ? '' : String(data.owner_id),
                landline: data.owner_landline ?? '',
            }}
            onCommit={(value) => {
                const chosen = ownerOptions.find(
                    (owner) => String(owner.id) === value.id,
                );

                onChange((d) => ({
                    ...d,
                    owner_id: chosen?.id ?? null,
                    owner_landline:
                        value.landline.trim() === ''
                            ? null
                            : value.landline.trim(),
                    // As the server reads it from the account, so the letter isn't left unsaved by it.
                    owner:
                        chosen === undefined
                            ? null
                            : {
                                  name: chosen.name,
                                  cellular: chosen.cellularNumber,
                                  email: chosen.email,
                              },
                }));
            }}
            render={(value, update) => {
                const chosen = ownerOptions.find(
                    (owner) => String(owner.id) === value.id,
                );

                return (
                    <>
                        <div className="space-y-1">
                            <Label htmlFor="owner-id" className="text-xs">
                                Owner
                            </Label>
                            <select
                                id="owner-id"
                                autoFocus
                                className="h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                value={value.id}
                                onChange={(event) => {
                                    const next = ownerOptions.find(
                                        (owner) =>
                                            String(owner.id) ===
                                            event.target.value,
                                    );
                                    // Their last landline, unless one was typed for this letter.
                                    const typed =
                                        value.landline.trim() !== '' &&
                                        value.landline !==
                                            (chosen?.lastLandline ?? '');

                                    update({
                                        id: event.target.value,
                                        landline: typed
                                            ? value.landline
                                            : (next?.lastLandline ??
                                              value.landline),
                                    });
                                }}
                            >
                                <option value="">None</option>
                                {ownerOptions.map((owner) => (
                                    <option key={owner.id} value={owner.id}>
                                        {owner.name}
                                    </option>
                                ))}
                            </select>
                            <p className="text-xs text-secondary-foreground">
                                They also approve the quotation when you send it
                                as quoted or a revision.
                            </p>
                        </div>
                        {chosen !== undefined ? (
                            <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-0.5 text-xs">
                                <dt className="text-secondary-foreground">
                                    Cellular
                                </dt>
                                <dd className="truncate">
                                    {chosen.cellularNumber ?? '—'}
                                </dd>
                                <dt className="text-secondary-foreground">
                                    Email
                                </dt>
                                <dd className="truncate">{chosen.email}</dd>
                            </dl>
                        ) : null}
                        {chosen !== undefined &&
                        chosen.cellularNumber === null ? (
                            <p className="text-xs text-amber-700 dark:text-amber-400">
                                {chosen.name} has no cellular number on file:
                                they can add it in their profile settings, or an
                                admin on the Accounts page. Until then the
                                letter says &ldquo;contact us&rdquo;.
                            </p>
                        ) : null}
                        <div className="space-y-1">
                            <Label htmlFor="owner-landline" className="text-xs">
                                Landline
                            </Label>
                            <Input
                                id="owner-landline"
                                type="tel"
                                inputMode="tel"
                                maxLength={30}
                                placeholder="(02) 8123 4567"
                                value={value.landline}
                                onChange={(event) =>
                                    update({
                                        ...value,
                                        landline: event.target.value,
                                    })
                                }
                            />
                        </div>
                    </>
                );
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
                {field.kind === 'photo' || field.kind === 'project-photo' ? (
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

/**
 * A project's inspiration photo: one of the photos its client sent (the
 * project's own, or any of the inquiry's for a project added by hand), a
 * photo uploaded here, or none. An upload is kept as soon as it is picked;
 * the letter names it once saved.
 */
function ProjectPhotoEditor({
    field,
    scale,
    label,
    error,
    letterId,
    area,
    projects,
    onPick,
    onDone,
}: {
    field: QuotationField;
    scale: number;
    label: string;
    error?: string;
    letterId: number;
    area: QuotationLetterData['areas'][number] | undefined;
    projects: QuotationProject[];
    onPick: (photo: {
        photo_file_id: number | null;
        photo_path: string | null;
    }) => void;
    onDone: () => void;
}) {
    const [uploading, setUploading] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const own = projects.find((project) => project.id === area?.project_id);
    const offered = own === undefined ? projects : [own];
    const choice =
        area?.photo_path !== null && area?.photo_path !== undefined
            ? 'upload'
            : String(area?.photo_file_id ?? '');

    const upload = (file: File | undefined) => {
        if (file === undefined) {
            return;
        }

        setUploading(true);
        setProblem(null);
        uploadQuotationPhoto(letterId, file)
            .then((path) => {
                onPick({ photo_file_id: null, photo_path: path });
                onDone();
            })
            .catch((reason: unknown) =>
                setProblem(
                    reason instanceof Error
                        ? reason.message
                        : 'The photo couldn’t be uploaded just now.',
                ),
            )
            .finally(() => setUploading(false));
    };

    return (
        <EditorCard
            field={field}
            scale={scale}
            label={label}
            error={problem ?? error}
            onDone={onDone}
            initial={{ choice }}
            onCommit={(value) => {
                if (value.choice !== 'upload') {
                    onPick({
                        photo_file_id:
                            value.choice === '' ? null : Number(value.choice),
                        photo_path: null,
                    });
                }
            }}
            render={(value, update) => (
                <>
                    <div className="space-y-1">
                        <Label htmlFor="project-photo" className="text-xs">
                            A photo the client sent
                        </Label>
                        <select
                            id="project-photo"
                            autoFocus
                            value={value.choice}
                            onChange={(event) =>
                                update({ choice: event.target.value })
                            }
                            className="h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm"
                        >
                            <option value="">No photo</option>
                            {value.choice === 'upload' ? (
                                <option value="upload">
                                    The uploaded photo
                                </option>
                            ) : null}
                            {offered.map((project) =>
                                project.photos.map((photo) => (
                                    <option key={photo.id} value={photo.id}>
                                        {offered.length > 1
                                            ? `${project.name}: ${photo.name}`
                                            : photo.name}
                                    </option>
                                )),
                            )}
                        </select>
                    </div>
                    <div className="space-y-1">
                        <Label
                            htmlFor="project-photo-upload"
                            className="text-xs"
                        >
                            Or upload one (JPG, PNG or WebP, up to 10 MB)
                        </Label>
                        <Input
                            id="project-photo-upload"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            disabled={uploading}
                            onChange={(event) =>
                                upload(event.target.files?.[0])
                            }
                        />
                        {uploading ? (
                            <p className="text-xs text-secondary-foreground">
                                Uploading…
                            </p>
                        ) : null}
                    </div>
                </>
            )}
        />
    );
}
