import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { InquiryFileRow } from '@/components/inquiry-file-row';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import type { InquiryProjectDetails, InquirySite } from '@/types/quote';
import {
    CountBadge,
    DetailsCard,
    NotProvided,
    SectionLabel,
    SummaryRow,
} from './shared';

/**
 * An inquiry's projects as the page draws them: the site they share, once,
 * then a card per project. The server sends them already resolved (stones
 * with their names and pictures, the service with its name), so the page
 * looks nothing up.
 */

/** Null when no stone was asked a piece count, which only the slab services ask. */
const countPieces = (
    selections: Array<{ quantity: number | null }>,
): number | null =>
    selections.some(({ quantity }) => quantity !== null)
        ? selections.reduce(
              (total, selection) => total + (selection.quantity ?? 0),
              0,
          )
        : null;

/** "8 pieces of 3 stones", "3 stones", or null with no stones. */
const stonesLine = (
    stones: Array<{ id: string; quantity: number | null }>,
): string | null => {
    const pieces = countPieces(stones);
    const types = new Set(stones.map((stone) => stone.id)).size;

    if (types === 0) {
        return null;
    }

    return `${pieces === null ? '' : `${pieces} ${pieces === 1 ? 'piece' : 'pieces'} of `}${types} ${types === 1 ? 'stone' : 'stones'}`;
};

const neededByFormatter = new Intl.DateTimeFormat(undefined, {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
});

/**
 * A needed-by read back as a day. A bare `YYYY-MM-DD` is read as UTC midnight
 * and so can land on the day before the one that was picked; the `T00:00`
 * pins the reading to the reader's own timezone.
 */
const formatNeededBy = (neededBy: string | null): string | undefined =>
    neededBy === null || neededBy === ''
        ? undefined
        : neededByFormatter.format(new Date(`${neededBy}T00:00`));

/**
 * One line over the cards, only when there are several: how many projects,
 * and how much stone across them ("3 projects · 8 pieces of 3 stones").
 */
export const ProjectsSummary = ({
    projects,
}: {
    projects: InquiryProjectDetails[];
}) => {
    if (projects.length < 2) {
        return null;
    }

    const stones = stonesLine(projects.flatMap((project) => project.stones));

    return (
        <p
            className="text-sm text-secondary-foreground"
            data-testid="projects-summary"
        >
            {[`${projects.length} projects`, stones]
                .filter(Boolean)
                .join(' · ')}
        </p>
    );
};

/**
 * Where and when, once: every project is got the same way, at the same
 * address, by the same date.
 */
export const SiteCard = ({ site }: { site: InquirySite }) => (
    <DetailsCard
        titleId="inquiry-site-title"
        title="Where and when"
        testId="inquiry-site"
    >
        <dl className="border-t border-sidebar-border p-4 sm:p-5">
            {site.propertyType === null ? null : (
                <SummaryRow label="Project type" value={site.propertyType} />
            )}
            <SummaryRow label="How you'll get it" value={site.fulfillment} />
            <SummaryRow
                label="Target deadline"
                value={formatNeededBy(site.neededBy)}
            />
        </dl>
    </DetailsCard>
);

/**
 * One project, whole: what it is made of, what it is for, its notes and
 * files. Within it the order is the one the reader entered it in. Numbered
 * only when there are several: "Project 1 of 1" says the reader is partway
 * through a set when there is none.
 *
 * Open to start with, and folded on its own: one card folding another would
 * lose the reader's place.
 */
export const ProjectCard = ({
    project,
    index,
    ofMany,
}: {
    project: InquiryProjectDetails;
    index: number;
    /** How many projects the inquiry holds, which decides the numbering. */
    ofMany: number;
}) => {
    const [open, setOpen] = useState(true);
    const stoneTypes = new Set(project.stones.map((stone) => stone.id)).size;
    const files = project.attachments;
    const nameId = `inquiry-${project.id}-name`;
    const footer = [
        [project.service, project.application].filter(Boolean).join(' · ') ||
            null,
        stonesLine(project.stones),
    ]
        .filter(Boolean)
        .join(' · ');

    return (
        <section
            aria-labelledby={nameId}
            className="overflow-hidden rounded-md border border-sidebar-border bg-background"
            data-testid="inquiry-project"
        >
            <Collapsible open={open} onOpenChange={setOpen}>
                <h2 className="flex items-center gap-3 px-4 py-3 sm:px-5">
                    <span className="min-w-0 flex-1">
                        {ofMany > 1 ? (
                            <span className="block text-[0.65rem] font-bold tracking-[0.2em] text-secondary-foreground uppercase">
                                Project {index + 1}
                            </span>
                        ) : null}
                        <span
                            id={nameId}
                            className={`block text-sm font-bold break-words ${ofMany > 1 ? 'mt-1' : ''}`}
                        >
                            {project.name}
                        </span>
                    </span>
                    {stoneTypes > 0 ? <CountBadge count={stoneTypes} /> : null}
                    <CollapsibleTrigger
                        aria-label={`${open ? 'Collapse' : 'Expand'} ${project.name}`}
                        className="flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-md text-secondary-foreground transition-colors hover:bg-secondary focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    >
                        <ChevronDown
                            className={`size-4 transition-transform ${open ? 'rotate-180' : ''}`}
                            aria-hidden
                        />
                    </CollapsibleTrigger>
                </h2>

                <CollapsibleContent>
                    <div className="space-y-7 border-t border-sidebar-border p-4 sm:p-5">
                        {project.requiresStones ? (
                            <section>
                                <SectionLabel count={stoneTypes}>
                                    Stones
                                </SectionLabel>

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
                                                    {stone.quantity ===
                                                    null ? null : (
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
                                                        {detail.label}:{' '}
                                                        {detail.value}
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
                            <SectionLabel>Notes</SectionLabel>
                            {/* Kept verbatim: the client wrote line breaks on purpose. */}
                            <p className="mt-2 text-sm break-words whitespace-pre-wrap">
                                {project.notes ? (
                                    project.notes
                                ) : (
                                    <NotProvided />
                                )}
                            </p>
                        </section>

                        <section>
                            <SectionLabel count={files.length}>
                                Attachments
                            </SectionLabel>
                            {files.length > 0 ? (
                                <ul className="mt-3 divide-y divide-dashed divide-sidebar-border">
                                    {files.map((file) => (
                                        <InquiryFileRow
                                            key={file.id}
                                            file={file}
                                            className="py-3 first:pt-0 last:pb-0"
                                        />
                                    ))}
                                </ul>
                            ) : (
                                <p className="mt-2 text-sm text-secondary-foreground">
                                    No files were attached to this project.
                                </p>
                            )}
                        </section>
                    </div>

                    {footer === '' ? null : (
                        <div className="border-t border-sidebar-border bg-secondary px-4 py-3 text-sm text-secondary-foreground">
                            {footer}
                        </div>
                    )}
                </CollapsibleContent>
            </Collapsible>
        </section>
    );
};
