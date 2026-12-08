import { Head, usePage } from '@inertiajs/react';
import {
    LandingBrandWall,
    LandingContact,
    LandingDiscover,
    LandingHero,
    LandingNews,
    LandingOnline,
    LandingProjects,
    LandingShowroom,
    LandingSignIn,
} from '@/components/landing/landing-sections';
import PublicLayout from '@/layouts/public-layout';
import type { LandingPageProps } from '@/types/home';

/**
 * The public landing page, for guests only (anyone signed in is sent on to
 * their role home), in the order of the agreed homepage layout: 01 the Regray
 * Group (with the sign-up call) and how to get started, then Discover, 02 Our
 * brands and the projects Regray has finished, 03 Regray Online, 04 Showroom, 05 News, 06 Contact, then the
 * footer.
 */
export default function Landing() {
    const { brands, showcases } = usePage<LandingPageProps>().props;

    return (
        <PublicLayout>
            <Head title="Architecture of living" />

            <LandingHero />
            <LandingSignIn />
            <LandingDiscover />
            <LandingBrandWall brands={brands} />
            <LandingProjects showcases={showcases} />
            <LandingOnline />
            <LandingShowroom />
            <LandingNews />
            <LandingContact />
        </PublicLayout>
    );
}
