import { Head, Link } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import {
    PageIntro,
    SectionTitle,
    WidePhoto,
    body,
    frame,
    label,
    outlineButton,
    solidButton,
} from '@/components/public/company-ui';
import {
    CONTACT,
    brandLogoBoost,
    brandUrl,
    mailTo,
} from '@/components/public/public-links';
import {
    REGRAY_STONE_INSTALLED,
    REGRAY_STONE_STATEMENTS,
    REGRAY_STONE_STORY,
} from '@/components/public/regray-stone-story';
import PublicLayout from '@/layouts/public-layout';
import { brands as brandsPage, contact } from '@/routes/company';
import type { LandingBrand } from '@/types/home';

type Facts = { brands: number; stones: number; showcases: number };

/**
 * The Regray Group's brands as a strip the width of the page, as Sir Mark
 * asked after regraystone.com's gallery: each brand's photo, landscape, its
 * logo over it, gliding sideways in an endless loop (the `marquee` utility),
 * still while a pointer rests on it or a card has the keyboard's focus. The
 * cards are there twice for the loop; the repeat is left to the eye, out of
 * screen readers and the tab order. For a reader who asks for less motion it
 * stands still, one set, and scrolls by hand.
 */
const BrandCarousel = ({ brands }: { brands: LandingBrand[] }) => {
    const cards = (repeat: boolean) =>
        brands.map((brand) => (
            <li
                key={`${repeat ? 'again-' : ''}${brand.slug}`}
                aria-hidden={repeat || undefined}
                className={`w-[86vw] shrink-0 pr-4 min-[700px]:pr-7 sm:w-[clamp(24rem,50vw,46rem)] ${
                    repeat ? 'motion-reduce:hidden' : ''
                }`}
            >
                <Link
                    href={brandUrl(brand.slug)}
                    tabIndex={repeat ? -1 : undefined}
                    className="group relative flex aspect-3/2 items-center justify-center overflow-hidden rounded-md bg-night"
                >
                    {brand.thumbnail ? (
                        <img
                            src={brand.thumbnail}
                            alt=""
                            loading="lazy"
                            className="absolute inset-0 size-full object-cover opacity-70 transition-[opacity,transform] duration-700 group-hover:scale-[1.03] group-hover:opacity-90 motion-reduce:transition-none"
                        />
                    ) : null}
                    <img
                        src={brand.logo}
                        alt={repeat ? '' : brand.name}
                        className="relative h-[calc(clamp(2rem,4vw,3.5rem)*var(--logo-boost))] max-w-[70%] object-contain"
                        style={brandLogoBoost(brand.slug)}
                    />
                </Link>
            </li>
        ));

    return (
        <div
            className="overflow-hidden motion-reduce:overflow-x-auto motion-reduce:px-4 motion-reduce:sm:px-8"
            data-testid="about-brand-carousel"
        >
            <ul
                aria-label="Brands of the Regray Group"
                className="flex w-max marquee focus-within:[animation-play-state:paused] hover:[animation-play-state:paused]"
                // About 10 seconds a brand, so the strip moves at an easy pace.
                style={
                    {
                        '--marquee-duration': `${brands.length * 10}s`,
                    } as CSSProperties
                }
            >
                {cards(false)}
                {cards(true)}
            </ul>
        </div>
    );
};

/**
 * About Regray: its story (as regraystone.com tells it), the group of brands,
 * its mission and vision, a few figures (1,000+ spaces installed, from the
 * company; the rest counted from the catalog), and how to partner or work
 * with Regray.
 */
export default function CompanyAbout({
    brands,
    facts,
}: {
    brands: LandingBrand[];
    facts: Facts;
}) {
    const figures = [
        { value: REGRAY_STONE_INSTALLED, label: 'Spaces installed' },
        { value: String(facts.brands), label: 'Brands in the group' },
        { value: String(facts.stones), label: 'Stones in the collection' },
        { value: String(facts.showcases), label: 'Featured showcases' },
    ];

    return (
        <PublicLayout>
            <Head title="About Regray" />

            <PageIntro eyebrow="Discover" title="About Regray">
                <p>
                    Regray brings natural stone, kitchens and interiors together
                    in one place, with one showroom and one team to help you
                    from the first idea to the finished room.
                </p>
            </PageIntro>

            <WidePhoto
                src="/images/regray-slabs.jpg"
                alt="A wall of book-matched quartzite slabs in a restaurant Regray finished"
            />

            <section
                id="story"
                aria-labelledby="about-story"
                className="mx-auto grid max-w-6xl scroll-mt-24 grid-cols-1 gap-x-16 gap-y-8 px-5 py-[clamp(3.5rem,7vw,6rem)] md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]"
            >
                <h2
                    id="about-story"
                    className="font-display text-[clamp(1.625rem,2.2vw,2.125rem)] font-light"
                >
                    Our story
                </h2>
                <div className={`flex flex-col gap-5 ${body}`}>
                    {REGRAY_STONE_STORY.map((paragraph) => (
                        <p key={paragraph}>{paragraph}</p>
                    ))}
                    <p>
                        Today Regray brings that same care to trusted European
                        brands of kitchens, wardrobes, doors and sintered stone.
                        Our team looks after each client from the first visit to
                        the final installation.
                    </p>
                </div>
            </section>

            <section
                aria-label="Regray in figures"
                className={`pb-[clamp(5rem,9vw,8rem)] ${frame}`}
            >
                <dl className="mx-auto grid max-w-5xl grid-cols-2 gap-8 lg:grid-cols-4">
                    {figures.map((figure) => (
                        <div
                            key={figure.label}
                            className="flex flex-col items-center gap-2 border-t border-foreground pt-5 text-center"
                        >
                            <dd className="order-first font-display text-[clamp(2rem,3vw,2.75rem)] font-light tabular-nums">
                                {figure.value}
                            </dd>
                            <dt className={`${label} text-muted-foreground`}>
                                {figure.label}
                            </dt>
                        </div>
                    ))}
                </dl>
            </section>

            <section
                id="group"
                aria-labelledby="about-group"
                className="scroll-mt-24 pb-[clamp(5rem,9vw,8rem)]"
            >
                <div className={frame}>
                    <SectionTitle id="about-group" title="The Regray Group">
                        Each brand keeps its own craft. Together they share one
                        showroom and one team.
                    </SectionTitle>
                </div>
                <BrandCarousel brands={brands} />
                <div className={`mt-10 flex justify-center ${frame}`}>
                    <Link href={brandsPage.url()} className={outlineButton}>
                        All brands
                    </Link>
                </div>
            </section>

            <section
                id="vision"
                aria-labelledby="about-vision"
                className="scroll-mt-24 bg-black px-5 py-[clamp(4.5rem,9vw,8rem)] text-white"
            >
                <h2 id="about-vision" className="sr-only">
                    Mission & vision
                </h2>
                <div className="mx-auto grid max-w-6xl grid-cols-1 gap-14 md:grid-cols-2">
                    {REGRAY_STONE_STATEMENTS.map((statement) => (
                        <div
                            key={statement.title}
                            className="flex flex-col gap-5 border-t border-white/40 pt-6"
                        >
                            <p className={`${label} text-white/75`}>
                                {statement.title}
                            </p>
                            <p className="font-display text-[clamp(1.375rem,2vw,1.875rem)] leading-snug font-light text-pretty">
                                {statement.text}
                            </p>
                        </div>
                    ))}
                </div>
            </section>

            <div className="mx-auto grid max-w-6xl grid-cols-1 gap-x-16 gap-y-14 px-5 py-[clamp(4.5rem,9vw,8rem)] md:grid-cols-2">
                <section
                    id="partnerships"
                    aria-labelledby="about-partnerships"
                    className="flex scroll-mt-24 flex-col items-start gap-5"
                >
                    <h2
                        id="about-partnerships"
                        className="font-display text-[clamp(1.5rem,2vw,1.875rem)] font-light"
                    >
                        Partnerships
                    </h2>
                    <p className={body}>
                        Architects, interior designers, contractors and
                        suppliers: we would be glad to work with you, from
                        specifying a stone to supplying a whole project.
                    </p>
                    <Link
                        href={`${contact.url()}#trade`}
                        className={solidButton}
                    >
                        Partner with us
                    </Link>
                </section>
                <section
                    id="careers"
                    aria-labelledby="about-careers"
                    className="flex scroll-mt-24 flex-col items-start gap-5"
                >
                    <h2
                        id="about-careers"
                        className="font-display text-[clamp(1.5rem,2vw,1.875rem)] font-light"
                    >
                        Careers
                    </h2>
                    <p className={body}>
                        Interested in joining the Regray team? Email us at{' '}
                        <a
                            href={mailTo('Careers at Regray')}
                            className="underline underline-offset-4"
                        >
                            {CONTACT.email}
                        </a>{' '}
                        and tell us about yourself.
                    </p>
                    <a
                        href={mailTo('Careers at Regray')}
                        className={outlineButton}
                    >
                        Email the team
                    </a>
                </section>
            </div>
        </PublicLayout>
    );
}
