import type { BrandCollectionKind } from '@/lib/brand-collection';
import type { StoneCardData } from '@/types/stone';

export type ShowcaseProfileCategory = {
    slug: string;
    name: string;
};

export type ShowcaseProfileStone = {
    slug: string;
    name: string;
    thumbnail: string;
    type: { slug: string; name: string };
    /** Whose stone it is: its own page is under its brand. */
    brand: { slug: string; name: string };
};

export type ShowcaseProfileImage = {
    src: string;
    /** Its file's own name, for its alt text; null for a committed photo. */
    name: string | null;
};

export type ShowcaseProfile = {
    slug: string;
    name: string;
    completedYear: number;
    location: string;
    overview: string;
    thumbnail: string;
    categories: ShowcaseProfileCategory[];
    stones: ShowcaseProfileStone[];
    gallery: ShowcaseProfileImage[];
};

export type ShowcaseCardData = {
    slug: string;
    name: string;
    thumbnail: string;
};

export type BrandCardData = {
    slug: string;
    name: string;
    tagline: string | null;
    logo: string;
    thumbnail: string | null;
};

/** The brand a product belongs to, enough to build its URL and breadcrumb. */
export type ProductBrand = {
    slug: string;
    name: string;
    /** Only on a saved card of an archived brand's product, whose page is gone. */
    archived?: true;
};

/** One fact about a brand, such as "Made in" / "Treia, Italy". */
export type BrandFact = { label: string; value: string };

/** The social networks a brand can link to (SocialPlatform on the server). */
export type SocialPlatform =
    | 'facebook'
    | 'twitter'
    | 'x'
    | 'instagram'
    | 'tiktok';

/** One of a brand's social links, in the order its page shows them. */
export type BrandSocial = { platform: SocialPlatform; url: string };

export type BrandProfile = BrandCardData & {
    description: string | null;
    thumbnail: string | null;
    /** Whether it has a Company profile page (only Regray Stone, for now). */
    hasCompanyProfile: boolean;
    /** The brand's own website, set on the admin's Brands page; null when it has none. */
    websiteUrl: string | null;
    /** Set on the admin's Brands page, in the order they show. */
    facts: BrandFact[];
    /** What the brand makes, such as "Kitchens". */
    makes: string[];
    /** Its social links, one per network, each shown with that network's icon. */
    socials: BrandSocial[];
    showcases: ShowcaseCardData[];
};

export type FurnitureCardData = {
    slug: string;
    name: string;
    thumbnail: string | null;
    brand: ProductBrand;
    furnitureType: { slug: string; name: string };
};

export type FurnitureProfile = FurnitureCardData & {
    description: string | null;
    /** Its photos besides the thumbnail, in order. */
    gallery: { src: string; name: string }[];
};

/**
 * What a client may choose for a piece of furniture, from the Inquire page's
 * service for its type (FurnitureCustomizationService).
 */
export type FurnitureCustomization = {
    /** The stone types the piece can be made in. */
    stones: string[];
    /** Each question's answers: "Table shape": Rectangular, Round, Oval. */
    options: { label: string; values: string[] }[];
};

/** The piece before or after this one in its brand's catalog. */
export type FurnitureStep = { slug: string; name: string } | null;

export type FilterOption = {
    value: string;
    label: string;
};

export type FilterOptions = {
    types: FilterOption[];
    sizes?: FilterOption[];
    thicknesses?: FilterOption[];
    furnitureTypes?: FilterOption[];
};

export type BrandFilters = {
    collection: BrandCollectionKind;
    search: string | null;
    type: string | null;
    size: string | null;
    thickness: string | null;
    furnitureType: string | null;
    perPage: number;
};

/** One card in a brand's collection; `kind` says which link and save list it uses. */
export type BrandProduct =
    | (StoneCardData & { kind: 'stone' })
    | (FurnitureCardData & { kind: 'furniture' });

/** How many active stones and pieces of furniture a brand has. */
export type BrandOffer = {
    stones: number;
    furniture: number;
};

/** A brand's Company profile page (BrandController::companyProfile()). */
export type BrandCompanyProfileProps = {
    brand: { data: BrandProfile };
    /** Its active products and its published finished projects, counted. */
    counts: { stones: number; furniture: number; showcases: number };
    /** Its latest finished projects. */
    showcases: LandingShowcase[];
};

export type BrandPageProps = {
    brand: { data: BrandProfile };
    products?: {
        data: BrandProduct[];
    };
    hasProducts: boolean;
    filters: BrandFilters;
    filterOptions: FilterOptions;
    offer: BrandOffer;
    /** The group's other brands, in their home page order. */
    otherBrands: LandingBrand[];
};

export type HomePageProps = {
    brands: BrandCardData[];
    /** The finished projects, newest first; none for an account that may not open them. */
    showcases: LandingShowcase[];
};

/** A finished showcase on the landing page (LandingShowcaseResource). */
export type LandingShowcase = {
    slug: string;
    name: string;
    location: string;
    completedYear: number;
    thumbnail: string;
};

/** A brand as the landing page introduces it (LandingBrandResource). */
export type LandingBrand = {
    slug: string;
    name: string;
    description: string | null;
    logo: string;
    thumbnail: string | null;
};

export type LandingPageProps = {
    brands: LandingBrand[];
    /** Our projects: the latest finished showcases, newest first. */
    showcases: LandingShowcase[];
};
