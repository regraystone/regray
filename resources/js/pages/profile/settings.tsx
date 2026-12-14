import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowLeftRight,
    Gift,
    LifeBuoy,
    LogOut,
    ShieldCheck,
} from 'lucide-react';
import { useState } from 'react';
import { HubRow, HubSection } from '@/components/hub-rows';
import LogoutDialog from '@/components/logout-dialog';
import PageHeading from '@/components/page-heading';
import { usePermissions } from '@/hooks/use-permissions';
import { permissions } from '@/layouts/workspace-layout';
import { comingSoon } from '@/lib/coming-soon';
import {
    edit as editAccountSecurity,
    show as showProfile,
} from '@/routes/profile';
import { index as rewardsIndex } from '@/routes/rewards';

/**
 * The account-level options, one tap from the Profile hub, in three groups:
 * the account itself, where to get help, and this session. Help & Support and
 * Switch account are not built yet, so their rows only say so. Log out asks
 * first. Every reader of the profile, client or staff, has all of them but
 * Loyalty & Rewards, which only a reader with a Rewards page is offered.
 */
const Settings = () => {
    const [isLoggingOut, setIsLoggingOut] = useState(false);
    const { can } = usePermissions();

    return (
        <>
            <Head title="Settings" />

            <h1 className="sr-only">Settings</h1>

            <div className="mx-auto w-full max-w-2xl">
                {/* Mobile back link */}
                <Link
                    href={showProfile.url()}
                    className="mb-5 inline-flex items-center gap-2 text-sm text-secondary-foreground transition-opacity hover:opacity-70 sm:hidden"
                >
                    <ArrowLeft className="size-4" aria-hidden />
                    Back to profile
                </Link>

                <PageHeading
                    title="Settings"
                    description="Your account, help and this session"
                />

                <div className="space-y-6 sm:space-y-8">
                    <HubSection title="Account">
                        <HubRow
                            icon={ShieldCheck}
                            title="Account & Security"
                            description="Your name, email, password and two-factor authentication"
                            href={editAccountSecurity.url()}
                        />
                        {can(permissions.rewardsView) ? (
                            <HubRow
                                icon={Gift}
                                title="Loyalty & Rewards"
                                description="Your points, membership tier and rewards to redeem"
                                href={rewardsIndex.url()}
                                dataTest="settings-rewards-link"
                            />
                        ) : null}
                    </HubSection>

                    <HubSection title="Support">
                        <HubRow
                            icon={LifeBuoy}
                            title="Help & Support"
                            description="Get support, guides, and answers to common questions"
                            onClick={comingSoon}
                            dataTest="help-support-button"
                            tag="Soon"
                        />
                    </HubSection>

                    {/* Leaving the session is kept apart from the rest. */}
                    <HubSection title="Session">
                        <HubRow
                            icon={ArrowLeftRight}
                            title="Switch account"
                            description="Sign in with a different account"
                            onClick={comingSoon}
                            dataTest="switch-account-button"
                            tag="Soon"
                        />
                        <HubRow
                            icon={LogOut}
                            title="Log out"
                            description="End this session on this device"
                            onClick={() => setIsLoggingOut(true)}
                            dataTest="logout-button"
                        />
                    </HubSection>
                </div>
            </div>

            <LogoutDialog open={isLoggingOut} onOpenChange={setIsLoggingOut} />
        </>
    );
};

export default Settings;
