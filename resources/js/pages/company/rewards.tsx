import { Head, Link, usePage } from '@inertiajs/react';
import {
    PageIntro,
    SectionTitle,
    body,
    frame,
    outlineButton,
    solidButton,
} from '@/components/public/company-ui';
import {
    BenefitCards,
    BenefitsTable,
    RedemptionValueTable,
    RewardKindCards,
    RewardTermsList,
    TierCards,
} from '@/components/rewards/rewards-sections';
import { usePermissions } from '@/hooks/use-permissions';
import PublicLayout from '@/layouts/public-layout';
import { login, register } from '@/routes';
import { index as rewardsIndex } from '@/routes/rewards';

/**
 * Regray Rewards, for everyone, to bring clients in: what the membership is,
 * how points are earned, the tiers and their benefits, what points redeem
 * for, and the terms. A guest is asked to sign up; a signed-in client is
 * taken to their own points.
 */
export default function CompanyRewards() {
    const { auth } = usePage<{ auth: { user: unknown } }>().props;
    const isSignedIn = auth.user !== null;
    const { can } = usePermissions();

    const actions = isSignedIn ? (
        can('rewards.view') ? (
            <Link href={rewardsIndex.url()} className={solidButton}>
                See your points
            </Link>
        ) : null
    ) : (
        <>
            <Link href={register.url()} className={solidButton}>
                Sign up to join
            </Link>
            <Link href={login.url()} className={outlineButton}>
                Log in to see your points
            </Link>
        </>
    );

    return (
        <PublicLayout>
            <Head title="Regray Rewards" />

            <PageIntro
                eyebrow="Regray Rewards"
                title="A lifetime membership for your design journey"
            >
                <p>
                    Earn points on every purchase, unlock exclusive benefits as
                    your membership grows, and get more value across Regray
                    brands. Your points never expire.
                </p>
                {actions ? (
                    <div className="mt-8 flex flex-wrap justify-center gap-4">
                        {actions}
                    </div>
                ) : null}
            </PageIntro>

            <section
                aria-label="How it works"
                className="mx-auto grid max-w-5xl grid-cols-1 gap-10 px-5 pb-[clamp(3.5rem,7vw,6rem)] text-center md:grid-cols-3"
            >
                {[
                    {
                        title: 'Earn',
                        text: 'Every ₱25 you spend earns a point, credited once your project is fully paid. Higher tiers earn more.',
                    },
                    {
                        title: 'Grow',
                        text: 'Your membership upgrades on its own as your lifetime purchases grow, and never resets.',
                    },
                    {
                        title: 'Redeem',
                        text: 'Each point is worth ₱0.25 towards product, delivery and installation credits, furniture and more.',
                    },
                ].map((point) => (
                    <div
                        key={point.title}
                        className="flex flex-col gap-3 border-t border-foreground pt-5"
                    >
                        <h2 className="font-display text-[clamp(1.1875rem,1.4vw,1.3125rem)]">
                            {point.title}
                        </h2>
                        <p className={`text-muted-foreground ${body}`}>
                            {point.text}
                        </p>
                    </div>
                ))}
            </section>

            <section
                aria-labelledby="rewards-tiers"
                className={`mx-auto max-w-6xl pb-[clamp(4rem,8vw,7rem)] ${frame}`}
            >
                <SectionTitle id="rewards-tiers" title="Membership tiers">
                    Your tier follows your lifetime purchases, and sets how much
                    you earn back in points.
                </SectionTitle>
                <TierCards />
            </section>

            <section
                aria-labelledby="rewards-benefits"
                className={`mx-auto max-w-6xl pb-[clamp(4rem,8vw,7rem)] ${frame}`}
            >
                <SectionTitle id="rewards-benefits" title="Membership benefits">
                    Every member earns rewards and gets member-exclusive
                    promotions. More benefits unlock as you move up.
                </SectionTitle>
                <div className="flex flex-col gap-6">
                    <BenefitCards />
                    <BenefitsTable />
                </div>
            </section>

            <section
                aria-labelledby="rewards-redeem"
                className={`mx-auto grid max-w-6xl grid-cols-1 gap-x-10 gap-y-8 pb-[clamp(4rem,8vw,7rem)] lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] ${frame}`}
            >
                <div>
                    <SectionTitle
                        id="rewards-redeem"
                        title="Redeemable rewards"
                    >
                        Use your points towards your next project.
                    </SectionTitle>
                    <RewardKindCards />
                </div>
                <div>
                    <SectionTitle id="rewards-value" title="Points value" />
                    <RedemptionValueTable />
                </div>
            </section>

            <section
                aria-labelledby="rewards-terms"
                className={`mx-auto max-w-3xl pb-[clamp(4rem,8vw,7rem)] ${frame}`}
            >
                <SectionTitle id="rewards-terms" title="Terms & conditions" />
                <RewardTermsList />
            </section>

            <section
                aria-labelledby="rewards-join"
                className="flex flex-col items-center gap-6 px-5 pb-[clamp(5rem,9vw,8rem)] text-center"
            >
                <h2
                    id="rewards-join"
                    className="font-display text-[clamp(1.625rem,2.2vw,2.125rem)] font-light"
                >
                    Lifetime membership. Non-expiring points. Rewards across
                    brands.
                </h2>
                {actions ? (
                    <div className="mt-2 flex flex-wrap justify-center gap-4">
                        {actions}
                    </div>
                ) : null}
            </section>
        </PublicLayout>
    );
}
