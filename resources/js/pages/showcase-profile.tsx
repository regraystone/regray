import { useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import ImageLightbox, { type LightboxImage } from '@/components/image-lightbox';
import ProductCard from '@/components/product-card';
import ProfileGallery from '@/components/profile-gallery';
import { Button } from '@/components/ui/button';
import { withBack } from '@/lib/back-target';
import { show as brandStoneShow } from '@/routes/brands/stones';
import { show as dashboardStoneShow } from '@/routes/dashboard/brands/stones';
import { index as homeIndex } from '@/routes/home';
import type { ShowcaseProfile as ShowcaseProfileData } from '@/types/home';

type ShowcaseProfileProps = {
    showcase: { data: ShowcaseProfileData };
};

const ShowcaseProfile = ({
    showcase: { data: showcase },
}: ShowcaseProfileProps) => {
    const [lightboxImage, setLightboxImage] = useState<LightboxImage | null>(
        null,
    );
    const page = usePage<{ auth: { user: unknown } }>();
    const isSignedIn = page.props.auth.user != null;
    // A stone's own page, under its brand: the dashboard's when signed in,
    // the public one for a guest. Its Back returns here.
    const stoneUrl = (brand: string, stone: string) =>
        withBack(
            (isSignedIn ? dashboardStoneShow : brandStoneShow).url({
                brand,
                stone,
            }),
            page.url,
        );

    const categories = showcase.categories
        .map((category) => category.name)
        .join(', ');

    return (
        <div className="w-full">
            <Head title={showcase.name} />
            {/*
             * The mobile order is the DOM order: return and a centred title,
             * the image, then the facts with Discover leading them. At lg one
             * grid splits it in two — the image spans both rows and sizes
             * them, so the left column stretches to it and the facts pinned
             * to the bottom of the second row flip back to details first,
             * leaving the same gap under the title as the reference.
             */}
            <section className="lg:grid lg:grid-cols-2 lg:gap-x-12">
                <div>
                    <Button asChild variant="ghost" className="h-9 px-0">
                        {/* Back to Home's Our Projects. */}
                        <Link href={`${homeIndex.url()}#projects`}>
                            <ArrowLeft aria-hidden />
                            Return
                        </Link>
                    </Button>
                    <h1 className="mt-4 text-center text-3xl leading-tight font-light tracking-tight uppercase md:text-left md:text-4xl lg:text-5xl">
                        {showcase.name}
                    </h1>
                </div>

                <img
                    src={showcase.thumbnail}
                    alt={showcase.name}
                    className="mt-6 aspect-[4/5] w-full rounded-md object-cover lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:mt-0 lg:aspect-[6/7]"
                />

                <div className="mt-8 flex flex-col md:max-w-2xl lg:col-start-1 lg:row-start-2 lg:mt-0 lg:self-end">
                    <dl className="order-2 mt-8 grid grid-cols-2 gap-x-6 gap-y-5 lg:order-1 lg:mt-0">
                        <div>
                            <dt className="text-xs font-bold text-secondary-foreground">
                                Categories
                            </dt>
                            <dd className="mt-1.5 text-sm text-foreground">
                                {categories}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-bold text-secondary-foreground">
                                Location
                            </dt>
                            <dd className="mt-1.5 text-sm text-foreground">
                                {showcase.location}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-bold text-secondary-foreground">
                                Materials
                            </dt>
                            <dd className="mt-1.5 text-sm text-foreground">
                                {showcase.stones
                                    .map((stone) => stone.name)
                                    .join(', ')}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-bold text-secondary-foreground">
                                Year
                            </dt>
                            <dd className="mt-1.5 text-sm text-foreground">
                                {showcase.completedYear}
                            </dd>
                        </div>
                    </dl>

                    <div className="order-1 lg:order-2 lg:mt-8">
                        <h2 className="text-xs font-bold tracking-[0.2em] text-secondary-foreground uppercase">
                            Discover
                        </h2>
                        <p className="mt-3 text-sm leading-relaxed text-foreground">
                            {showcase.overview}
                        </p>
                    </div>
                </div>
            </section>

            <section className="mt-8 lg:mt-16">
                <ProfileGallery
                    images={showcase.gallery}
                    name={showcase.name}
                    onOpenImage={setLightboxImage}
                />
            </section>

            {/*
             * Sir Mark: the stones the project was made with, as the stones
             * themselves, under its photos. Each opens its own page.
             */}
            {showcase.stones.length > 0 ? (
                <section
                    aria-labelledby="showcase-stones-used"
                    className="mt-12 border-t border-border pt-10 lg:mt-16"
                    data-testid="showcase-stones-used"
                >
                    <h2
                        id="showcase-stones-used"
                        className="text-xs font-bold tracking-[0.2em] text-secondary-foreground uppercase"
                    >
                        {showcase.stones.length === 1
                            ? 'Stone used'
                            : 'Stones used'}
                    </h2>
                    <p className="mt-3 text-sm leading-relaxed text-foreground">
                        {showcase.stones.length === 1
                            ? 'The stone this project was made with. Open it to see its sizes, finishes and photos.'
                            : 'The stones this project was made with. Open one to see its sizes, finishes and photos.'}
                    </p>
                    <ul className="mt-6 grid grid-cols-2 gap-3.5 md:grid-cols-3 md:gap-4 lg:grid-cols-4 lg:gap-5">
                        {showcase.stones.map((stone) => (
                            <li key={stone.slug}>
                                <ProductCard
                                    product={{
                                        slug: stone.slug,
                                        name: stone.name,
                                        thumbnail: stone.thumbnail,
                                        category: stone.type,
                                    }}
                                    saved={false}
                                    href={stoneUrl(
                                        stone.brand.slug,
                                        stone.slug,
                                    )}
                                />
                            </li>
                        ))}
                    </ul>
                </section>
            ) : null}

            <ImageLightbox
                image={lightboxImage}
                onClose={() => setLightboxImage(null)}
            />
        </div>
    );
};

export default ShowcaseProfile;
