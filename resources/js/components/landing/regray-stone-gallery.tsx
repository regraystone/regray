import { useState } from 'react';
import type { CSSProperties } from 'react';
import ImageLightbox from '@/components/image-lightbox';
import type { LightboxImage } from '@/components/image-lightbox';

type Work = {
    /** Its file in public/images/regray-stone/. */
    file: string;
    /** What kind of work it is, on its label. */
    kind:
        | 'Feature wall'
        | 'Kitchen'
        | 'Table'
        | 'Bathroom'
        | 'Commercial'
        | 'Exterior';
    alt: string;
    /** Its size in px, so each photo keeps its own shape in the row. */
    width: number;
    height: number;
};

/**
 * Regray Stone's own work, from Sir Mark: walls, kitchens, tables, bathrooms,
 * reception counters and façades it has made and installed. Scaled to 900 px
 * tall with their metadata stripped; the originals are kept outside the
 * repository.
 */
const WORKS: Work[] = [
    {
        file: 'feature-wall-bedroom.jpg',
        kind: 'Feature wall',
        alt: 'A bedroom wall of rough-cut stone blocks behind the bed',
        width: 1350,
        height: 900,
    },
    {
        file: 'feature-wall-column.jpg',
        kind: 'Feature wall',
        alt: 'A tall stone column with a sculpture in a double-height hall',
        width: 723,
        height: 900,
    },
    {
        file: 'feature-wall-backlit-detail.jpg',
        kind: 'Feature wall',
        alt: 'A close view of a backlit stone wall glowing amber',
        width: 684,
        height: 900,
    },
    {
        file: 'table-travertine-detail.jpg',
        kind: 'Table',
        alt: 'The rounded edge of a travertine dining table',
        width: 720,
        height: 900,
    },
    {
        file: 'table-travertine-dining.jpg',
        kind: 'Table',
        alt: 'A travertine dining table on a solid stone base',
        width: 720,
        height: 900,
    },
    {
        file: 'feature-wall-living-room.jpg',
        kind: 'Feature wall',
        alt: 'A backlit bookmatched stone wall behind a living room',
        width: 675,
        height: 900,
    },
    {
        file: 'table-backlit-dining.jpg',
        kind: 'Table',
        alt: 'A round backlit onyx dining table with eight chairs',
        width: 1200,
        height: 900,
    },
    {
        file: 'kitchen-island-green.jpg',
        kind: 'Kitchen',
        alt: 'A kitchen island of green marble with a backlit onyx side',
        width: 675,
        height: 900,
    },
    {
        file: 'kitchen-island-green-detail.jpg',
        kind: 'Kitchen',
        alt: 'The corner of a green marble island with a backlit onyx panel',
        width: 675,
        height: 900,
    },
    {
        file: 'feature-wall-stair-column.jpg',
        kind: 'Feature wall',
        alt: 'A backlit stone column rising beside a staircase',
        width: 600,
        height: 900,
    },
    {
        file: 'feature-wall-double-height.jpg',
        kind: 'Feature wall',
        alt: 'A double-height backlit stone wall in an entrance hall',
        width: 710,
        height: 900,
    },
    {
        file: 'feature-wall-fireplace.jpg',
        kind: 'Feature wall',
        alt: 'A backlit stone wall above a carved marble fireplace',
        width: 643,
        height: 900,
    },
    {
        file: 'feature-wall-backlit-lounge.jpg',
        kind: 'Feature wall',
        alt: 'A backlit stone wall framed in brass beside a lounge chair',
        width: 588,
        height: 900,
    },
    {
        file: 'feature-wall-backlit-sofa.jpg',
        kind: 'Feature wall',
        alt: 'A backlit stone wall between tall curtains behind a sofa',
        width: 599,
        height: 900,
    },
    {
        file: 'feature-wall-backlit-curtains.jpg',
        kind: 'Feature wall',
        alt: 'A tall backlit stone panel between curtains',
        width: 599,
        height: 900,
    },
    {
        file: 'feature-wall-backlit-atrium.jpg',
        kind: 'Feature wall',
        alt: 'A backlit stone wall rising two floors in an atrium',
        width: 675,
        height: 900,
    },
    {
        file: 'kitchen-island-granite.jpg',
        kind: 'Kitchen',
        alt: 'A kitchen island and backsplash in patterned granite',
        width: 675,
        height: 900,
    },
    {
        file: 'commercial-reception-counter.jpg',
        kind: 'Commercial',
        alt: 'A curved marble reception counter lit from below',
        width: 675,
        height: 900,
    },
    {
        file: 'bathroom-vanity-quartzite.jpg',
        kind: 'Bathroom',
        alt: 'A quartzite vanity with an integrated basin',
        width: 675,
        height: 900,
    },
    {
        file: 'bathroom-vanity-dark.jpg',
        kind: 'Bathroom',
        alt: 'A dark stone vanity in a powder room',
        width: 675,
        height: 900,
    },
    {
        file: 'kitchen-island-onyx.jpg',
        kind: 'Kitchen',
        alt: 'A kitchen island with a banded onyx front',
        width: 675,
        height: 900,
    },
    {
        file: 'kitchen-backlit.jpg',
        kind: 'Kitchen',
        alt: 'A kitchen with a backlit stone island and backsplash',
        width: 675,
        height: 900,
    },
    {
        file: 'feature-wall-textured.jpg',
        kind: 'Feature wall',
        alt: 'A textured stone wall washed with light',
        width: 675,
        height: 900,
    },
    {
        file: 'bathroom-backlit-vanity.jpg',
        kind: 'Bathroom',
        alt: 'A bathroom with a backlit onyx vanity and marble walls',
        width: 599,
        height: 900,
    },
    {
        file: 'feature-wall-backlit-panel.jpg',
        kind: 'Feature wall',
        alt: 'A single backlit stone panel in a quiet room',
        width: 599,
        height: 900,
    },
    {
        file: 'feature-wall-backlit-bedroom.jpg',
        kind: 'Feature wall',
        alt: 'A backlit stone wall in a bedroom, floor to ceiling',
        width: 724,
        height: 900,
    },
    {
        file: 'feature-wall-green.jpg',
        kind: 'Feature wall',
        alt: 'A green veined stone wall with pendant lights',
        width: 720,
        height: 900,
    },
    {
        file: 'bathroom-backlit-onyx.jpg',
        kind: 'Bathroom',
        alt: 'A backlit onyx slab with a live edge in a washroom',
        width: 675,
        height: 900,
    },
    {
        file: 'bathroom-backlit-onyx-wall.jpg',
        kind: 'Bathroom',
        alt: 'A backlit onyx wall with a stone basin',
        width: 675,
        height: 900,
    },
    {
        file: 'feature-wall-backlit-niche.jpg',
        kind: 'Feature wall',
        alt: 'A backlit stone niche with shelves',
        width: 675,
        height: 900,
    },
    {
        file: 'feature-wall-backlit-shelves.jpg',
        kind: 'Feature wall',
        alt: 'A backlit stone panel with floating shelves',
        width: 675,
        height: 900,
    },
    {
        file: 'bathroom-vanity-backlit.jpg',
        kind: 'Bathroom',
        alt: 'A floating backlit stone vanity',
        width: 675,
        height: 900,
    },
    {
        file: 'bathroom-carved-sink.jpg',
        kind: 'Bathroom',
        alt: 'A sink carved from one block of stone',
        width: 675,
        height: 900,
    },
    {
        file: 'bathroom-pedestal-sink.jpg',
        kind: 'Bathroom',
        alt: 'A stone pedestal sink and counter',
        width: 750,
        height: 671,
    },
    {
        file: 'table-coffee.jpg',
        kind: 'Table',
        alt: 'A white stone coffee table in a living room',
        width: 675,
        height: 900,
    },
    {
        file: 'table-side.jpg',
        kind: 'Table',
        alt: 'Round stone side tables on brass bases',
        width: 500,
        height: 472,
    },
    {
        file: 'kitchen-backlit-counter.jpg',
        kind: 'Kitchen',
        alt: 'A backlit stone counter in a kitchen',
        width: 675,
        height: 900,
    },
    {
        file: 'commercial-backlit-reception.jpg',
        kind: 'Commercial',
        alt: 'A backlit onyx reception desk in a clinic',
        width: 750,
        height: 562,
    },
    {
        file: 'commercial-spa-wall.jpg',
        kind: 'Commercial',
        alt: 'A banded stone wall above spa pools',
        width: 675,
        height: 900,
    },
    {
        file: 'kitchen-countertop-sink.jpg',
        kind: 'Kitchen',
        alt: 'A quartzite countertop around an undermount sink',
        width: 675,
        height: 900,
    },
    {
        file: 'table-square-dining.jpg',
        kind: 'Table',
        alt: 'A square stone dining table with a lazy Susan',
        width: 675,
        height: 900,
    },
    {
        file: 'feature-wall-backlit-double-height.jpg',
        kind: 'Feature wall',
        alt: 'A backlit stone wall between two tall windows',
        width: 720,
        height: 900,
    },
    {
        file: 'exterior-wall-night.jpg',
        kind: 'Exterior',
        alt: 'A house front clad in stone, lit at night',
        width: 600,
        height: 900,
    },
    {
        file: 'exterior-facade.jpg',
        kind: 'Exterior',
        alt: 'A modern house with a stone-clad façade',
        width: 1350,
        height: 900,
    },
    {
        file: 'bathroom-backlit-walls.jpg',
        kind: 'Bathroom',
        alt: 'A washroom lined in backlit stone',
        width: 675,
        height: 900,
    },
];

/** The two rows, every other photo each, so kinds mix in both. */
const ROWS: Work[][] = [
    WORKS.filter((_, index) => index % 2 === 0),
    WORKS.filter((_, index) => index % 2 === 1),
];

const src = (work: Work): string => `/images/regray-stone/${work.file}`;

/**
 * One row of the gallery: its photos, each at the row's height in its own
 * shape with its kind on a label, gliding sideways for ever (the `marquee`
 * utility; the second row the other way). The photos are there twice for the
 * loop; the repeat is left to the eye, out of screen readers and the tab
 * order. Still while a pointer rests on it or a photo has the keyboard's
 * focus; for a reader who asks for less motion it stands still, one set, and
 * scrolls by hand.
 */
const GalleryRow = ({
    works,
    reverse,
    onOpen,
}: {
    works: Work[];
    reverse: boolean;
    onOpen: (image: LightboxImage) => void;
}) => {
    const photos = (repeat: boolean) =>
        works.map((work) => (
            <li
                key={`${repeat ? 'again-' : ''}${work.file}`}
                aria-hidden={repeat || undefined}
                className={`shrink-0 pr-3 sm:pr-4 ${repeat ? 'motion-reduce:hidden' : ''}`}
            >
                <button
                    type="button"
                    tabIndex={repeat ? -1 : undefined}
                    onClick={() => onOpen({ src: src(work), alt: work.alt })}
                    aria-label={
                        repeat
                            ? undefined
                            : `${work.kind}: ${work.alt}. Show it large`
                    }
                    className="group relative block h-[clamp(20rem,38vw,32rem)] cursor-zoom-in overflow-hidden rounded-md bg-white/5 focus-visible:ring-[3px] focus-visible:ring-white/70 focus-visible:outline-none"
                    style={{ aspectRatio: `${work.width} / ${work.height}` }}
                >
                    <img
                        src={src(work)}
                        alt=""
                        loading="lazy"
                        decoding="async"
                        width={work.width}
                        height={work.height}
                        className="size-full object-cover transition-transform duration-1600 ease-[cubic-bezier(.2,.7,.2,1)] group-hover:scale-[1.03] motion-reduce:transition-none"
                    />
                    <span className="absolute bottom-2.5 left-2.5 rounded-sm bg-black/55 px-2 py-1 text-xs font-medium tracking-[0.04em] text-white backdrop-blur-sm">
                        {work.kind}
                    </span>
                </button>
            </li>
        ));

    return (
        <div className="overflow-hidden motion-reduce:overflow-x-auto motion-reduce:px-4 motion-reduce:sm:px-8">
            <ul
                className={`flex w-max marquee focus-within:[animation-play-state:paused] hover:[animation-play-state:paused] ${
                    reverse ? '[animation-direction:reverse]' : ''
                }`}
                // About 5 seconds a photo, so the rows drift at an easy pace.
                style={
                    {
                        '--marquee-duration': `${works.length * 5}s`,
                    } as CSSProperties
                }
            >
                {photos(false)}
                {photos(true)}
            </ul>
        </div>
    );
};

/**
 * 02c. Made with Regray Stone: Sir Mark found the landing page short of
 * Regray Stone's own work, so a client can see everything it makes. Two rows
 * of its photos on night, gliding in opposite directions as regraystone.com's
 * gallery does, each photo labelled with its kind and opening large on a tap.
 */
export function LandingRegrayStoneGallery() {
    const [open, setOpen] = useState<LightboxImage | null>(null);

    return (
        <section
            id="regray-stone-work"
            aria-labelledby="landing-regray-stone-work"
            className="flex scroll-mt-20 flex-col gap-[clamp(2.5rem,5vw,4rem)] bg-night py-[clamp(4.5rem,8vw,7.5rem)] text-white"
            data-testid="landing-regray-stone-work"
        >
            <div className="flex flex-col items-center gap-[clamp(1.25rem,2.5vw,2rem)] px-5 text-center">
                <h2
                    id="landing-regray-stone-work"
                    className="font-display text-[clamp(1.625rem,2.4vw,2.375rem)] font-light tracking-[0.1em] uppercase"
                >
                    Made with Regray Stone
                </h2>
                <p className="max-w-190 text-[clamp(1.125rem,1.3vw,1.25rem)] leading-[1.65] text-pretty text-white/80">
                    Feature walls, kitchens, tables, bathrooms, reception
                    counters and façades, supplied and installed by Regray. Tap
                    a photo to see it large.
                </p>
            </div>
            <div
                role="group"
                aria-label="Regray Stone's work"
                className="flex flex-col gap-3 sm:gap-4"
            >
                {ROWS.map((works, index) => (
                    <GalleryRow
                        key={index}
                        works={works}
                        reverse={index === 1}
                        onOpen={setOpen}
                    />
                ))}
            </div>
            <ImageLightbox image={open} onClose={() => setOpen(null)} />
        </section>
    );
}
