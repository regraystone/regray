import { InquiryFileRow } from '@/components/inquiry-file-row';
import type { InquiryRequirementsRecord } from '@/data/inquiries';
import type { QuoteInquiryDetails, StoredInquiryFile } from '@/types/quote';
import { CountBadge, NotProvided, SectionLabel, SummaryRow } from './shared';

/**
 * The project the inquiry is, as the page draws it. One inquiry is one project.
 *
 * The server sends it already resolved — stones with their names and pictures,
 * the service with its name — so the page looks nothing up.
 */
export type ResolvedStone = {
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
};

export type ResolvedProject = {
    name: string;
    /** The client asked Regray to recommend a stone instead of choosing one. */
    stoneAdviceRequested: boolean;
    brands: Array<{ id: string; name: string }>;
    brandNoPreference: boolean;
    serviceType: string | null;
    service: string | null;
    /** What a service with an installation is for (Flooring…), null for none. */
    application: string | null;
    /** "Residential" or "Commercial"; null on an inquiry sent before it was asked. */
    propertyType: string | null;
    requiresStones: boolean;
    stones: ResolvedStone[];
    /** The project-scope answers, labelled and worded by the server; a picture choice with its picture. */
    answers: Array<{ label: string; value: string; image?: string | null }>;
    /** Application names, on inquiries sent while the client was asked for them. */
    requirements: Omit<InquiryRequirementsRecord, 'attachments'> & {
        attachments: StoredInquiryFile[];
    };
};

/** Null when the service asked no piece count, which only the slab services ask. */
const countPieces = (
    selections: Array<{ quantity: number | null }>,
): number | null =>
    selections.some(({ quantity }) => quantity !== null)
        ? selections.reduce(
              (total, selection) => total + (selection.quantity ?? 0),
              0,
          )
        : null;

const neededByFormatter = new Intl.DateTimeFormat(undefined, {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
});

/**
 * A needed-by read back as one moment, or as just a day.
 *
 * `neededBy` is a bare `YYYY-MM-DD`, which is read as UTC midnight and so can
 * land on the day before the one that was picked. The `T00:00` pins the reading
 * to the reader's own timezone.
 *
 */
const formatNeededBy = ({
    neededBy,
}: InquiryRequirementsRecord): string | undefined =>
    neededBy === undefined || neededBy === ''
        ? undefined
        : neededByFormatter.format(new Date(`${neededBy}T00:00`));

/**
 * The project, whole: services, stones and requirements in one section,
 * because that is the shape the reader built them in and the shape they answer
 * for. Its name is the heading. Always open: there is one project, and nothing
 * on the page competes with it for room.
 *
 * Within it the order is what the reader entered it in: what they want done,
 * what it is made of, what it is for, and then where and when. A project
 * that was named only by its services reads in that order too, which is the
 * whole of what it is.
 */
export const ProjectSection = ({ project }: { project: ResolvedProject }) => {
    const pieces = countPieces(project.stones);
    const stoneTypes = new Set(project.stones.map((stone) => stone.id)).size;
    const files = project.requirements.attachments;
    const neededBy = formatNeededBy(project.requirements);

    const footer = [
        [project.service, project.application].filter(Boolean).join(' · ') ||
            null,
        stoneTypes === 0
            ? null
            : `${pieces === null ? '' : `${pieces} ${pieces === 1 ? 'piece' : 'pieces'} of `}${stoneTypes} ${
                  stoneTypes === 1 ? 'stone' : 'stones'
              }`,
    ]
        .filter(Boolean)
        .join(' · ');

    return (
        <section
            aria-labelledby="inquiry-project-name"
            className="overflow-hidden rounded-md border border-sidebar-border bg-background"
            data-testid="inquiry-project"
        >
            <h2 className="flex items-center gap-3 px-4 py-3 sm:px-5">
                <span
                    id="inquiry-project-name"
                    className="block min-w-0 flex-1 text-sm font-bold break-words"
                >
                    {project.name}
                </span>
                {stoneTypes > 0 ? <CountBadge count={stoneTypes} /> : null}
            </h2>

            <div className="space-y-7 border-t border-sidebar-border p-4 sm:p-5">
                {project.requiresStones ? (
                    <section>
                        <SectionLabel count={stoneTypes}>Stones</SectionLabel>

                        {project.stones.length > 0 ? (
                            /*
                             * A stone is the answer to a picture, so the tiles go
                             * across rather than down. Fewer columns than the
                             * stepper's, twice over — the card is narrower than the
                             * stepper's sheet, and the longest name in the catalogue
                             * needs room beside its count rather than under it.
                             */
                            <div className="mt-3 grid grid-cols-2 gap-x-4 gap-y-5 sm:grid-cols-3">
                                {project.stones.map((stone, index) => (
                                    <div
                                        key={`${stone.id}-${index}`}
                                        className="min-w-0"
                                    >
                                        <img
                                            src={stone.thumbnail}
                                            alt=""
                                            loading="lazy"
                                            className="aspect-square w-full rounded-md object-cover"
                                        />
                                        {/*
                                         * The count sits opposite the name rather than
                                         * under it: how many of a stone is part of
                                         * which stone, so the two read as one line. It
                                         * holds its width so a long name truncates
                                         * instead of pushing the count off the tile.
                                         */}
                                        <div className="mt-2 flex items-baseline justify-between gap-x-2">
                                            <p className="truncate text-sm font-bold">
                                                {stone.name}
                                            </p>
                                            {stone.quantity === null ? null : (
                                                <p className="shrink-0 text-xs font-bold text-secondary-foreground">
                                                    {stone.quantity} pcs
                                                </p>
                                            )}
                                        </div>
                                        {/* Only what the service asks of a stone. */}
                                        {stone.details.map((detail) => (
                                            <p
                                                key={detail.label}
                                                className="mt-1 text-xs break-words text-secondary-foreground"
                                            >
                                                {detail.label}: {detail.value}
                                            </p>
                                        ))}
                                        {/*
                                         * Whether the size and thickness are one of
                                         * the stone's own slabs, or cut to order.
                                         */}
                                        {stone.isStandardSlab ===
                                        null ? null : (
                                            <p
                                                className="mt-1.5 inline-block rounded-sm border border-sidebar-border px-1.5 py-0.5 text-[11px] font-bold text-secondary-foreground"
                                                data-testid="slab-kind"
                                            >
                                                {stone.isStandardSlab
                                                    ? 'Standard slab'
                                                    : 'Custom size/thickness'}
                                            </p>
                                        )}
                                    </div>
                                ))}
                            </div>
                        ) : (
                            /*
                             * Said plainly rather than treated as a gap. A project with
                             * no stones is a booked visit rather than a mistake, and a
                             * reader looking at one needs to be told so rather than
                             * left to wonder what was left out.
                             */
                            <p
                                className="mt-2 text-sm text-secondary-foreground"
                                data-testid="project-no-stones"
                            >
                                {project.stoneAdviceRequested
                                    ? 'Stone to be recommended by Regray.'
                                    : 'No stones were chosen for this project.'}
                            </p>
                        )}
                    </section>
                ) : null}

                <section>
                    <SectionLabel>What you need</SectionLabel>

                    <dl>
                        <SummaryRow
                            label="Brands"
                            value={
                                project.brandNoPreference
                                    ? 'No preference'
                                    : project.brands
                                          .map(({ name }) => name)
                                          .join(', ') || undefined
                            }
                        />
                        <SummaryRow
                            label="Service type"
                            value={project.serviceType ?? undefined}
                        />
                        <SummaryRow
                            label="Service"
                            value={project.service ?? undefined}
                        />
                        {project.application === null ? null : (
                            <SummaryRow
                                label="Application"
                                value={project.application}
                            />
                        )}
                        {project.propertyType === null ? null : (
                            <SummaryRow
                                label="Project type"
                                value={project.propertyType}
                            />
                        )}
                    </dl>
                </section>

                {project.answers.length > 0 ? (
                    <section data-testid="project-answers">
                        <SectionLabel>Details</SectionLabel>

                        <dl>
                            {project.answers.map((answer) => (
                                <SummaryRow
                                    key={answer.label}
                                    label={answer.label}
                                    value={answer.value}
                                    image={answer.image}
                                />
                            ))}
                        </dl>
                    </section>
                ) : null}

                <section>
                    <SectionLabel>Requirements</SectionLabel>

                    <dl>
                        <SummaryRow
                            label="How you'll get it"
                            value={project.requirements.fulfillment}
                        />
                        <SummaryRow label="Target deadline" value={neededBy} />
                    </dl>

                    <div className="mt-5 border-t border-sidebar-border pt-4">
                        <h4 className="text-xs font-bold tracking-[0.2em] text-secondary-foreground uppercase">
                            Notes
                        </h4>
                        {/* Kept verbatim: the client wrote line breaks on purpose. */}
                        <p className="mt-2 text-sm break-words whitespace-pre-wrap">
                            {project.requirements.notes ? (
                                project.requirements.notes
                            ) : (
                                <NotProvided />
                            )}
                        </p>
                    </div>

                    <div className="mt-5 border-t border-sidebar-border pt-4">
                        <h4 className="text-xs font-bold tracking-[0.2em] text-secondary-foreground uppercase">
                            Attachments
                        </h4>
                        {files.length > 0 ? (
                            <>
                                <ul className="mt-3 divide-y divide-dashed divide-sidebar-border">
                                    {files.map((file) => (
                                        <InquiryFileRow
                                            key={file.id}
                                            file={file}
                                            className="py-3 first:pt-0 last:pb-0"
                                        />
                                    ))}
                                </ul>
                            </>
                        ) : (
                            <p className="mt-2 text-sm text-secondary-foreground">
                                No files were attached to this project.
                            </p>
                        )}
                    </div>
                </section>
            </div>

            <div className="border-t border-sidebar-border bg-secondary px-4 py-3 text-sm text-secondary-foreground">
                {footer}
            </div>
        </section>
    );
};

/** The server's nulls are the page's absent answers. */
const toRequirements = (
    requirements: QuoteInquiryDetails['project']['requirements'],
): ResolvedProject['requirements'] => ({
    deliveryMethod: requirements.deliveryMethod ?? undefined,
    fulfillment: requirements.fulfillment,
    neededBy: requirements.neededBy ?? undefined,
    notes: requirements.notes ?? undefined,
    attachments: requirements.attachments,
});

/** The project as the page draws it, from what the server sent. */
export const resolveProject = (
    project: QuoteInquiryDetails['project'],
): ResolvedProject => ({
    name: project.name,
    stoneAdviceRequested: project.stoneAdviceRequested,
    brands: project.brands,
    brandNoPreference: project.brandNoPreference,
    serviceType: project.serviceType,
    service: project.service,
    application: project.application ?? null,
    propertyType: project.propertyType ?? null,
    requiresStones: project.requiresStones,
    stones: project.stones,
    answers: project.answers,
    requirements: toRequirements(project.requirements),
});
