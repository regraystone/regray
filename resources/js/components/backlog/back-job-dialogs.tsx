import { router, usePage } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    BACK_JOB_CONCERN_MAX_LENGTH,
    BACK_JOB_NOTE_MAX_LENGTH,
    BACK_JOB_TITLE_MAX_LENGTH,
    backJobExtraField,
    backJobFileGroups,
    isFutureVisit,
} from '@/lib/back-job-rules';
import StatusUpdateDialog from '@/components/status-update-dialog';
import {
    approverChoice,
    isQuoteMove,
    type QuotationApprover,
} from '@/lib/status-rules';
import {
    BACK_JOB_PROCESS_LABELS,
    BACK_JOB_TRACK_LABELS,
} from '@/lib/back-job-statuses';
import {
    cancel as cancelRoute,
    handOff as handOffRoute,
    process as processRoute,
    scope as scopeRoute,
    status as statusRoute,
    store as storeRoute,
    update as updateRoute,
} from '@/routes/backlog';
import {
    approve as approveRoute,
    reject as rejectRoute,
    store as proposeRoute,
} from '@/routes/backlog/schedules';
import type { BackJobAction, BackJobRow } from '@/types/back-job';

const LABEL_CLASS = 'text-sm font-bold tracking-[0.05em] uppercase';

const visitFormatter = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
});

/** A visit's start (and end), as the dialogs and pages read it. */
export const visitLabel = (startsAt: string, endsAt: string | null): string =>
    endsAt === null
        ? visitFormatter.format(new Date(startsAt))
        : `${visitFormatter.format(new Date(startsAt))} – ${visitFormatter.format(new Date(endsAt))}`;

/**
 * One back-job step as a dialog: its fields, a confirm that posts them to the
 * step's route, and the server's refusal (the first error) under them. The
 * server checks again who may and whether the state allows it.
 */
const StepDialog = ({
    open,
    onOpenChange,
    title,
    description,
    confirmLabel,
    destructive = false,
    canSubmit,
    submit,
    testId,
    children,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: ReactNode;
    confirmLabel: string;
    destructive?: boolean;
    canSubmit: boolean;
    /** The route and the body to post: a FormData when it carries photos. */
    submit: () => { url: string; body: Record<string, unknown> | FormData };
    testId: string;
    children?: ReactNode;
}) => {
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        if (open) {
            setError(null);
        }
    }, [open]);

    const confirm = () => {
        if (!canSubmit || saving) {
            return;
        }

        const { url, body } = submit();

        router.post(url, body as Record<string, never>, {
            preserveScroll: true,
            forceFormData: body instanceof FormData,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onSuccess: () => onOpenChange(false),
            onError: (bag) => setError(Object.values(bag)[0] ?? null),
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => !saving && onOpenChange(next)}
        >
            <DialogContent data-testid={testId}>
                <DialogHeader>
                    <DialogTitle className="text-2xl font-bold tracking-[-0.03em]">
                        {title}
                    </DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>

                {children ? <div className="space-y-4">{children}</div> : null}

                {error ? (
                    <p className="text-sm text-destructive" role="alert">
                        {error}
                    </p>
                ) : null}

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                        disabled={saving}
                    >
                        Back
                    </Button>
                    <Button
                        type="button"
                        variant={destructive ? 'destructive' : 'default'}
                        onClick={confirm}
                        disabled={!canSubmit || saving}
                    >
                        {saving ? <Spinner /> : null}
                        {confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
};

/** A labelled free-text note, optional unless `required`. */
const NoteField = ({
    id,
    label,
    value,
    onChange,
    placeholder,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    placeholder?: string;
}) => (
    <div className="space-y-2">
        <Label htmlFor={id} className={LABEL_CLASS}>
            {label}
        </Label>
        <Textarea
            id={id}
            value={value}
            onChange={(event) => onChange(event.target.value)}
            maxLength={BACK_JOB_NOTE_MAX_LENGTH}
            rows={3}
            className="resize-none rounded-none"
            placeholder={placeholder}
        />
    </div>
);

export type LoggableInquiry = { reference: string; label: string };

/**
 * Log a back job on a closed inquiry the coordinator looks after, or edit one
 * not yet scoped (`editing`): the title and what the client reported.
 */
export const BackJobFormDialog = ({
    open,
    onOpenChange,
    inquiries,
    editing,
    initialInquiry,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    inquiries: LoggableInquiry[];
    editing: { reference: string; title: string; concern: string } | null;
    initialInquiry?: string;
}) => {
    const [inquiry, setInquiry] = useState('');
    const [title, setTitle] = useState('');
    const [concern, setConcern] = useState('');

    useEffect(() => {
        if (open) {
            setInquiry(initialInquiry ?? '');
            setTitle(editing?.title ?? '');
            setConcern(editing?.concern ?? '');
        }
    }, [open, editing, initialInquiry]);

    const canSubmit =
        (editing !== null || inquiry !== '') &&
        title.trim() !== '' &&
        concern.trim() !== '';

    return (
        <StepDialog
            open={open}
            onOpenChange={onOpenChange}
            testId="back-job-form-dialog"
            title={editing ? `Edit ${editing.reference}` : 'Log back job'}
            description={
                editing
                    ? 'Correct what the client reported, until sales decides its scope.'
                    : 'A concern the client raised after the project closed. The inquiry’s sales handler then decides whether it is in scope.'
            }
            confirmLabel={editing ? 'Save' : 'Log back job'}
            canSubmit={canSubmit}
            submit={() => {
                return {
                    url: editing
                        ? updateRoute.url(editing.reference)
                        : storeRoute.url(inquiry),
                    body: { title: title.trim(), concern: concern.trim() },
                };
            }}
        >
            {editing ? null : (
                <div className="space-y-2">
                    <Label htmlFor="back-job-inquiry" className={LABEL_CLASS}>
                        Closed inquiry
                    </Label>
                    {inquiries.length === 0 ? (
                        <p className="text-sm text-secondary-foreground">
                            You look after no closed inquiry yet. Logistics
                            names a project’s coordinator when it closes it.
                        </p>
                    ) : (
                        <Select value={inquiry} onValueChange={setInquiry}>
                            <SelectTrigger
                                id="back-job-inquiry"
                                className="w-full rounded-none"
                            >
                                <SelectValue placeholder="Choose the inquiry" />
                            </SelectTrigger>
                            <SelectContent>
                                {inquiries.map((option) => (
                                    <SelectItem
                                        key={option.reference}
                                        value={option.reference}
                                    >
                                        {option.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                </div>
            )}
            <div className="space-y-2">
                <Label htmlFor="back-job-title" className={LABEL_CLASS}>
                    Title
                </Label>
                <Input
                    id="back-job-title"
                    value={title}
                    onChange={(event) => setTitle(event.target.value)}
                    maxLength={BACK_JOB_TITLE_MAX_LENGTH}
                    className="rounded-none"
                    placeholder="Loose tile by the kitchen door"
                />
            </div>
            <div className="space-y-2">
                <Label htmlFor="back-job-concern" className={LABEL_CLASS}>
                    Concern
                </Label>
                <Textarea
                    id="back-job-concern"
                    value={concern}
                    onChange={(event) => setConcern(event.target.value)}
                    maxLength={BACK_JOB_CONCERN_MAX_LENGTH}
                    rows={4}
                    className="resize-none rounded-none"
                    placeholder="What the client reported, where, and since when"
                />
            </div>
        </StepDialog>
    );
};

type RowDialogProps = {
    row: BackJobRow;
    onOpenChange: (open: boolean) => void;
};

/** The sales handler's call, once and final. */
const ScopeDialog = ({ row, onOpenChange }: RowDialogProps) => {
    const [scope, setScope] = useState('');
    const [note, setNote] = useState('');

    return (
        <StepDialog
            open
            onOpenChange={onOpenChange}
            testId="back-job-scope-dialog"
            title={`Scope of ${row.reference}`}
            description="In scope is covered (warranty): the coordinator gives it to logistics. Out of scope is quoted to the client first. This is final."
            confirmLabel="Decide"
            canSubmit={scope !== ''}
            submit={() => ({
                url: scopeRoute.url(row.reference),
                body: { scope, note },
            })}
        >
            <div className="space-y-2">
                <Label htmlFor="back-job-scope" className={LABEL_CLASS}>
                    Scope
                </Label>
                <Select value={scope} onValueChange={setScope}>
                    <SelectTrigger
                        id="back-job-scope"
                        className="w-full rounded-none"
                    >
                        <SelectValue placeholder="Choose" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="in_scope">
                            In scope (covered)
                        </SelectItem>
                        <SelectItem value="out_of_scope">
                            Out of scope (to be quoted)
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <NoteField
                id="back-job-scope-note"
                label="Note (optional)"
                value={note}
                onChange={setNote}
            />
        </StepDialog>
    );
};

const HandOffDialog = ({ row, onOpenChange }: RowDialogProps) => {
    const [note, setNote] = useState('');

    return (
        <StepDialog
            open
            onOpenChange={onOpenChange}
            testId="back-job-hand-off-dialog"
            title={`Give ${row.reference} to logistics`}
            description="Everyone in logistics is told. Whoever proposes the first visit takes it."
            confirmLabel="Give to logistics"
            canSubmit
            submit={() => ({
                url: handOffRoute.url(row.reference),
                body: { note },
            })}
        >
            <NoteField
                id="back-job-hand-off-note"
                label="Note for logistics (optional)"
                value={note}
                onChange={setNote}
            />
        </StepDialog>
    );
};

const ProposeVisitDialog = ({ row, onOpenChange }: RowDialogProps) => {
    const [startsAt, setStartsAt] = useState('');
    const [endsAt, setEndsAt] = useState('');
    const [note, setNote] = useState('');
    const startsInFuture = isFutureVisit(Date.parse(startsAt), Date.now());
    const endsAfter =
        endsAt === '' || Date.parse(endsAt) > Date.parse(startsAt);

    return (
        <StepDialog
            open
            onOpenChange={onOpenChange}
            testId="back-job-propose-dialog"
            title={
                row.visit
                    ? `Reschedule ${row.reference}`
                    : `Propose a visit for ${row.reference}`
            }
            description={
                row.visit
                    ? `The approved visit (${visitLabel(row.visit.startsAt, row.visit.endsAt)}) stands until the coordinator approves this one.`
                    : 'The coordinator approves it, or rejects it with a reason.'
            }
            confirmLabel="Propose visit"
            canSubmit={startsInFuture && endsAfter}
            submit={() => ({
                url: proposeRoute.url(row.reference),
                body: { startsAt, endsAt: endsAt || null, note },
            })}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-2">
                    <Label htmlFor="visit-starts" className={LABEL_CLASS}>
                        Starts
                    </Label>
                    <Input
                        id="visit-starts"
                        type="datetime-local"
                        value={startsAt}
                        onChange={(event) => setStartsAt(event.target.value)}
                        className="rounded-none"
                    />
                </div>
                <div className="space-y-2">
                    <Label htmlFor="visit-ends" className={LABEL_CLASS}>
                        Ends (optional)
                    </Label>
                    <Input
                        id="visit-ends"
                        type="datetime-local"
                        value={endsAt}
                        onChange={(event) => setEndsAt(event.target.value)}
                        className="rounded-none"
                    />
                </div>
            </div>
            {startsAt !== '' && !startsInFuture ? (
                <p className="text-sm text-destructive">
                    The visit has to start in the future.
                </p>
            ) : null}
            {!endsAfter ? (
                <p className="text-sm text-destructive">
                    The visit has to end after it starts.
                </p>
            ) : null}
            <NoteField
                id="visit-note"
                label="Note (optional)"
                value={note}
                onChange={setNote}
                placeholder="Who goes, what they bring"
            />
        </StepDialog>
    );
};

const DecideVisitDialog = ({ row, onOpenChange }: RowDialogProps) => {
    const [decision, setDecision] = useState('');
    const [note, setNote] = useState('');
    const visit = row.proposedVisit;

    if (visit === null) {
        return null;
    }

    return (
        <StepDialog
            open
            onOpenChange={onOpenChange}
            testId="back-job-decide-dialog"
            title={`Visit for ${row.reference}`}
            description={
                <>
                    Proposed for{' '}
                    <strong>{visitLabel(visit.startsAt, visit.endsAt)}</strong>
                    {visit.note ? `: ${visit.note}` : '.'}
                </>
            }
            confirmLabel={
                decision === 'reject' ? 'Reject visit' : 'Approve visit'
            }
            destructive={decision === 'reject'}
            canSubmit={
                decision === 'approve' ||
                (decision === 'reject' && note.trim() !== '')
            }
            submit={() => ({
                url:
                    decision === 'approve'
                        ? approveRoute.url([row.reference, visit.id])
                        : rejectRoute.url([row.reference, visit.id]),
                body: { note },
            })}
        >
            <div className="space-y-2">
                <Label htmlFor="visit-decision" className={LABEL_CLASS}>
                    Decision
                </Label>
                <Select value={decision} onValueChange={setDecision}>
                    <SelectTrigger
                        id="visit-decision"
                        className="w-full rounded-none"
                    >
                        <SelectValue placeholder="Choose" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="approve">Approve</SelectItem>
                        <SelectItem value="reject">Reject</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <NoteField
                id="visit-decision-note"
                label={
                    decision === 'reject'
                        ? 'Why it does not work'
                        : 'Note (optional)'
                }
                value={note}
                onChange={setNote}
            />
        </StepDialog>
    );
};

const ProcessDialog = ({ row, onOpenChange }: RowDialogProps) => {
    const [to, setTo] = useState('');
    const [note, setNote] = useState('');

    return (
        <StepDialog
            open
            onOpenChange={onOpenChange}
            testId="back-job-process-dialog"
            title={`Logistics status of ${row.reference}`}
            description={
                row.processStatus
                    ? `Now ${BACK_JOB_PROCESS_LABELS[row.processStatus]}. Completed is final.`
                    : 'Start the work once the visit is under way. Completed is final.'
            }
            confirmLabel="Update status"
            canSubmit={to !== '' && note.trim() !== ''}
            submit={() => ({
                url: processRoute.url(row.reference),
                body: { to, note },
            })}
        >
            <div className="space-y-2">
                <Label htmlFor="back-job-process" className={LABEL_CLASS}>
                    New status
                </Label>
                <Select value={to} onValueChange={setTo}>
                    <SelectTrigger
                        id="back-job-process"
                        className="w-full rounded-none"
                    >
                        <SelectValue placeholder="Choose" />
                    </SelectTrigger>
                    <SelectContent>
                        {row.processTargets.map((value) => (
                            <SelectItem key={value} value={value}>
                                {BACK_JOB_PROCESS_LABELS[value]}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
            <NoteField
                id="back-job-process-note"
                label="Note"
                value={note}
                onChange={setNote}
                placeholder="What was done, or why it waits"
            />
        </StepDialog>
    );
};

const CancelDialog = ({ row, onOpenChange }: RowDialogProps) => {
    const [reason, setReason] = useState('');

    return (
        <StepDialog
            open
            onOpenChange={onOpenChange}
            testId="back-job-cancel-dialog"
            title={`Cancel ${row.reference}`}
            description="Withdraw the back job: the client no longer needs it, or it was logged by mistake. It cannot be reopened."
            confirmLabel="Cancel back job"
            destructive
            canSubmit={reason.trim() !== ''}
            submit={() => ({
                url: cancelRoute.url(row.reference),
                body: { reason },
            })}
        >
            <NoteField
                id="back-job-cancel-reason"
                label="Reason"
                value={reason}
                onChange={setReason}
            />
        </StepDialog>
    );
};

/**
 * Release 2: a sales (quotation) or payment move, in the Inquiry list's own
 * Update Status dialog, with the files and the amount the move takes.
 */
const TrackDialog = ({
    row,
    onOpenChange,
    track,
}: RowDialogProps & { track: 'sales' | 'payment' }) => {
    const current = track === 'sales' ? row.salesStatus : row.paymentStatus;
    const targets = track === 'sales' ? row.salesTargets : row.paymentTargets;
    // Sent by each page that opens it (Backlog, a back job's page, an inquiry's Back jobs tab).
    const { quotationApprovers } = usePage<{
        quotationApprovers?: QuotationApprover[] | null;
    }>().props;

    return (
        <StatusUpdateDialog
            open
            onOpenChange={onOpenChange}
            current={
                current === null ? null : (
                    <span className="text-sm font-bold">
                        {BACK_JOB_TRACK_LABELS[current] ?? current}
                    </span>
                )
            }
            targets={targets.map((value) => ({
                value,
                label: BACK_JOB_TRACK_LABELS[value] ?? value,
            }))}
            fileGroups={(to) => backJobFileGroups(track, to)}
            extraFieldFor={(to) => backJobExtraField(track, to)}
            choiceFor={(to) =>
                isQuoteMove(track, to)
                    ? approverChoice(quotationApprovers)
                    : null
            }
            submitUrl={statusRoute.url(row.reference)}
            payload={{ track }}
        />
    );
};

/**
 * The steps a back job's row (or its page) opens, by action: `open(action,
 * row)` shows that step's dialog, and `dialogs` renders whichever is open.
 */
export const useBackJobDialogs = () => {
    const [active, setActive] = useState<{
        action: BackJobAction;
        row: BackJobRow;
    } | null>(null);
    const close = (open: boolean) => {
        if (!open) {
            setActive(null);
        }
    };

    const open = (action: BackJobAction, row: BackJobRow) =>
        setActive({ action, row });

    const props =
        active === null ? null : { row: active.row, onOpenChange: close };

    const dialogs =
        active === null || props === null ? null : active.action === 'edit' ? (
            <BackJobFormDialog
                open
                onOpenChange={close}
                inquiries={[]}
                editing={{
                    reference: active.row.reference,
                    title: active.row.title,
                    concern: active.row.concern,
                }}
            />
        ) : active.action === 'scope' ? (
            <ScopeDialog {...props} />
        ) : active.action === 'handOff' ? (
            <HandOffDialog {...props} />
        ) : active.action === 'propose' ? (
            <ProposeVisitDialog {...props} />
        ) : active.action === 'decideSchedule' ? (
            <DecideVisitDialog {...props} />
        ) : active.action === 'process' ? (
            <ProcessDialog {...props} />
        ) : active.action === 'status.sales' ||
          active.action === 'status.payment' ? (
            <TrackDialog
                {...props}
                track={active.action === 'status.sales' ? 'sales' : 'payment'}
            />
        ) : (
            <CancelDialog {...props} />
        );

    return { open, dialogs };
};
