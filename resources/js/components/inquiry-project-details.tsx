import { Controller, useFormContext, useWatch } from 'react-hook-form';
import FileUpload from '@/components/file-upload';
import FormField, { fieldMessage } from '@/components/form-field';
import InquiryDetailField from '@/components/inquiry-detail-field';
import InquiryPictureChoice, {
    CustomChoiceDescription,
} from '@/components/inquiry-picture-choice';
import InputError from '@/components/input-error';
import { Textarea } from '@/components/ui/textarea';
import { NOTES_MAX } from '@/data/inquiries';
import {
    SIZE_FIELD,
    TABLE_SHAPE_FIELD,
    customAnswerKey,
    findProjectService,
    pickedChoice,
    projectFields,
    sizeKindFor,
    type ServiceField,
} from '@/lib/inquiry-flow';
import { useInquiryCatalog } from '@/hooks/use-inquiry-catalog';
import type {
    InquiryDraftInput,
    InquiryDraftValues,
} from '@/lib/inquiry-schema';

/**
 * Everything the attachment field has to say, as plain sentences.
 *
 * Zod reports a problem with one file against that file and a problem with the
 * list as a whole against the list, so the shape coming back is either one error
 * object or an array of them and sometimes both at once. Reading both here keeps
 * the requirements step from having to know which rule produced what.
 */
const attachmentMessages = (error: unknown): string[] => {
    const onTheList =
        typeof error === 'object' &&
        error !== null &&
        'message' in error &&
        typeof (error as { message?: unknown }).message === 'string'
            ? [(error as { message: string }).message]
            : [];

    const onAFile = Array.isArray(error)
        ? error.flatMap((entry) => attachmentMessages(entry))
        : [];

    return [...onTheList, ...onAFile];
};

/**
 * Whatever else the team needs about one project. Where and when is the
 * inquiry's, asked once on Review for every project (InquirySiteDetails).
 *
 * The controls are laid out in columns of two rather than stacked, and the block
 * runs the width of the page: capped at a reading measure the narrowest column was
 * too short to read a label in.
 *
 * What is always asked comes first: the questions the project's service has
 * to have answered, in its order. Under them, always on show, is what may be
 * left out: any question the service marks optional, the files and the notes.
 */
const InquiryProjectDetails = ({
    projectNumber,
    allowAttachments = true,
}: {
    /**
     * Whether files can be attached: by a client, or by staff who may create
     * inquiries (`inquiries.create`, InquiryFileUploads).
     */
    allowAttachments?: boolean;
    /**
     * Which project these answers are for, 1-based. Only in the control ids, so a
     * label cannot end up pointing at another project's field.
     */
    projectNumber: number;
}) => {
    const { serviceTypes } = useInquiryCatalog();
    const {
        register,
        control,
        setValue,
        clearErrors,
        formState: { errors },
    } = useFormContext<InquiryDraftInput, unknown, InquiryDraftValues>();

    const serviceId = useWatch({ control, name: 'serviceId' });
    const applicationId = useWatch({ control, name: 'applicationId' });
    const answers = useWatch({ control, name: 'answers' });
    // The project questions are the application's, where the service asks one.
    const service = findProjectService(serviceTypes, serviceId, applicationId);
    const questions = projectFields(service);
    const requiredQuestions = questions.filter(({ required }) => required);
    const optionalQuestions = questions.filter(({ required }) => !required);
    // A table's size is asked the way its shape asks it: a diameter, or width x length.
    const sizeKind = sizeKindFor(service, answers ?? {});

    /**
     * A new table shape that asks the size another way leaves the size
     * unanswered: "120 x 80 cm" is no round table's diameter.
     */
    const answerShape = (next: string) => {
        if (
            sizeKindFor(service, { ...answers, [TABLE_SHAPE_FIELD]: next }) !==
            sizeKind
        ) {
            setValue(`answers.${SIZE_FIELD}`, '', { shouldDirty: true });
            clearErrors(`answers.${SIZE_FIELD}`);
        }
    };

    /** A custom choice's description, kept beside its answer. */
    const customDescription = (field: ServiceField) => (
        <Controller
            control={control}
            name={`answers.${customAnswerKey(field.slug)}`}
            defaultValue=""
            render={({ field: described }) => (
                <CustomChoiceDescription
                    id={id(`${field.slug.replaceAll('_', '-')}-custom`)}
                    choice={pickedChoice(field, answers?.[field.slug])!}
                    value={described.value ?? ''}
                    onChange={described.onChange}
                    onBlur={described.onBlur}
                    error={fieldMessage(
                        errors.answers?.[customAnswerKey(field.slug)],
                    )}
                />
            )}
        />
    );

    /**
     * One of the service's project questions, answered once for the project:
     * picture cards across the whole width for a question with pictures, its
     * dropdown or entry otherwise. A custom choice opens a box to describe it.
     */
    const question = (field: ServiceField) => (
        <Controller
            key={field.slug}
            control={control}
            name={`answers.${field.slug}`}
            // Unanswered is `''`, as every answer starts, never undefined.
            defaultValue=""
            render={({ field: answer }) => {
                const onChange = (next: string) => {
                    answer.onChange(next);

                    if (field.slug === TABLE_SHAPE_FIELD) {
                        answerShape(next);
                    }
                };

                if (field.answerType === 'choice' && field.pictures === true) {
                    return (
                        <div className="md:col-span-2">
                            <Controller
                                control={control}
                                name={`answers.${customAnswerKey(field.slug)}`}
                                defaultValue=""
                                render={({ field: described }) => (
                                    <InquiryPictureChoice
                                        id={id(field.slug.replaceAll('_', '-'))}
                                        field={field}
                                        value={answer.value ?? ''}
                                        onChange={onChange}
                                        onBlur={answer.onBlur}
                                        fieldRef={answer.ref}
                                        error={fieldMessage(
                                            errors.answers?.[field.slug],
                                        )}
                                        customValue={described.value ?? ''}
                                        onCustomChange={described.onChange}
                                        onCustomBlur={described.onBlur}
                                        customError={fieldMessage(
                                            errors.answers?.[
                                                customAnswerKey(field.slug)
                                            ],
                                        )}
                                    />
                                )}
                            />
                        </div>
                    );
                }

                const asksSize = field.slug === SIZE_FIELD;

                return (
                    <div>
                        <InquiryDetailField
                            // Remounted when the shape asks the size another way.
                            key={asksSize ? (sizeKind ?? 'free') : undefined}
                            id={id(field.slug.replaceAll('_', '-'))}
                            field={field}
                            value={answer.value ?? ''}
                            onChange={onChange}
                            onBlur={answer.onBlur}
                            fieldRef={answer.ref}
                            error={fieldMessage(errors.answers?.[field.slug])}
                            sizeKind={asksSize ? sizeKind : null}
                        />
                        {pickedChoice(field, answer.value)?.isCustom === true
                            ? customDescription(field)
                            : null}
                    </div>
                );
            }}
        />
    );

    /*
     * Scoped to the project rather than the flat `inquiry-*` ids the details step
     * used, because there is now a field of the same name per project on the page
     * behind this one: `id` has to be unique in the document, and `htmlFor` is how
     * a screen reader is told which label is this control's.
     */
    const id = (field: string) => `requirements-${field}-${projectNumber}`;

    /*
     * Subscribed with `useWatch` rather than read with `watch`: `watch` redraws
     * the component that owns the form, not this one, so the counter below sat
     * at zero while the reader typed.
     */
    const notes = useWatch({ control, name: 'notes' });

    const attachmentErrors = attachmentMessages(errors.attachments);

    return (
        <div>
            <div className="grid gap-5 md:grid-cols-2">
                {requiredQuestions.map(question)}
            </div>

            {/*
             * The optional answers sit under the required ones, always on show:
             * there are few of them, so folding them away only hid them.
             */}
            <div className="mt-6">
                <div id={id('more-details')}>
                    {optionalQuestions.length > 0 ? (
                        <div className="mb-5 grid gap-5 md:grid-cols-2">
                            {optionalQuestions.map(question)}
                        </div>
                    ) : null}

                    <p className="max-w-2xl text-sm text-secondary-foreground">
                        {allowAttachments
                            ? 'Plans, sketches or site photos help us quote accurately.'
                            : 'Files are attached by the client, or by staff who create inquiries.'}
                    </p>

                    <div className={allowAttachments ? 'mt-3' : 'hidden'}>
                        <Controller
                            control={control}
                            name="attachments"
                            render={({ field }) => (
                                <FileUpload
                                    files={field.value}
                                    onFilesChange={(next) =>
                                        /*
                                         * The list is rewritten on every progress
                                         * tick, so validation is asked for only once
                                         * nothing is in flight. Re-running the check
                                         * ten times a second over the whole field is
                                         * what would make the progress bar stutter.
                                         */
                                        setValue('attachments', next, {
                                            shouldValidate: next.every(
                                                (attachment) =>
                                                    attachment.status ===
                                                    'done',
                                            ),
                                        })
                                    }
                                />
                            )}
                        />

                        {/*
                         * Whatever the schema objected to, rather than only the
                         * first thing: a list of four files can be wrong in more than
                         * one way at once, and the reader has to be able to fix all
                         * of it in one pass.
                         */}
                        <div aria-live="polite">
                            {attachmentErrors.map((message, index) => (
                                <InputError
                                    key={`${index}-${message}`}
                                    message={message}
                                    role="alert"
                                    className="mt-2"
                                />
                            ))}
                        </div>
                    </div>

                    <FormField
                        id={id('notes')}
                        label="Anything else we should know?"
                        error={errors.notes?.message}
                        className="mt-5"
                    >
                        {(accessibility) => (
                            <div>
                                <Textarea
                                    id={id('notes')}
                                    {...register('notes')}
                                    maxLength={NOTES_MAX}
                                    placeholder="Anything else we should know about the site, the access, or the look you are after."
                                    aria-describedby={accessibility.describedBy}
                                    aria-invalid={accessibility.invalid}
                                />
                                {/*
                                 * The count is the limit made visible, so there is
                                 * no reason to also error on a limit the field
                                 * already refuses to pass. Reading the value rather
                                 * than a copy of it in local state is what keeps the
                                 * count true on autofill too, which writes into the
                                 * field without going through this component.
                                 */}
                                <p className="mt-2 text-right text-xs text-secondary-foreground">
                                    <span className="sr-only">
                                        {notes.length} of {NOTES_MAX} characters
                                        used
                                    </span>
                                    <span aria-hidden>
                                        {notes.length} / {NOTES_MAX}
                                    </span>
                                </p>
                            </div>
                        )}
                    </FormField>
                </div>
            </div>
        </div>
    );
};

export default InquiryProjectDetails;
